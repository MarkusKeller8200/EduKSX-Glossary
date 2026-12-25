<?php

namespace Tests\Feature;

use App\Access\Schema2\Manifest;
use App\Access\Service\ServiceAccessView;
use App\Glossary\GlossaryService;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Term;
use App\Support\GlossarySystemChecks;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Service\IdentServiceTokens;
use EduKSX\Core\System\SystemCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Dienste mit Zugriffstoken von EduKSX-Ident an der Organisations-API (#188, KONZEPT-ROLLEN RO26). Nur erfundene Daten. */
final class IdentDiensteTest extends TestCase
{
    use WithIdentRoles {
        identEnvironment as private rolesEnvironment;
    }

    private const AUDIENCE = 'fake-api-glossary';

    private const READ = 'glossary:terms.read';

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return [...$this->rolesEnvironment(), 'EDUKSX_IDENT_SERVICE_TOKENS' => 'true', 'EDUKSX_IDENT_SERVICE_AUDIENCE' => self::AUDIENCE];
    }

    private function school(): Organization
    {
        $school = Organization::query()->create(['name' => 'Schule Beispiel']);
        $school->forceFill(['platform_id' => $this->ident->organization])->save();

        return $school;
    }

    /**
     * @param  list<string>  $scopes
     * @param  array<string, mixed>  $claims
     * @return array<string, string>
     */
    private function bearer(array $scopes = [self::READ], array $claims = [], string $audience = self::AUDIENCE): array
    {
        return ['Authorization' => 'Bearer '.$this->ident->serviceToken($audience, $scopes, $claims)];
    }

    public function test_dienst_liest_die_darstellung_seiner_organisation(): void
    {
        $school = $this->school();
        $term = $this->term();

        $this->getJson('/api/v1/org/terms', $this->bearer())->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('organization.id', $school->id);
        $this->getJson("/api/v1/org/terms/{$term->id}", $this->bearer())->assertOk()->assertJsonPath('data.term.id', $term->id);

        // jeder Zugriff mit Fachrecht steht im Protokoll, nie das Token
        $entries = DB::table('service_account_audit')->where('action', 'service.access')->get();
        $this->assertCount(2, $entries);
        $this->assertStringContainsString($this->ident->organization, (string) $entries[0]->details);
        $this->assertStringNotContainsString('eyJ', (string) json_encode($entries));
        // und erscheint in der Ansicht des Betriebs (#852)
        Gate::define('service-accounts.manage-all', fn (): bool => true);
        $view = app(ServiceAccessView::class);
        $viewer = $this->userWithRoles([Role::USER], 'betrieb@glossary.example');
        $this->assertSame([2, 0, 'Schule Beispiel'], [$view->summary($viewer)[0]['zugriffe'], $view->summary($viewer)[0]['abgewiesen'], $view->summary($viewer)[0]['organisation']]);
        $this->assertSame([[self::READ], 'ok'], [$view->latest($viewer)[0]['scopes'], $view->latest($viewer)[0]['ergebnis']]);
    }

    private function term(): Term
    {
        $glossary = app(GlossaryService::class);

        return $glossary->publish($glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], null, true), null);
    }

    public function test_abgewiesen(): void
    {
        $this->school();
        $past = now()->getTimestamp() - 3600;
        foreach ([$this->bearer(audience: 'fake-api-registry'), $this->bearer(claims: ['iat' => $past, 'nbf' => $past, 'exp' => $past + 300]), $this->bearer(claims: ['eduksx_roles' => null])] as $header) {
            $this->getJson('/api/v1/org/terms', $header)->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        }
        // ein Scope, den das Glossary Diensten von Ident nicht gibt, öffnet nichts
        $this->getJson('/api/v1/org/terms', $this->bearer(['glossary:sync.read', 'glossary:proposals.read']))->assertForbidden();
    }

    /** Ohne Zuordnung, gesperrt oder gelöscht: kein Zugriff. */
    public function test_nur_zugeordnete_organisationen(): void
    {
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertUnauthorized();
        $school = $this->school();
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertOk();
        $school->forceFill(['locked_at' => now()])->save();
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertUnauthorized();
        $school->forceFill(['locked_at' => null])->save();
        $school->delete();
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertUnauthorized();
    }

    public function test_sperre_in_ident_gilt_sofort_und_ohne_stand_kein_zugriff(): void
    {
        $this->school();
        DB::table('access_states')->where('organization_id', $this->ident->organization)->update(['synced_at' => now('UTC')->subDays(2)]);
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertStatus(503);
        $this->synced($this->ident->organization);
        AccessState::applyEvent(['organization_id' => $this->ident->organization, 'module' => 'glossary', 'security_version' => 2, 'changes' => [['kind' => 'account', 'effect' => 'locked', 'id' => 'fake-service-0001']]]);
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertUnauthorized();
    }

    /** Vorschläge, Selbstauskunft und Entwicklungs-Sync bleiben den Servicekonten. */
    public function test_andere_endpunkte_bleiben_zu(): void
    {
        $this->school();
        $header = $this->bearer(['glossary:proposals.write', 'glossary:proposals.read', 'glossary:sync.read', self::READ]);
        $this->postJson('/api/v1/proposals', ['changes' => ['name' => 'X']], $header)->assertUnauthorized();
        $this->getJson('/api/v1/service/whoami', $header)->assertUnauthorized();
        $this->getJson('/api/v1/sync/state', $header)->assertUnauthorized();
        config(['glossary.mcp_enabled' => true]);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $header)->assertUnauthorized();
    }

    /** Ident vergibt nur, was Steckbrief und Manifest für Dienste vorsehen (DT2). */
    public function test_steckbrief_und_manifest(): void
    {
        $this->assertSame([self::READ], $this->getJson('/.well-known/eduksx-module.json')->assertOk()->json('scopes_offered'));
        $manifest = Manifest::definition();
        $this->assertSame([], AccessManifest::problems($manifest));
        $right = $manifest['abilities'][Manifest::SERVICE_READ_ABILITY];
        $this->assertSame([['service'], 'read', false], [$right['actors'], $right['scope_action'], $right['step_up']]);
        config(['eduksx.service_accounts.ident.enabled' => false]);
        $this->assertArrayNotHasKey(Manifest::SERVICE_READ_ABILITY, Manifest::definition()['abilities']);
    }

    public function test_ausgeschaltet(): void
    {
        $this->school();
        config(['eduksx.service_accounts.ident.enabled' => false]);
        $this->getJson('/api/v1/org/terms', $this->bearer())->assertUnauthorized();
    }

    /** Der Core läse «off» als eingeschaltet; massgebend ist die Einstellung des Glossary. */
    public function test_schalter_mit_off(): void
    {
        $_ENV['EDUKSX_IDENT_SERVICE_TOKENS'] = $_SERVER['EDUKSX_IDENT_SERVICE_TOKENS'] = 'off';
        $this->refreshApplication();
        $this->assertFalse(IdentServiceTokens::enabled());
        $this->assertSame([], config('eduksx.manifest.scopes_offered'));
    }

    public function test_systempruefung(): void
    {
        $status = fn (): string => collect(GlossarySystemChecks::run())->firstOrFail(fn (SystemCheck $c): bool => $c->name === 'Dienste mit Token von EduKSX-Ident')->status;
        $this->assertSame(SystemCheck::OK, $status());
        config(['eduksx.service_accounts.ident.audience' => null]);
        $this->assertSame(SystemCheck::ERROR, $status());
    }
}
