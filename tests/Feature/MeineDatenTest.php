<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\Service\ServiceAccountManager;
use App\Data\PersonalData;
use App\Glossary\GlossaryService;
use App\Models\Role;
use App\Models\TermUserOverride;
use App\Models\User;
use App\Models\UserAudit;
use App\Organizations\OrganizationService;
use App\Proposals\ProposalService;
use EduKSX\Core\Disclosure\PersonalData as CorePersonalData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Auskunft und Datenherausgabe (#312, DB-Standard B8) und Einschränkung der Bearbeitung (B13). */
final class MeineDatenTest extends TestCase
{
    /** Daten von Lea (A) und Remo (B) in möglichst vielen Tabellen; Lea handelt auch an Remo. */
    private function daten(): array
    {
        $lea = $this->userWithRoles([Role::ORG_ADMIN, Role::MODERATOR], 'lea@schule.example');
        $remo = $this->userWithRoles([Role::USER], 'remo@schule.example');
        $lea->identities()->create(['provider' => 'microsoft', 'issuer' => 'https://login.example/v2.0', 'subject' => 'sub-lea', 'entra_tenant_id' => 't1']);
        $remo->identities()->create(['provider' => 'microsoft', 'issuer' => 'https://login.example/v2.0', 'subject' => 'sub-remo']);

        $glossary = app(GlossaryService::class);
        $term = $glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], $lea, true);
        $term = $glossary->publish($term, $lea);
        TermUserOverride::query()->forceCreate(['term_id' => $term->id, 'user_id' => $lea->id, 'name_override' => 'Leitung (Lea)']);
        TermUserOverride::query()->forceCreate(['term_id' => $term->id, 'user_id' => $remo->id, 'name_override' => 'Leitung (Remo)']);
        app(ProposalService::class)->submit($term, ['short_description' => 'von Lea'], 'Grund Lea', $lea);
        app(ProposalService::class)->submit($term, ['short_description' => 'von Remo'], 'Grund Remo', $remo);

        $organizations = app(OrganizationService::class);
        $organization = $organizations->create($lea, 'Schule Muster');
        $organizations->invite($lea, $organization, 'neu@schule.example');
        $accounts = app(ServiceAccountManager::class);
        $accounts->createToken($lea, $accounts->create($lea, 'Intranet', 'Begriffe', ['glossary:terms.read']), 'Prod', 30);
        // Altbestand (#736): user_audit wird weiter gelesen und gehört zur Auskunft; neue Einträge folgen mit Core #329
        UserAudit::query()->create(['actor_id' => $lea->id, 'target_user_id' => $remo->id, 'action' => 'account.blocked', 'result' => 'ok']);
        UserAudit::query()->create(['actor_id' => $remo->id, 'target_user_id' => $lea->id, 'action' => 'account.blocked', 'result' => 'ok']);
        // Sicherheitsprotokoll des Core: Lea handelt an Remo, Remo an Lea (Auflage 36)
        Audit::log($lea, $remo, 'account.blocked');
        Audit::log($remo, $lea, 'account.blocked');
        DB::table('import_batches')->insert(['imported_by_id' => $lea->id, 'user_label' => 'Lea', 'file_name' => 'a.xlsx', 'format_version' => 1, 'rows' => 1, 'created_count' => 1, 'updated_count' => 0, 'error_count' => 0]);

        return [$lea, $remo];
    }

    public function test_export_enthaelt_alles_und_nichts_von_anderen(): void
    {
        [$lea, $remo] = $this->daten();

        $response = $this->actingAs($lea)->get('/konto/meine-daten')->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $export = $response->json();
        $this->assertSame(CorePersonalData::FORMAT, $export['format']);
        $sections = collect($export['sections'])->keyBy('key');

        // je Tabelle mit Personenbezug: alle Zeilen von Lea
        foreach (['user_roles' => 'account_roles', 'user_identities' => 'sign_in_services', 'organization_members' => 'memberships', 'proposals' => 'proposals', 'proposal_events' => 'proposal_steps',
            'term_user_overrides' => 'own_display', 'term_revisions' => 'term_changes', 'term_publication_events' => 'term_publications', 'import_batches' => 'imports', 'user_audit' => 'account_log'] as $table => $key) {
            $count = DB::table($table)->where(function ($q) use ($table, $lea): void {
                foreach (PersonalData::references()[$table] as $column) {
                    $q->orWhere($column, $lea->id);
                }
            })->count();
            $this->assertGreaterThan(0, $count, $table);
            $this->assertCount($count, $sections[$key]['rows'], $table);
        }
        $this->assertSame('lea@schule.example', $sections['accounts']['rows'][0]['email']);
        $this->assertSame('Konto', $sections['accounts']['label']);
        $this->assertArrayNotHasKey('password', $sections['accounts']['rows'][0]);
        $this->assertContains('Intranet', array_column($sections['service_accounts']['rows'], 'name'));
        $this->assertSame([], $sections['invitations']['rows']);
        $this->assertCount(1, $sections['invitations_sent']['rows']);

        // nichts von anderen Personen und keine Geheimnisse
        $json = json_encode($export, JSON_UNESCAPED_UNICODE);
        foreach ([$remo->id, 'remo@schule.example', 'sub-remo', 'Leitung (Remo)', 'Grund Remo', 'neu@schule.example'] as $other) {
            $this->assertStringNotContainsString($other, (string) $json);
        }
        $this->assertStringContainsString(CorePersonalData::OTHER, (string) $json);

        // Sicherheitsprotokoll: beide Einträge (als Akteurin und als Ziel), ohne die andere Person zu nennen
        $security = array_values(array_filter($sections['security_events']['rows'], fn (array $r): bool => $r['action'] === 'account.blocked'));
        $this->assertEqualsCanonicalizing(['actor', 'target'], array_column($security, 'role'));

        // Aufruf im Sicherheitsprotokoll
        $this->assertDatabaseHas('security_events', ['action' => 'personal_data.disclosed', 'actor_id' => $lea->id, 'target_id' => $lea->id, 'result' => 'ok']);
    }

    /** Altes Protokoll: Werte nur, wenn das Ziel das eigene Konto ist, nicht bei einem gelöschten (Auflage 292). */
    public function test_altes_protokoll_ohne_werte_geloeschter_konten(): void
    {
        [$lea] = $this->daten();
        foreach ([null, $lea->id] as $target) {
            DB::table('user_audit')->insert(['event_id' => (string) Str::uuid7(), 'actor_id' => $lea->id, 'target_user_id' => $target, 'action' => 'account.updated',
                'new_values' => json_encode(['funktion' => $target === null ? 'Wert Fremd' : 'Wert Eigen']), 'result' => 'ok', 'created_at' => now()]);
        }
        $json = (string) $this->actingAs($lea)->get('/konto/meine-daten')->assertOk()->getContent();
        $this->assertStringContainsString('Wert Eigen', $json);
        $this->assertStringNotContainsString('Wert Fremd', $json);
    }

    /** Wer eine Einladung erhielt, findet sie mit der eigenen Adresse, ohne die einladende Person. */
    public function test_eigene_einladung_und_passkeys_in_der_auskunft(): void
    {
        [$lea] = $this->daten();
        $neu = $this->userWithRoles([Role::USER], 'neu@schule.example');
        $sections = collect($this->actingAs($neu)->get('/konto/meine-daten')->assertOk()->json('sections'))->keyBy('key');
        $this->assertSame('neu@schule.example', $sections['invitations']['rows'][0]['email']);
        $this->assertSame(CorePersonalData::OTHER, $sections['invitations']['rows'][0]['invited_by_id']);
        $this->assertStringNotContainsString($lea->id, (string) json_encode($sections));
        // Passkeys gibt es im Glossary noch nicht (#772); mit ihrer Tabelle kommt der Abschnitt des Core von selbst dazu
        $this->assertSame(Schema::hasTable('auth_passkeys'), $sections->has('passkeys'));
    }

    public function test_verwaltung_exportiert_fuer_eine_anfrage_per_brief(): void
    {
        [$lea] = $this->daten();
        $admin = $this->admin();

        $this->actingAs($admin)->get("/admin/benutzer/{$lea->id}/daten")->assertOk()->assertJsonPath('subject.email', 'lea@schule.example');
        $this->assertDatabaseHas('security_events', ['action' => 'account.data_exported', 'actor_id' => $admin->id, 'target_id' => $lea->id, 'result' => 'ok']);
        $this->actingAs($lea)->get("/admin/benutzer/{$lea->id}/daten")->assertForbidden();
    }

    public function test_einschraenkung_der_bearbeitung(): void
    {
        $admin = $this->admin();
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');

        $this->artisan('glossary:einschraenken', ['konto' => 'lea@schule.example', '--auftrag' => 'DS-2026-001', '--bis' => now()->addMonths(3)->toDateString(), '--durch' => $admin->email])->assertSuccessful();
        $this->assertTrue($lea->fresh()?->is_processing_restricted);
        $this->assertDatabaseHas('security_events', ['action' => 'account.processing_restricted', 'target_id' => $lea->id, 'actor_id' => $admin->id]);

        // nicht angezeigt
        $this->actingAs($admin)->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('benutzer', fn ($list) => collect($list)->contains(fn ($u) => $u['id'] === $lea->id && $u['email'] === '' && $u['name'] === 'Bearbeitung eingeschränkt')));
        $this->actingAs($admin)->get("/admin/benutzer/{$lea->id}")->assertRedirect('/admin/benutzer');
        // nicht geändert – weder durch die Verwaltung noch durch die Person
        try {
            app(AccountManager::class)->block($admin, $lea->fresh() ?? $lea);
            $this->fail('Sperren hätte abgewiesen werden müssen.');
        } catch (AccessDenied $e) {
            $this->assertStringContainsString('eingeschränkt', $e->getMessage());
        }
        $this->actingAs($lea->fresh() ?? $lea)->put('/konto', ['first_name' => 'X', 'last_name' => 'Y'])->assertStatus(423);
        // Auskunft bleibt möglich
        $this->actingAs($admin)->get("/admin/benutzer/{$lea->id}/daten")->assertOk();

        $this->artisan('glossary:einschraenken', ['konto' => $lea->id, '--aufheben' => true, '--durch' => $admin->email])->assertSuccessful();
        $this->assertFalse($lea->fresh()?->is_processing_restricted);
        $this->assertInstanceOf(User::class, $lea->fresh());
    }
}
