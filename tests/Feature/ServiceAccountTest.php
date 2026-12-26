<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\Service\ServiceAccountManager;
use App\Data\PersonalData;
use App\Mail\ServiceResponsibleProposed;
use App\Mail\ServiceResponsibleReplaced;
use App\Models\Role;
use App\Models\ServiceAccount;
use App\Models\ServiceAccountAudit;
use App\Models\ServiceAccountToken;
use App\Models\User;
use App\Organizations\OrganizationService;
use EduKSX\Core\Service\ServiceAccounts;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Servicekonten mit Token (#47, KONZEPT-BENUTZER 2.2, Abnahmetest 3). */
class ServiceAccountTest extends TestCase
{
    private ServiceAccountManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = app(ServiceAccountManager::class);
    }

    /** @return array{0: ServiceAccount, 1: string} */
    private function kontoMitToken(int $days = 30): array
    {
        $owner = $this->userWithRoles([Role::ORG_ADMIN], 'org@example.org');
        $account = $this->manager->create($owner, 'Intranet', 'Vorschläge übermitteln', ['propose']);
        ['plain' => $plain] = $this->manager->createToken($owner, $account, 'Produktion', $days);

        return [$account, $plain];
    }

    public function test_organisations_admin_legt_konto_und_token_an(): void
    {
        $this->actingAs($this->userWithRoles([Role::ORG_ADMIN], 'org@example.org'));
        $this->get('/admin/servicekonten')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/service-accounts'));

        $this->post('/admin/servicekonten', ['name' => 'Intranet', 'zweck' => 'Vorschläge', 'scopes' => ['propose']])->assertRedirect();
        $account = ServiceAccount::query()->firstOrFail();

        $this->post("/admin/servicekonten/{$account->id}/token", ['name' => 'Produktion', 'tage' => 90])
            ->assertRedirect()->assertSessionHas('neues_token');
        $token = ServiceAccountToken::query()->firstOrFail();
        $plain = (string) session('neues_token');
        $this->assertStringStartsWith('glossary_sa_', $plain);
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertStringNotContainsString($plain, (string) json_encode($token->toArray()));
        $this->assertTrue(ServiceAccountAudit::query()->where('action', 'token.created')->exists());

        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$plain}"])->assertOk()
            ->assertJsonPath('service_account.name', 'Intranet')->assertJsonPath('service_account.scopes', ['glossary:proposals.write', 'glossary:proposals.read']);
    }

    public function test_benutzer_und_moderator_ohne_servicekonten(): void
    {
        $this->actingAs($this->userWithRoles([Role::USER], 'b@example.org'));
        $this->get('/admin/servicekonten')->assertForbidden();
        $this->actingAs($this->userWithRoles([Role::MODERATOR], 'm@example.org'));
        $this->get('/admin/servicekonten')->assertForbidden();
    }

    public function test_abgelaufenes_widerrufenes_oder_gesperrtes_token_abgewiesen(): void
    {
        [$account, $plain] = $this->kontoMitToken(1);
        $header = ['Authorization' => "Bearer {$plain}"];
        $this->getJson('/api/v1/service/whoami', $header)->assertOk();

        $this->travel(2)->days();
        $this->getJson('/api/v1/service/whoami', $header)->assertUnauthorized();
        $this->assertTrue(ServiceAccountAudit::query()->where('action', 'token.used')->where('result', 'denied')->exists());
        $this->travelBack();

        $owner = $account->responsible;
        $this->assertNotNull($owner);
        ['plain' => $second, 'token' => $token] = $this->manager->createToken($owner, $account, 'Zweites', 30);
        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$second}"])->assertOk();
        $this->manager->revokeToken($owner, $token);
        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$second}"])->assertUnauthorized();

        ['plain' => $third] = $this->manager->createToken($owner, $account, 'Drittes', 30);
        $this->manager->setStatus($owner, $account, false);
        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$third}"])->assertUnauthorized();
        $this->getJson('/api/v1/service/whoami')->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->getJson('/api/v1/service/whoami', ['Authorization' => 'Bearer gls_falsch'])->assertUnauthorized();
    }

    public function test_kein_browser_login(): void
    {
        [, $plain] = $this->kontoMitToken();
        // Token als Anmeldedaten oder Cookie: keine Sitzung
        $this->post('/anmelden', ['email' => 'Intranet', 'password' => $plain])->assertSessionHasErrors();
        $this->assertGuest();
        $this->get('/admin', ['Authorization' => "Bearer {$plain}"])->assertRedirect('/anmelden');
        $this->get('/konto', ['Authorization' => "Bearer {$plain}"])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_scope_nur_im_rahmen_der_eigenen_rechte_und_fremde_konten_geschuetzt(): void
    {
        [$account] = $this->kontoMitToken();
        $other = $this->userWithRoles([Role::ORG_ADMIN], 'other@example.org');

        // fremdes Konto: nicht sichtbar, nicht verwaltbar
        $this->assertSame(0, $this->manager->visibleFor($other)->count());
        $this->actingAs($other)->get("/admin/servicekonten/{$account->id}")->assertForbidden();
        $this->expectDenied(fn () => $this->manager->createToken($other, $account, 'X', 30));

        // Admin (manage-users) sieht alle
        $this->assertSame(1, $this->manager->visibleFor($this->admin())->count());

        // unbekannter Scope, zu lange Gültigkeit
        $this->expectDenied(fn () => $this->manager->create($other, 'X', 'Y', ['publish']));
        $this->expectDenied(fn () => $this->manager->createToken($account->responsible ?? $other, $account, 'X', 400));
    }

    private function expectDenied(callable $action): void
    {
        try {
            $action();
            $this->fail('Aktion hätte abgewiesen werden müssen.');
        } catch (AccessDenied) {
            $this->addToAssertionCount(1);
        }
    }

    /** Scopes und Token-Präfix nach API-Standard (#323): alte gls_-Tokens und gespeicherte alte Scopes gelten weiter. */
    public function test_altes_token_und_alte_scopes_gelten_weiter(): void
    {
        $owner = $this->userWithRoles([Role::ORG_ADMIN], 'owner@example.org');
        $account = $this->manager->create($owner, 'Alt', 'Vorschläge', ['glossary:proposals.create']);
        // Stand bis 0.13: Scope «propose», Token «gls_…»
        $account->forceFill(['scopes' => ['propose']])->save();
        $plain = 'gls_'.str_repeat('a', 40);
        $account->tokens()->create(['name' => 'Alt', 'token_hash' => hash('sha256', $plain), 'prefix' => substr($plain, 0, 10), 'expires_at' => now()->addDay()]);

        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$plain}"])->assertOk()
            ->assertJsonPath('service_account.scopes', ['glossary:proposals.write', 'glossary:proposals.read']);
        $this->assertTrue($account->fresh()?->hasScope('glossary:proposals.create'));
        $this->assertFalse($account->fresh()?->hasScope('glossary:terms.read'));
    }

    /** #702: Scope `glossary:proposals.write` nach Standard C2; der alte Name gilt bis 1.0 weiter. */
    public function test_scope_proposals_write_und_alter_name(): void
    {
        $owner = $this->userWithRoles([Role::ORG_ADMIN], 'owner@example.org');
        $neu = $this->manager->create($owner, 'Neu', 'Vorschläge', ['glossary:proposals.write']);
        ['plain' => $neuToken] = $this->manager->createToken($owner, $neu, 'Neu', 30);
        $this->postJson('/api/v1/proposals', ['changes' => ['official_name' => 'Hauswart']], ['Authorization' => "Bearer {$neuToken}"])
            ->assertCreated();

        // Konto, das noch den alten Namen gespeichert hat (Stand bis 0.22)
        $alt = $this->manager->create($owner, 'Alt', 'Vorschläge', ['glossary:proposals.write']);
        $alt->forceFill(['scopes' => ['glossary:proposals.create']])->save();
        ['plain' => $altToken] = $this->manager->createToken($owner, $alt, 'Alt', 30);
        $this->postJson('/api/v1/proposals', ['changes' => ['official_name' => 'Hauswartin']], ['Authorization' => "Bearer {$altToken}"])
            ->assertCreated();
        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$altToken}"])->assertOk()
            ->assertJsonPath('service_account.scopes', ['glossary:proposals.write']);

        // alter Name beim Anlegen wird in den neuen umgesetzt; gespeichert bleibt bis 1.0 auch der alte (Rücksprung, U18)
        $eingabe = $this->manager->create($owner, 'Eingabe', 'Test', ['glossary:proposals.create']);
        $this->assertSame(['glossary:proposals.write', 'glossary:proposals.create'], $eingabe->scopes);
        $this->assertSame(['glossary:proposals.write'], ServiceAccountManager::current($eingabe->scopes));
    }

    /** #725: `glossary:term-drafts.read` und `glossary:sync.admin` nach Standard C2; die alten Namen gelten bis 1.0 weiter. */
    public function test_scopes_term_drafts_und_sync_admin_mit_alten_namen(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');

        // alte Namen beim Anlegen werden umgesetzt; gespeichert bleiben bis 1.0 auch die alten (Rücksprung, U18)
        $eingabe = $this->manager->create($dev, 'Eingabe', 'Test', ['glossary:terms.drafts', 'glossary:sync.publish']);
        $this->assertSame(['glossary:term-drafts.read', 'glossary:sync.admin', 'glossary:terms.drafts', 'glossary:sync.publish'], $eingabe->scopes);
        $this->assertSame(['glossary:term-drafts.read', 'glossary:sync.admin'], ServiceAccountManager::current($eingabe->scopes));

        // Konto, das nur die alten Namen gespeichert hat (Stand bis 0.22)
        $alt = $this->manager->create($dev, 'Alt', 'Test', ['glossary:sync.read']);
        $alt->forceFill(['scopes' => ['glossary:terms.drafts', 'glossary:sync.publish']])->save();
        $this->assertTrue($alt->fresh()?->hasScope('glossary:term-drafts.read'));
        $this->assertTrue($alt->fresh()?->hasScope('glossary:sync.admin'));
        ['plain' => $plain] = $this->manager->createToken($dev, $alt, 'Alt', 30);
        $this->assertNotNull($this->manager->authenticate($plain, 'glossary:sync.admin'));
    }

    /** Scopes nachträglich ändern (#554): Token bleibt gültig, Änderung im Protokoll, Rechte geprüft. */
    public function test_scopes_nachtraeglich_aendern(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $account = $this->manager->create($dev, 'Sync test', 'Entwicklungs-Sync', ['glossary:sync.read', 'glossary:sync.write']);
        ['plain' => $plain] = $this->manager->createToken($dev, $account, 'dev', 30);
        $this->assertNull($this->manager->authenticate($plain, 'glossary:sync.admin'));

        $this->actingAs($dev)->put("/admin/servicekonten/{$account->id}/scopes", ['scopes' => ['glossary:sync.read', 'glossary:sync.write', 'glossary:sync.admin']])
            ->assertSessionHasNoErrors()->assertRedirect();
        // dasselbe Token hat jetzt den neuen Scope
        $this->assertNotNull($this->manager->authenticate($plain, 'glossary:sync.admin'));
        $entry = ServiceAccountAudit::query()->where('service_account_id', $account->id)->where('action', 'service.scopes')->firstOrFail();
        $this->assertSame('ok', $entry->result);

        // entfernen
        $this->put("/admin/servicekonten/{$account->id}/scopes", ['scopes' => ['glossary:sync.read']])->assertSessionHasNoErrors();
        $this->assertNull($this->manager->authenticate($plain, 'glossary:sync.write'));
        $this->assertNotNull($this->manager->authenticate($plain, 'glossary:sync.read'));
        $this->get("/admin/servicekonten/{$account->id}")->assertInertia(fn (Assert $p) => $p
            ->where('konto.scopes', ['glossary:sync.read'])
            ->where('protokoll', fn ($log): bool => collect($log)->contains('aktion', 'Scopes geändert')));
    }

    public function test_scopes_nicht_ueber_eigene_rechte(): void
    {
        [$account] = $this->kontoMitToken();
        $this->actingAs(User::query()->where('email', 'org@example.org')->firstOrFail());
        $this->put("/admin/servicekonten/{$account->id}/scopes", ['scopes' => ['glossary:sync.write']])->assertSessionHasErrors('scopes');
        $this->assertFalse($account->fresh()?->hasScope('glossary:sync.write'));
        $this->actingAs($this->userWithRoles([Role::USER], 'fremd@example.org'))
            ->put("/admin/servicekonten/{$account->id}/scopes", ['scopes' => []])->assertForbidden();
    }

    /** Auflagen privacy-reviewer zu #697: Organisations-Scope nur mit Organisation, Abweisung im Protokoll. */
    public function test_organisations_scope_ohne_organisation_abgewiesen_und_protokolliert(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        try {
            $this->manager->create($dev, 'Intranet', 'Begriffe lesen', [ServiceAccountManager::ORG_SCOPE]);
            $this->fail('ohne Organisation abgewiesen');
        } catch (AccessDenied) {
        }
        $this->assertFalse(ServiceAccount::query()->exists());
        $this->assertTrue(ServiceAccountAudit::query()->where('action', 'service.created')->where('result', 'denied')->exists());

        $account = $this->manager->create($dev, 'Sync', 'Entwicklungs-Sync', ['glossary:sync.read']);
        try {
            $this->manager->updateScopes($dev, $account, ['glossary:sync.read', 'read-org']);
            $this->fail('Organisations-Scope nur für Konten einer Organisation');
        } catch (AccessDenied) {
        }
        $this->assertFalse($account->fresh()?->hasScope(ServiceAccountManager::ORG_SCOPE));
        $entry = ServiceAccountAudit::query()->where('service_account_id', $account->id)->where('action', 'service.scopes')->firstOrFail();
        $this->assertSame('denied', $entry->result);
        $this->assertSame(['glossary:sync.read', ServiceAccountManager::ORG_SCOPE], collect($entry->details['new'] ?? [])->sort()->values()->all());
    }

    /** Mitgespeicherte alte Namen (bis 1.0) geben keine weiteren Rechte und erscheinen nicht in der Anzeige. */
    public function test_alte_namen_geben_keine_weiteren_rechte(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $account = $this->manager->create($dev, 'KI', 'Recherche', ['glossary:term-drafts.read']);
        $this->assertContains('glossary:terms.drafts', $account->scopes);
        $this->assertSame(['glossary:term-drafts.read'], ServiceAccountManager::current($account->scopes));
        foreach (array_keys(ServiceAccountManager::SCOPES) as $scope) {
            $this->assertSame($scope === 'glossary:term-drafts.read', $account->hasScope($scope), $scope);
        }
    }

    public function test_praefix_wie_in_core(): void
    {
        $this->assertSame(ServiceAccounts::prefix(), ServiceAccountManager::PREFIX);
    }

    /** #821: vorschlagen und annehmen; danach sind die bisherigen Token widerrufen */
    public function test_verantwortung_vorschlagen_und_annehmen(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        [$account, $plain] = $this->kontoMitToken();
        $owner = User::query()->where('email', 'org@example.org')->firstOrFail();
        $next = $this->userWithRoles([Role::ORG_ADMIN], 'neu@example.org');

        $this->actingAs($next)->post("/admin/servicekonten/{$account->id}/verantwortung/annehmen")->assertSessionHasErrors('verantwortung');
        $this->post("/admin/servicekonten/{$account->id}/verantwortung", ['email' => 'neu@example.org'])->assertForbidden();

        $this->actingAs($owner);
        $this->post("/admin/servicekonten/{$account->id}/verantwortung", ['email' => 'org@example.org'])->assertSessionHasErrors('email');
        // unbekannt, gesperrt, ohne Recht auf Servicekonten oder geeignet: dieselbe Antwort und dieselbe Seite
        $this->userWithRoles([Role::ORG_ADMIN], 'gesperrt@example.org')->forceFill(['status' => 'blocked'])->save();
        $this->userWithRoles([Role::USER], 'grundrechte@example.org');
        $answers = $pages = [];
        foreach (['niemand@example.org', 'gesperrt@example.org', 'grundrechte@example.org'] as $email) {
            $this->post("/admin/servicekonten/{$account->id}/verantwortung", ['email' => $email])->assertSessionHasNoErrors();
            $answers[] = session('status');
            $pages[] = $this->get("/admin/servicekonten/{$account->id}")->viewData('page')['props']['protokoll'];
        }
        $this->assertNull($account->fresh()?->responsible_proposed_id);
        Mail::assertNothingQueued();
        $this->assertSame(4, ServiceAccountAudit::query()->where('action', 'service.responsible_proposed')->where('result', 'denied')->count());

        $this->post("/admin/servicekonten/{$account->id}/verantwortung", ['email' => 'Neu@example.org '])->assertSessionHasNoErrors();
        Mail::assertQueued(ServiceResponsibleProposed::class, fn (ServiceResponsibleProposed $m): bool => $m->hasTo('neu@example.org') && ! str_contains($m->render(), 'Intranet'));
        $answers[] = session('status');
        $page = $this->get("/admin/servicekonten/{$account->id}");
        $pages[] = $page->viewData('page')['props']['protokoll'];
        $page->assertInertia(fn (Assert $p) => $p->missing('konto.vorschlag_bis'));
        $this->assertCount(1, array_unique($answers));
        // auch die Herausgabe der eigenen Daten verrät nichts (P47 Auflage 243)
        $export = app(PersonalData::class)->export($owner)['tables'];
        $entries = collect($export['service_account_audit']['rows'])->where('action', 'service.responsible_proposed');
        $this->assertCount(5, $entries);
        $this->assertTrue($entries->every(fn ($e): bool => ! array_key_exists('result', (array) $e) && ! array_key_exists('details', (array) $e)));
        $this->assertArrayNotHasKey('responsible_proposed_at', (array) $export['service_accounts']['rows'][0]);
        $this->assertStringNotContainsString($next->id, (string) json_encode($export));
        $this->assertStringContainsString('responsible_proposed_at', (string) json_encode(app(PersonalData::class)->export($next)['tables']['service_accounts']));
        $this->assertCount(1, array_unique(array_map(json_encode(...), $pages)));
        $this->get('/admin/servicekonten')->assertInertia(fn (Assert $p) => $p->has('vorschlaege', 0));
        $this->assertSame($owner->id, $account->fresh()?->responsible_user_id);   // bis zum Annehmen ändert sich nichts

        $this->actingAs($next);
        $this->get('/admin/servicekonten')->assertInertia(fn (Assert $p) => $p->has('vorschlaege', 1)->where('vorschlaege.0.id', $account->id));
        $this->post("/admin/servicekonten/{$account->id}/verantwortung/annehmen")->assertSessionHasNoErrors()->assertRedirect("/admin/servicekonten/{$account->id}");
        $this->assertSame($next->id, $account->fresh()?->responsible_user_id);
        $this->getJson('/api/v1/service/whoami', ['Authorization' => "Bearer {$plain}"])->assertUnauthorized();
        Mail::assertQueued(ServiceResponsibleReplaced::class, fn (ServiceResponsibleReplaced $m): bool => $m->hasTo('org@example.org') && ! str_contains($m->render(), 'Intranet'));
        $this->get("/admin/servicekonten/{$account->id}")->assertInertia(fn (Assert $p) => $p->where('protokoll', fn ($rows): bool => ! str_contains((string) json_encode($rows), $owner->id)));
        $this->actingAs($owner)->get("/admin/servicekonten/{$account->id}")->assertForbidden();
    }

    /** #821: Ein Servicekonto einer Organisation geht nur an ihre eigenen Organisations-Admins */
    public function test_verantwortung_bleibt_in_der_organisation(): void
    {
        $organizations = app(OrganizationService::class);
        $admin = $this->userWithRoles([Role::USER], 'a@schule.ch');
        $organization = $organizations->create($admin, 'Schule Muster');
        $admin = $admin->fresh() ?? $admin;
        $account = $this->manager->create($admin, 'Lesen', 'Darstellung lesen', [ServiceAccountManager::ORG_SCOPE]);
        $this->assertSame($organization->id, $account->organization_id);
        $foreign = $this->userWithRoles([Role::USER], 'b@andere.ch');
        $organizations->create($foreign, 'Andere Schule');
        $foreign = $foreign->fresh() ?? $foreign;

        $this->actingAs($admin)->post("/admin/servicekonten/{$account->id}/verantwortung", ['email' => 'b@andere.ch'])->assertSessionHasNoErrors();
        $this->assertNull($account->fresh()?->responsible_proposed_id);

        // auch mit einem Vorschlag nimmt nur an, wer genau diese Organisation verwaltet
        $account->forceFill(['responsible_proposed_id' => $foreign->id, 'responsible_proposed_at' => now()])->save();
        $this->actingAs($foreign)->post("/admin/servicekonten/{$account->id}/verantwortung/annehmen")->assertSessionHasErrors('verantwortung');
        $this->assertSame($admin->id, $account->fresh()?->responsible_user_id);
    }

    /** Löscht die Person ihr Konto, bleibt in Vorschlag und Protokoll keine Kennung von ihr (P47 Auflage 245) */
    public function test_kontoloeschung_leert_vorschlag_und_protokoll(): void
    {
        [$account] = $this->kontoMitToken();
        $owner = User::query()->where('email', 'org@example.org')->firstOrFail();
        $next = $this->userWithRoles([Role::ORG_ADMIN], 'neu@example.org');
        $third = $this->userWithRoles([Role::ORG_ADMIN], 'dritte@example.org');
        $this->manager->proposeResponsible($owner, $account, 'neu@example.org');
        $this->manager->acceptResponsibility($next, $account->fresh() ?? $account);
        $this->manager->proposeResponsible($next, $account->fresh() ?? $account, 'dritte@example.org');
        $this->manager->proposeResponsible($next, $account->fresh() ?? $account, 'org@example.org');
        $this->assertSame($owner->id, $account->fresh()?->responsible_proposed_id);
        $third->delete();
        $owner->delete();

        $this->assertNull($account->fresh()?->responsible_proposed_id);
        $this->assertNull($account->fresh()?->responsible_proposed_at);
        $details = (string) ServiceAccountAudit::query()->get()->toJson();
        $this->assertStringNotContainsString($owner->id, $details);
        $this->assertStringNotContainsString($third->id, $details);
        $this->assertSame(1, ServiceAccountAudit::query()->where('action', 'service.responsible_accepted')->where('details->tokens_revoked', 1)->count());
    }

    /** #821: Nach 14 Tagen gilt der Vorschlag nicht mehr */
    public function test_vorschlag_verfaellt(): void
    {
        [$account] = $this->kontoMitToken();
        $next = $this->userWithRoles([Role::ORG_ADMIN], 'neu@example.org');
        $account->forceFill(['responsible_proposed_id' => $next->id, 'responsible_proposed_at' => now()->subDays(15)])->save();
        $this->actingAs($next)->get('/admin/servicekonten')->assertInertia(fn (Assert $p) => $p->has('vorschlaege', 0));
        $this->post("/admin/servicekonten/{$account->id}/verantwortung/annehmen")->assertSessionHasErrors('verantwortung');
    }
}
