<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\Service\ServiceAccountManager;
use App\Mail\JoinRequested;
use App\Mail\OrganizationChangedByPlatform;
use App\Mail\OrganizationInvitationMail;
use App\Mail\OrganizationReported;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationJoinRequest;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Selbst gegründete Organisation nach Architektur KONZEPT-ROLLEN RO14 SG2–SG7 (#682). */
final class SelbstgruendungTest extends TestCase
{
    private OrganizationService $organizations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizations = app(OrganizationService::class);
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Mail::fake();
    }

    /** @return array{0: Organization, 1: User} */
    private function organisation(string $email = 'admin@schule-muster.example', string $name = 'Schule Muster'): array
    {
        $admin = $this->userWithRoles([Role::USER], $email);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $organization = $this->organizations->create($admin, $name);

        return [$organization, $admin->fresh() ?? $admin];
    }

    private function konto(string $email, bool $bestaetigt = true): User
    {
        $user = $this->userWithRoles([Role::USER], $email, false);
        $user->forceFill(['email_verified_at' => $bestaetigt ? now() : null])->save();

        return $user;
    }

    private function plattform(): User
    {
        return $this->userWithRoles([Role::ADMIN], 'rechte@plattform.example');
    }

    // ---------- SG2 und SG3 ----------

    public function test_sg2_ein_konto_gruendet_hoechstens_eine_organisation(): void
    {
        [$organization, $admin] = $this->organisation();
        // auch nach dem Austreten bleibt die Gründung gezählt
        $zweite = $this->userWithRoles([Role::USER], 'zwei@schule-muster.example');
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $zweite->id, 'role' => 'member', 'status' => 'active']);
        $this->organizations->setAdmin($admin, OrganizationMember::query()->where('user_id', $zweite->id)->firstOrFail(), true);
        $this->organizations->leave($admin);
        $this->assertNull($this->organizations->membershipOf($admin));

        $this->actingAs($admin)->post('/organisation', ['name' => 'Zweite'])->assertSessionHasErrors('name');
        $this->assertSame(1, DB::table('security_events')->where('action', 'organization.created')->where('result', 'denied')->count());
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('gruenden_gesperrt', 'Ein Konto gründet höchstens eine Organisation.'));
    }

    public function test_sg2_sperrfrist_nach_dem_loeschen(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin);
        $this->organizations->delete($admin, $organization);
        // Frist am Konto, nicht im Papierkorb (P9 Auflage 50)
        $this->assertNotNull($admin->fresh()?->organization_founding_blocked_until);
        Organization::onlyTrashed()->whereKey($organization->id)->update(['created_by_id' => null]);

        $this->expectDenied(fn () => $this->organizations->create($admin, 'Neue Schule'), 'erst ab dem');

        $this->travel(89)->days();
        $this->expectDenied(fn () => $this->organizations->create($admin, 'Neue Schule'), 'erst ab dem');

        $this->travel(2)->days();
        $neu = $this->organizations->create($admin, 'Neue Schule');
        $this->assertSame($admin->id, $neu->created_by_id);
    }

    public function test_sg2_sperrfrist_einstellbar(): void
    {
        $this->assertSame(90, Settings::default('organizations.refound_days'));
        $definition = Settings::DEFINITIONS['organizations.refound_days'];
        $this->assertSame([0, 365, 'Organisationen'], [$definition['min'], $definition['max'], $definition['group']]);

        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@plattform.example'), ['organizations.refound_days' => 0]);
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin);
        $this->organizations->delete($admin, $organization);
        $this->assertSame('Sofort wieder', $this->organizations->create($admin, 'Sofort wieder')->name);
    }

    public function test_sg2_sg3_gruendung_gibt_nur_die_rolle_organisations_admin(): void
    {
        $user = $this->userWithRoles([Role::USER], 'anna@schule.example');
        $before = $user->roleKeys();
        $organization = $this->organizations->create($user, 'Schule Anna');

        $after = ($user->fresh() ?? $user)->roleKeys();
        $this->assertSame([Role::ORG_ADMIN], array_values(array_diff($after, $before)));
        $this->assertSame([], array_filter($after, fn (string $k): bool => str_starts_with($k, 'governance')));
        // Gründung und erste Zuweisung im Protokoll, mit Kennung statt Name (P9 Auflage 49)
        $audit = DB::table('security_events')->where('action', 'organization.created')->where('result', 'ok')->first();
        $this->assertSame($organization->id, $audit->organization_id);
        $this->assertSame($user->id, $organization->created_by_id);
    }

    // ---------- SG4 ----------

    public function test_sg4_einladungen_verfallen_nach_14_tagen(): void
    {
        $this->assertSame(14, OrganizationInvitation::DAYS);
        [$organization, $admin] = $this->organisation();
        $this->organizations->invite($admin, $organization, 'lea@andere.example');
        $lea = $this->konto('lea@andere.example');
        $this->assertCount(1, $this->organizations->invitationsFor($lea));

        $this->travel(14)->days();
        $this->travel(1)->minutes();
        $this->assertSame([], $this->organizations->invitationsFor($lea));
    }

    public function test_sg4_hoechstens_50_offene_einladungen(): void
    {
        $this->assertSame(50, OrganizationInvitation::MAX_OPEN);
        [$organization, $admin] = $this->organisation();
        $adressen = implode(' ', array_map(fn (int $i): string => "p{$i}@andere.example", range(1, 52)));

        $result = $this->organizations->invite($admin, $organization, $adressen);
        $this->assertCount(50, $result['eingeladen']);
        $this->assertSame(['p51@andere.example', 'p52@andere.example'], $result['begrenzt']);
        $this->assertSame(50, $organization->invitations()->count());

        // Verlängern einer offenen Einladung zählt nicht neu
        $again = $this->organizations->invite($admin, $organization, 'p1@andere.example p53@andere.example');
        $this->assertSame(['p1@andere.example'], $again['eingeladen']);
        $this->assertSame(['p53@andere.example'], $again['begrenzt']);

        // Seite meldet die nicht eingeladenen Adressen
        $this->actingAs($admin)->post('/organisation/einladungen', ['adressen' => 'p54@andere.example'])
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'höchstens 50 offene Einladungen') && str_contains($s, 'p54@andere.example'));

        // abgelaufene zählen nicht
        $this->travel(15)->days();
        $this->assertCount(1, $this->organizations->invite($admin, $organization, 'p60@andere.example')['eingeladen']);
    }

    public function test_sg4_einladung_zeigt_wer_einlaedt_und_kennzeichen(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->organizations->invite($admin, $organization, 'lea@andere.example');
        Mail::assertQueued(OrganizationInvitationMail::class, fn (OrganizationInvitationMail $m): bool => $m->organization === 'Schule Muster' && $m->verified === false);

        $lea = $this->konto('lea@andere.example');
        $this->actingAs($lea)->get('/organisation')->assertInertia(fn (Assert $p) => $p
            ->where('meine_einladungen.0.organisation', 'Schule Muster')
            ->where('meine_einladungen.0.organisation_id', $organization->id)
            ->where('meine_einladungen.0.verifiziert', false));
    }

    // ---------- SG5 ----------

    public function test_sg5_keine_automatische_aufnahme_vorschlag_nur_mit_bestaetigung(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin)->put('/organisation/domain', ['setzen' => true])->assertSessionHasNoErrors();
        $lea = $this->konto('lea@schule-muster.example');

        // ohne Opt-in kein Vorschlag (P9 Auflage 43)
        $this->actingAs($lea)->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('vorschlag', null));
        $this->organizations->setDomainSuggestion($admin, $organization->fresh() ?? $organization, true);
        $this->assertTrue(DB::table('security_events')->where('action', 'organization.domain_suggestion')->where('result', 'ok')->exists());

        // Vorschlag auf der Seite, mit Kennzeichen
        $this->actingAs($lea)->get('/organisation')->assertInertia(fn (Assert $p) => $p
            ->where('vorschlag.id', $organization->id)
            ->where('vorschlag.name', 'Schule Muster')
            ->where('vorschlag.verifiziert', false)
            ->where('vorschlag.angefragt', false));

        // Beitritt anfragen: noch kein Mitglied, Anfrage einmal
        $this->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasNoErrors();
        $this->assertNull($this->organizations->membershipOf($lea));
        // Anfrage selbst ist kein Eintrag im Sicherheitsprotokoll; Nachweis in organization_join_requests (#736)
        $this->assertDatabaseMissing('security_events', ['action' => 'organization.join_requested']);
        $this->assertDatabaseHas('organization_join_requests', ['organization_id' => $organization->id, 'user_id' => $lea->id]);
        Mail::assertQueued(JoinRequested::class, fn (JoinRequested $m): bool => $m->hasTo('admin@schule-muster.example'));
        $this->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasErrors('organisation');
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('vorschlag.angefragt', true));

        // Admins sehen Name und Adresse, Mitglied erst nach Bestätigung
        $this->actingAs($admin)->get('/organisation')->assertInertia(fn (Assert $p) => $p
            ->where('anfragen.0.email', 'lea@schule-muster.example')
            ->where('anfragen.0.name', $lea->name)
            ->missing('organisation.domain.kandidaten'));
        $request = OrganizationJoinRequest::query()->firstOrFail();
        $this->post("/organisation/anfragen/{$request->id}/bestaetigen")->assertSessionHasNoErrors();
        $member = OrganizationMember::query()->where('user_id', $lea->id)->firstOrFail();
        $this->assertSame([$organization->id, 'domain', 'member', 'active'], [$member->organization_id, $member->joined_via, $member->role, $member->status]);
        $confirmed = DB::table('security_events')->where('action', 'organization.join_confirmed')->first();
        $this->assertSame($organization->id, $confirmed->organization_id);
        $this->assertSame($lea->id, $confirmed->target_id);

        // danach kein Vorschlag mehr
        $this->assertNull($this->organizations->domainSuggestion($lea->fresh() ?? $lea));
    }

    public function test_sg5_anfrage_ablehnen_verfallen_und_mit_konto_loeschen(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $lea = $this->konto('lea@schule-muster.example');
        $ben = $this->konto('ben@schule-muster.example');
        $eva = $this->konto('eva@schule-muster.example');

        // ablehnen: keine Mitgliedschaft, nur Kennungen im Protokoll
        $request = $this->organizations->joinBySuggestion($lea, $organization);
        $this->actingAs($admin)->post("/organisation/anfragen/{$request->id}/ablehnen")->assertSessionHasNoErrors();
        $this->assertNull($this->organizations->membershipOf($lea));
        $rejected = DB::table('security_events')->where('action', 'organization.join_rejected')->first();
        $this->assertSame($organization->id, $rejected->organization_id);

        // nur Organisations-Admins entscheiden
        $request = $this->organizations->joinBySuggestion($ben, $organization);
        $this->actingAs($eva)->post("/organisation/anfragen/{$request->id}/bestaetigen")->assertSessionHasErrors('organisation');
        $this->assertNull($this->organizations->membershipOf($ben));

        // nach 14 Tagen verfallen
        $this->travel(14)->days();
        $this->travel(1)->minutes();
        $this->expectDenied(fn () => $this->organizations->decideJoinRequest($admin, $request, true), 'verfallen');
        $this->flushSession();   // Sitzung nach 14 Tagen abgelaufen (Sitzungsdauer, #699)
        $this->actingAs($admin)->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('anfragen', []));
        $this->assertSame(0, OrganizationJoinRequest::query()->count());

        // geht mit dem Konto
        $this->organizations->joinBySuggestion($eva, $organization);
        $eva->delete();
        $this->assertSame(0, OrganizationJoinRequest::query()->count());

        // Ausschalten verwirft offene Anfragen
        $this->organizations->joinBySuggestion($ben->fresh() ?? $ben, $organization);
        $this->organizations->setDomainSuggestion($admin, $organization, false);
        $this->assertSame(0, OrganizationJoinRequest::query()->count());
        $this->assertNull($this->organizations->domainSuggestion($ben->fresh() ?? $ben));
    }

    public function test_sg5_vorschlag_nur_fuer_passende_bestaetigte_konten(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $unbestaetigt = $this->konto('ben@schule-muster.example', false);
        $fremd = $this->konto('eva@andere.example');

        $this->actingAs($unbestaetigt)->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasErrors('organisation');
        $this->actingAs($fremd)->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasErrors('organisation');
        $this->assertSame(1, OrganizationMember::query()->count());
        $this->assertSame(0, OrganizationJoinRequest::query()->count());
    }

    // ---------- SG6 ----------

    public function test_sg6_kennzeichen_nicht_verifiziert(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin)->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.verifiziert', false));
        $this->actingAs($this->plattform())->get('/admin/organisationen')->assertInertia(fn (Assert $p) => $p
            ->where('organisationen.0.verifiziert', false)->where('organisationen.0.gesperrt', false));
    }

    public function test_sg6_melden_ohne_namen_der_meldenden_person(): void
    {
        [$organization] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $plattform = $this->plattform();
        $lea = $this->konto('lea@schule-muster.example');
        $fremd = $this->konto('eva@andere.example');

        $this->actingAs($lea)->post("/organisation/{$organization->id}/melden", ['grund' => 'taeuschung'])->assertSessionHasNoErrors();
        $audit = DB::table('security_events')->where('action', 'organization.reported')->where('result', 'ok')->first();
        $this->assertSame($organization->id, $audit->organization_id);
        $this->assertSame(['grund' => 'taeuschung'], json_decode((string) $audit->details, true));
        Mail::assertQueued(OrganizationReported::class, fn (OrganizationReported $m): bool => $m->hasTo($plattform->email)
            && $m->reason === 'täuscht eine Schule oder Behörde vor' && ! str_contains(serialize($m), $lea->name));

        // Akteur bleibt im Protokoll der Plattform (P9 Auflage 46, Variante «Nur die Plattform»)
        $this->assertSame($lea->id, $audit->actor_id);

        // ungültiger Grund und nicht sichtbare Organisation abgewiesen
        $this->post("/organisation/{$organization->id}/melden", ['grund' => 'frei'])->assertSessionHasErrors('grund');
        $this->actingAs($fremd)->post("/organisation/{$organization->id}/melden", ['grund' => 'name'])->assertSessionHasErrors('organisation');
    }

    public function test_sg6_melden_begrenzt(): void
    {
        [$organization] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $lea = $this->konto('lea@schule-muster.example');
        $this->actingAs($lea);
        foreach (range(1, 5) as $i) {
            $this->post("/organisation/{$organization->id}/melden", ['grund' => 'anderes'])->assertSessionHasNoErrors();
        }
        $this->post("/organisation/{$organization->id}/melden", ['grund' => 'anderes'])->assertStatus(429);
    }

    public function test_sg6_plattform_umbenennen_sperren_verifizieren(): void
    {
        [$organization, $admin] = $this->organisation();
        $plattform = $this->plattform();
        $this->actingAs($plattform);

        $this->put("/admin/organisationen/{$organization->id}/name", ['name' => 'Privater Lesekreis'])->assertSessionHasNoErrors();
        $this->assertSame('Privater Lesekreis', $organization->fresh()?->name);
        $this->post("/admin/organisationen/{$organization->id}/verifizieren")->assertSessionHasNoErrors();
        $this->assertNotNull($organization->fresh()?->verified_at);
        $this->post("/admin/organisationen/{$organization->id}/sperren")->assertSessionHasNoErrors();
        $this->assertNotNull($organization->fresh()?->locked_at);

        foreach (['organization.renamed_by_platform', 'organization.verified', 'organization.locked'] as $action) {
            $audit = DB::table('security_events')->where('action', $action)->where('result', 'ok')->first();
            $this->assertSame($organization->id, $audit->organization_id, $action);
        }

        // gesperrt: keine Einladungen, keine Verwaltung, kein Beitritt
        $locked = $organization->fresh() ?? $organization;
        $this->expectDenied(fn () => $this->organizations->invite($admin, $locked, 'x@andere.example'), 'gesperrt');
        $this->expectDenied(fn () => $this->organizations->rename($admin, $locked, 'Neu'), 'gesperrt');

        $this->post("/admin/organisationen/{$organization->id}/entsperren")->assertSessionHasNoErrors();
        $this->assertNull($organization->fresh()?->locked_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'organization.unlocked')->exists());
    }

    public function test_sg6_gesperrt_kein_beitritt(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $this->organizations->invite($admin, $organization, 'lea@andere.example');
        $this->organizations->lockByPlatform($this->plattform(), $organization, true);
        $organization->refresh();

        $lea = $this->konto('lea@andere.example');
        $invitation = OrganizationInvitation::query()->firstOrFail();
        $this->expectDenied(fn () => $this->organizations->accept($lea, $invitation), 'gesperrt');

        $ben = $this->konto('ben@schule-muster.example');
        $this->assertNull($this->organizations->domainSuggestion($ben));
        $this->expectDenied(fn () => $this->organizations->joinBySuggestion($ben, $organization), 'gesperrt');
    }

    public function test_sg6_plattformaktionen_nur_mit_recht(): void
    {
        [$organization, $admin] = $this->organisation();
        $moderator = $this->userWithRoles([Role::MODERATOR], 'mod@plattform.example');

        // Organisations-Admin ohne Plattformrecht: Service weist ab
        $this->expectDenied(fn () => $this->organizations->lockByPlatform($admin, $organization, true), 'Rechteverwaltung der Plattform');
        $this->expectDenied(fn () => $this->organizations->verify($moderator, $organization), 'Rechteverwaltung der Plattform');
        $this->expectDenied(fn () => $this->organizations->renameByPlatform($moderator, $organization, 'X'), 'Rechteverwaltung der Plattform');
        $this->assertTrue(DB::table('security_events')->where('action', 'organization.locked')->where('result', 'denied')->exists());

        // Route nur mit «manage-users»
        $this->actingAs($moderator)->post("/admin/organisationen/{$organization->id}/sperren")->assertForbidden();
        $this->assertNull($organization->fresh()?->locked_at);
        $this->assertNull($organization->fresh()?->verified_at);
    }

    public function test_sg6_plattformaktionen_brauchen_zweiten_faktor(): void
    {
        [$organization] = $this->organisation();
        $ohne = $this->userWithRoles([Role::ADMIN], 'ohne@plattform.example', false);
        $this->expectDenied(fn () => $this->organizations->verify($ohne, $organization), 'zweiten Faktor');
    }

    public function test_sg6_meldung_nie_im_verlauf_der_organisation_und_eine_mail_je_tag(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_suggestion' => true])->save();
        $plattform = $this->plattform();
        $lea = $this->konto('lea@schule-muster.example');
        $ben = $this->konto('ben@schule-muster.example');
        Cache::flush();

        $this->actingAs($lea)->post("/organisation/{$organization->id}/melden", ['grund' => 'name'])->assertSessionHasNoErrors();
        $this->actingAs($ben)->post("/organisation/{$organization->id}/melden", ['grund' => 'anderes'])->assertSessionHasNoErrors();
        // zwei Meldungen im Protokoll, aber nur eine Mail je Organisation und Tag
        $this->assertSame(2, DB::table('security_events')->where('action', 'organization.reported')->where('result', 'ok')->count());
        Mail::assertQueuedCount(1);
        Mail::assertQueued(OrganizationReported::class, fn (OrganizationReported $m): bool => $m->hasTo($plattform->email));

        // Organisations-Admins sehen die Meldung nie in ihrem Verlauf
        $response = $this->actingAs($admin)->get('/organisation')->assertOk();
        $verlauf = json_encode($response->viewData('page')['props']['verlauf'] ?? []) ?: '';
        $this->assertStringNotContainsString('gemeldet', $verlauf);
        $this->assertStringNotContainsString('reported', $verlauf);
        $this->assertStringNotContainsString($lea->name, $verlauf);
    }

    public function test_sg6_plattform_aenderung_mail_an_admins_und_verlauf_ohne_namen(): void
    {
        [$organization, $admin] = $this->organisation();
        $plattform = $this->plattform();
        $plattform->forceFill(['first_name' => 'Petra', 'last_name' => 'Plattform'])->save();

        $this->organizations->renameByPlatform($plattform, $organization, 'Privater Lesekreis');
        $this->organizations->lockByPlatform($plattform, $organization->fresh() ?? $organization, true);
        $this->organizations->lockByPlatform($plattform, $organization->fresh() ?? $organization, false);

        foreach (['renamed', 'locked', 'unlocked'] as $change) {
            Mail::assertQueued(OrganizationChangedByPlatform::class, fn (OrganizationChangedByPlatform $m): bool => $m->hasTo('admin@schule-muster.example')
                && $m->change === $change && ! str_contains(serialize($m), 'Petra'));
        }

        // Verlauf der Organisation: «Verwaltung der Plattform» statt des Namens (P9 Auflage 47)
        $response = $this->actingAs($admin)->get('/organisation')->assertOk();
        $verlauf = collect($response->viewData('page')['props']['verlauf'] ?? []);
        $this->assertTrue($verlauf->contains(fn (array $e): bool => $e['wer'] === 'Verwaltung der Plattform' && str_contains($e['details'], 'Privater Lesekreis')));
        $this->assertTrue($verlauf->contains(fn (array $e): bool => $e['wer'] === 'Verwaltung der Plattform' && str_contains($e['details'], 'Gesperrt durch die Plattform')));
        $this->assertStringNotContainsString('Petra', json_encode($verlauf->all()) ?: '');
        // wer gehandelt hat, steht im Protokoll der Plattform
        $this->assertSame($plattform->id, DB::table('security_events')->where('action', 'organization.locked')->value('actor_id'));
    }

    public function test_sg6_gesperrte_organisation_token_abgewiesen(): void
    {
        [$organization, $admin] = $this->organisation();
        $manager = app(ServiceAccountManager::class);
        $account = $manager->create($admin, 'Intranet', 'Begriffe der Schule', ['glossary:terms.read']);
        ['plain' => $plain] = $manager->createToken($admin, $account, 'Produktion', 30);
        $header = ['Authorization' => "Bearer {$plain}"];
        $this->getJson('/api/v1/org/terms', $header)->assertOk();

        $plattform = $this->plattform();
        $this->organizations->lockByPlatform($plattform, $organization, true);
        $this->getJson('/api/v1/org/terms', $header)->assertForbidden()
            ->assertJsonPath('type', fn (string $type): bool => str_ends_with($type, '/organization_locked'));
        $this->assertDatabaseHas('service_account_audit', ['service_account_id' => $account->id, 'action' => 'token.used', 'result' => 'denied']);

        $this->organizations->lockByPlatform($plattform, $organization->fresh() ?? $organization, false);
        $this->getJson('/api/v1/org/terms', $header)->assertOk();
    }

    // ---------- SG7 ----------

    public function test_sg7_gruender_bei_kontoloeschung_anonymisiert(): void
    {
        [$organization, $admin] = $this->organisation();
        $member = $this->konto('lea@andere.example');
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $member->id, 'role' => 'member', 'status' => 'active']);

        // zweite, schon gelöschte Gründung (Papierkorb)
        $alt = Organization::query()->create(['name' => 'Alte Gründung', 'created_by_id' => $admin->id]);
        $alt->delete();

        $admin->delete();
        $this->assertNull($organization->fresh()?->created_by_id);
        $this->assertNull(Organization::withTrashed()->findOrFail($alt->id)->created_by_id);
    }

    /** @param  callable(): mixed  $action */
    private function expectDenied(callable $action, string $text): void
    {
        try {
            $action();
            $this->fail('AccessDenied erwartet');
        } catch (AccessDenied $e) {
            $this->assertStringContainsString($text, $e->getMessage());
        }
    }
}
