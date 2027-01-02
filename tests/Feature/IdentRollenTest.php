<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\ManagerRecipients;
use App\Access\RoleDisplay;
use App\Access\Schema2\Manifest;
use App\Access\Service\ServiceAccountManager;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentRoles;
use App\Data\PersonalData;
use App\Mail\ServiceResponsibleLostNotice;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Organizations\OrganizationService;
use App\Support\GlossarySystemChecks;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Access\LocalStanding;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\RightsOverview;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Service\ServiceAccountResponsibleLost;
use EduKSX\Core\Service\ServiceResponsibles;
use EduKSX\Core\Testing\FakeIdent;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Rollen und zweiter Faktor aus EduKSX-Ident (#185, #186; KONZEPT-ROLLEN §8h MX1 bis MX15, Auflagen 127 bis 132). */
final class IdentRollenTest extends TestCase
{
    use WithIdentRoles;

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    public function test_rollen_aus_dem_token_und_faktor_von_ident(): void
    {
        $this->assertTrue(IdentRoles::enabled());
        $user = $this->person();
        $this->linkIdent($user);
        $this->platformRoles('moderator');

        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        // ohne eigenen zweiten Faktor in die Administration: Ident hat ihn belegt
        $this->freshRequest();
        $this->get('/admin/vorschlaege')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.can.moderate', true)->where('identHinweis', null)->missing('auth.can.manage-users'));
        $this->get('/admin/benutzer')->assertForbidden();
    }

    /** #838: Kopfzeile und «Mein Konto» nennen die Rolle aus Ident, nie die ruhende lokale oder eine bisherige. */
    public function test_anzeige_der_wirksamen_rolle_ueber_ident(): void
    {
        $user = $this->userWithRoles([Role::DEVELOPER], 'lea@schule.example', false);
        $this->linkIdent($user);
        $this->localPlatformRole($user, 'operator');
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();

        $this->get('/konto')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.rolle', 'Moderation')->where('konto.rollen', [])
            ->where('konto.rollen_wirksam', [['name' => 'Moderation', 'ident' => true, 'bis' => now('UTC')->addMonths(3)->subSecond()->setTimezone((string) config('app.timezone'))->toDateString()]])
            // Rechteübersicht (#892): Herkunft Ident, Bezeichnungen statt Schlüssel, die ruhende lokale Rolle nur unter «inactive»
            ->where('rechte.session', 'full')->has('rechte.roles', 1)->where('rechte.roles.0.name', 'Moderation')->where('rechte.roles.0.origin', 'ident')
            ->where('rechte.roles.0.rights', ['Vorschläge prüfen', 'Begriffe bearbeiten (Entwurf)'])->where('rechte.assigned_by', null));
    }

    /** #901: Die Rolle «developer» aus Ident gibt nur den Entwicklermodus frei, die Betriebsrolle nicht. */
    public function test_entwicklermodus_ueber_ident(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        foreach (['operator' => false, 'developer' => true] as $role => $allowed) {
            $this->platformRoles($role);
            $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
            $this->freshRequest();
            $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('entwicklermodus', $allowed));
            $this->get('/admin')->assertStatus($allowed ? 403 : 200);
            $this->post('/abmelden');
            $this->freshRequest();
        }
    }

    /** Das Menü der Administration zeigt alle Bereiche der Rollen aus Ident, auch wenn die Bestätigung schon abgelaufen ist. */
    public function test_menue_mit_allen_plattformrollen_ueber_ident(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->platformRoles('operator', 'editor', 'user_manager', 'service_manager', 'moderator');
        $this->schoolRole();   // dazu eine Rolle an der eigenen Schule, wie bei einer Lehrperson mit Verwaltungsaufgaben
        $this->ident->authTime = now()->getTimestamp();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $menu = function (Assert $p): Assert {
            foreach (['edit-terms', 'moderate', 'lists', 'import', 'manage-users', 'service-tokens', 'settings', 'system'] as $right) {
                $p->where("auth.can.{$right}", true);
            }

            return $p;
        };
        $this->freshRequest();
        $this->get('/')->assertOk()->assertInertia($menu);
        $this->freshRequest();
        $this->get('/admin')->assertOk()->assertInertia($menu);

        $this->travel(11)->minutes();
        $this->synced('00000000-0000-0000-0000-000000000000');
        $this->synced($this->ident->organization);
        $this->freshRequest();
        $this->get('/')->assertOk()->assertInertia($menu);
    }

    /** Der Hinweis der Benutzerverwaltung verlinkt nur eine Seite «Rechte», die das Konto öffnen kann. */
    public function test_link_zu_den_rechten_nur_wenn_erreichbar(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->platformRoles('user_manager');
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/admin/benutzer')->assertOk()->assertInertia(fn (Assert $p) => $p->where('rechte_core', ['pfad' => '/rechte/plattform', 'ident' => true]));
        // Core #507: Die Benutzerverwaltung vergibt dort nur fachliche Plattformrollen, den Betrieb sieht sie nicht
        $this->get('/rechte')->assertRedirect('/rechte/plattform');
        $this->get('/rechte/plattform')->assertOk()->assertSee('value="moderator"', false)->assertDontSee('value="operator"', false);

        $this->post('/abmelden');
        $this->freshRequest();
        $this->platformRoles('user_manager', 'operator');
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        foreach (['/admin/benutzer', "/admin/benutzer/{$user->id}", '/admin/rollen'] as $page) {
            $this->get($page)->assertOk()->assertInertia(fn (Assert $p) => $p->where('rechte_core.pfad', '/rechte/plattform'));
        }
        $this->get('/rechte/plattform')->assertOk();
        $this->get('/rechte')->assertRedirect('/rechte/plattform');   // erste erlaubte Seite (Core #507)
    }

    /** Core #504: Stellt Ident für das Glossary kein Token aus, sagt die Anmeldeseite, an wen man sich wendet, statt zum Wiederholen aufzufordern. */
    public function test_ohne_rolle_bei_ident_klare_meldung(): void
    {
        $this->linkIdent($this->person());
        $this->ident->mode = 'refused';

        $this->viaIdent('/anmelden/extern/ident')->assertSessionHas(Federation::FAILURE, fn (string $text): bool => ! str_contains($text, 'nochmals') && str_contains($text, 'wenden'));
        $this->assertGuest();
        // Core #508: Der Link auf der Anmeldeseite führt bei Ident zur Kontoauswahl
        $weiter = route('eduksx.federation.redirect', ['provider' => 'ident', 'konto' => 'waehlen']);
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identFehler', true)->where('identAnderesKonto', $weiter));
        $this->assertStringContainsString('prompt=select_account', (string) $this->get($weiter)->headers->get('Location'));
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identAnderesKonto', null));
        $this->assertStringContainsString('token_refused', (string) json_encode(DB::table('security_events')->get()));
    }

    /** Ohne Rolle mit Rechten: nur die Grundrechte, auch in der Anzeige. */
    public function test_anzeige_ohne_rolle_ueber_ident(): void
    {
        $user = $this->userWithRoles([Role::MODERATOR], 'lea@schule.example', false);
        $this->linkIdent($user);
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();

        $this->get('/konto')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.rolle', 'Benutzer')->where('konto.rollen_wirksam', []));
    }

    /** #838: Lokal zeigt die Anzeige die wirksame Zuweisung, nicht die bisherige Rolle. */
    public function test_anzeige_der_wirksamen_rolle_lokal(): void
    {
        $user = $this->userWithRoles([Role::DEVELOPER], 'betrieb@schule.example', true);
        $this->localPlatformRole($user, 'moderator');
        $this->localPlatformRole($user, 'editor');   // Redaktion vergibt neben Ident nur Ident (MX8)
        $this->actingAs($user)->withSession([StepUp::SESSION => now()->getTimestamp()]);

        $this->get('/konto')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.rolle', 'Moderation')
            ->has('konto.rollen_wirksam', 1)->where('konto.rollen_wirksam.0.name', 'Moderation')->where('konto.rollen_wirksam.0.ident', false)
            ->where('rechte.roles.0.name', 'Moderation')->where('rechte.roles.0.origin', 'local'));
    }

    /** Jede Modulrolle mit Rechten für Personen hat eine Bezeichnung. */
    public function test_jede_rolle_hat_eine_bezeichnung(): void
    {
        $this->assertEqualsCanonicalizing(array_values(array_diff(array_keys(Manifest::ROLES), ['proposal_service'])), array_keys(array_diff_key(RoleDisplay::LABELS, [Manifest::MEMBER_ROLE => 1])));
        $this->assertSame(['Modulrolle «proposal_service»: Bezeichnung für die Rechteübersicht fehlt.'], RightsOverview::problems());   // nur Servicekonten
    }

    /** FA5, FA8: Die gewöhnliche Anmeldung fordert weder Name noch Adresse an; das Token fürs Abmelden nennt sie nicht. */
    public function test_gewoehnliche_anmeldung_ohne_name_und_adresse(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->ident->extraClaims = ['email' => 'lea@schule.example', 'email_verified' => true, 'given_name' => 'Lea', 'family_name' => 'Muster'];
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertAuthenticatedAs($user);

        $this->assertSame(['openid offline_access'], array_column($this->ident->authorizations, 'scope'));
        $token = (string) (IdentClaims::take(request())['id_token'] ?? '');
        $this->assertNotSame('', $token);
        $this->assertSame([], array_intersect(['email', 'given_name', 'family_name'], array_keys((array) json_decode(JWT::urlsafeB64Decode(explode('.', $token)[1]), true))));
    }

    /** MX2, MX4: nie die lokale Rolle, auch nicht ohne Rolle im Token oder ohne Token. */
    public function test_ueber_ident_gilt_nie_eine_lokale_rolle(): void
    {
        $user = $this->person(twoFactor: true);
        $this->localPlatformRole($user, 'moderator');
        $this->assertContains('moderate', $user->fresh()->permissions());
        $this->linkIdent($user);   // Zeile ohne Ereignis: Die Zuweisung ruht noch nicht, gilt aber schon nicht mehr
        $this->assertNotContains('moderate', $user->fresh()->permissions());

        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth.can.moderate')->where('identHinweis', null));

        IdentClaims::forget(request());
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth.can.moderate')->where('identHinweis', AccessSession::RENEW));
        $this->get('/admin')->assertRedirect('/konto');
    }

    /** MX5: Mit Passwort angemeldet hat das verknüpfte Konto nur Grundrechte und sieht warum. */
    public function test_lokale_anmeldung_eines_verknuepften_kontos(): void
    {
        $user = $this->person(twoFactor: true);
        $this->localPlatformRole($user, 'moderator');
        $this->linkIdent($user);
        $this->platformRoles('moderator');

        $this->actingAs($user)->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('identHinweis', AccessSession::LINKED)->missing('auth.can.moderate')->where('moderation.ident', true));
        $this->get('/admin')->assertRedirect('/konto');

        // von dort zu Ident: dieselbe Person, danach gelten die Rollen aus dem Token
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('identHinweis', null)->where('auth.can.moderate', true));
    }

    public function test_anderes_konto_bei_ident_wechselt_die_sitzung_nicht(): void
    {
        $this->linkIdent($this->person('fremd@schule.example'));
        $user = $this->person();
        $this->linkIdent($user, 'fake-sub-0002');
        $this->platformRoles('moderator');

        $this->actingAs($user);
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertAuthenticatedAs($user);
        $this->actingAs($user->fresh())->get('/konto')->assertInertia(fn (Assert $p) => $p->missing('auth.can.moderate'));
    }

    /** R7: Die Bestätigung läuft bei Ident und zählt ab dem Zeitpunkt im Token. */
    public function test_abgelaufene_bestaetigung_fuehrt_zu_ident(): void
    {
        $user = $this->person(twoFactor: true);
        $this->linkIdent($user);
        $this->platformRoles('moderator');
        $this->ident->authTime = now()->getTimestamp();
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertAuthenticatedAs($user);   // kein eigener Code, Ident hat den Faktor belegt

        $this->travel(11)->minutes();
        $this->synced('00000000-0000-0000-0000-000000000000');
        $this->synced($this->ident->organization);
        $this->freshRequest();
        // ein eigener Code zählt in dieser Sitzung nicht
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $this->get('/admin/vorschlaege')->assertRedirect(route('eduksx.federation.step-up', ['provider' => 'ident']));
        $this->get(route('eduksx.step-up'))->assertRedirect(route('eduksx.federation.step-up', ['provider' => 'ident']));
        $this->post(route('eduksx.step-up.verify'), ['code' => Totp::code(self::TOTP_SECRET)])->assertRedirect(route('eduksx.federation.step-up', ['provider' => 'ident']));

        // ohne zweiten Faktor bei Ident: Meldung statt Kreis
        $this->ident->mfa = false;
        $this->viaIdent('/anmelden/extern/ident/bestaetigen')->assertRedirect(route('eduksx.step-up'));
        $this->get(route('eduksx.step-up'))->assertRedirect('/konto')->assertSessionHasErrors('ident');

        $this->ident->mfa = true;
        $this->get('/admin/vorschlaege');
        $this->viaIdent('/anmelden/extern/ident/bestaetigen')->assertRedirect(url('/admin/vorschlaege'));
        $this->freshRequest();
        $this->get('/admin/vorschlaege')->assertOk();
    }

    /** Ohne belegten Faktor bei Ident verlangt das Glossary den eigenen; Rechte mit erhöhtem Schutz gibt es so nicht. */
    public function test_ohne_faktor_bei_ident_gilt_der_eigene_code(): void
    {
        $user = $this->person(twoFactor: true);
        $this->linkIdent($user);
        $this->platformRoles('moderator');
        $this->ident->mfa = false;
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)]);
        $this->assertAuthenticatedAs($user);
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth.can.moderate')->where('identHinweis', AccessSession::RENEW));
    }

    public function test_verknuepfen_in_mein_konto_laesst_ruhen_und_uebernimmt_die_rollen(): void
    {
        $user = $this->person(twoFactor: true);
        $this->localPlatformRole($user, 'editor');
        $this->platformRoles('moderator');
        $location = (string) $this->actingAs($user)->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD, 'code' => Totp::code(self::TOTP_SECRET)], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        $this->get($this->ident->authorize($location))->assertRedirect('/konto')->assertSessionHasNoErrors();

        $this->assertNotNull(DB::table('access_platform_assignments')->where('subject', $user->id)->value('dormant_at'));
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('identHinweis', null)->where('auth.can.moderate', true)->missing('auth.can.publish'));
        // Auskunft nennt die ruhende Rolle (MX6)
        $rows = app(PersonalData::class)->export($user->fresh())['tables']['access_platform_assignments']['rows'];
        $this->assertSame('editor', $rows[0]['role']);
        $this->assertNotNull($rows[0]['dormant_at']);
    }

    /** Von der Anmeldeseite: nach dem Passwort einmal zurück zu Ident, damit die Rollen gelten. */
    public function test_verknuepfen_auf_der_anmeldeseite(): void
    {
        $user = $this->person();
        $this->platformRoles('moderator');
        $this->get($this->ident->authorize((string) $this->viaIdent('/anmelden/extern/ident')->headers->get('Location')))->assertRedirect(route('eduksx.federation.link'));
        $this->get(route('eduksx.federation.link'))->assertSee('ruhen');
        $this->post(route('eduksx.federation.link.confirm'), ['login' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/extern/ident');
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('auth.can.moderate', true)->where('identHinweis', null));
    }

    public function test_einziger_organisations_admin_regelt_zuerst_die_nachfolge(): void
    {
        $user = $this->person(twoFactor: true);
        $organization = $this->organization($user);
        $this->actingAs($user)->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD, 'code' => Totp::code(self::TOTP_SECRET)])->assertSessionHasErrors('ident');
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->whereNot('ident.hindernis', null));

        $other = $this->person('noe@schule.example', true);
        $organization->members()->create(['user_id' => $other->id, 'role' => 'admin', 'status' => 'active']);
        $this->assertNull(IdentLinkEffects::blocksLinking($user));
    }

    /** MX5, MX6: Der Organisations-Admin ruht, auch nach dem Lösen; nur ein anderer hebt es auf. */
    public function test_organisations_admin_ruht_und_kommt_nicht_von_selbst_zurueck(): void
    {
        $user = $this->person(twoFactor: true);
        $other = $this->person('noe@schule.example', true);
        $organization = $this->organization($user);
        $organization->members()->create(['user_id' => $other->id, 'role' => 'admin', 'status' => 'active']);
        $service = app(OrganizationService::class);
        $link = $this->linkIdent($user);
        $this->assertFalse($service->mayManage($user, $organization));   // sofort, auch vor dem täglichen Lauf
        $this->assertSame(1, IdentLinkEffects::restAll());
        $member = OrganizationMember::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($member->isDormantAdmin());
        $this->assertNotNull($service->foundingBlockedReason($user));

        try {
            $service->setAdmin($other, $member, true);
            $this->fail('Ein verknüpftes Konto darf nicht Organisations-Admin werden.');
        } catch (AccessDenied) {
        }
        DB::table(Federation::TABLE)->where('id', $link)->delete();
        $this->assertFalse($service->mayManage($user->fresh(), $organization));
        $service->setAdmin($other, $member->fresh(), true);
        $this->assertTrue($service->mayManage($user->fresh(), $organization));
    }

    /** Auflage 131: Der Vermerk überdauert eine Wiederherstellung, auch wenn die Verknüpfung inzwischen gelöst ist. */
    public function test_nach_der_wiederherstellung_ruht_der_organisations_admin(): void
    {
        $user = $this->person(twoFactor: true);
        $other = $this->person('noe@schule.example', true);
        $organization = $this->organization($user);
        $organization->members()->create(['user_id' => $other->id, 'role' => 'admin', 'status' => 'active']);
        $location = (string) $this->actingAs($user)->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD, 'code' => Totp::code(self::TOTP_SECRET)], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        $this->get($this->ident->authorize($location))->assertRedirect('/konto');
        $this->assertFalse(app(OrganizationService::class)->mayManage($user->fresh(), $organization));

        // Stand der Sicherung: noch nicht verknüpft; das Sicherheitsprotokoll bleibt
        DB::table(Federation::TABLE)->delete();
        DB::table('organization_members')->update(['admin_dormant_at' => null]);
        $this->assertSame(1, IdentLinkEffects::restSince(CarbonImmutable::now()->subHour()));
        $this->assertFalse(app(OrganizationService::class)->mayManage($user->fresh(), $organization));
        $this->assertTrue(app(OrganizationService::class)->mayManage($other, $organization));
    }

    public function test_verknuepftes_konto_rueckt_bei_einer_loeschung_nicht_nach(): void
    {
        $user = $this->person(twoFactor: true);
        $linked = $this->person('noe@schule.example');
        $organization = $this->organization($user);
        $organization->members()->create(['user_id' => $linked->id, 'role' => 'member', 'status' => 'active']);
        $this->linkIdent($linked);
        $user->delete();

        $this->assertNotNull($organization->fresh());
        $this->assertSame('member', OrganizationMember::query()->where('user_id', $linked->id)->value('role'));
        $this->assertNotNull(collect(GlossarySystemChecks::run())->first(fn ($c): bool => $c->name === 'Organisationen ohne Organisations-Admin'));
    }

    /** Auflage 129: Für verknüpfte Konten gelten die Regeln für erhöhte Rechte. */
    public function test_zweiter_faktor_eines_verknuepften_kontos_nur_durch_die_verwaltung(): void
    {
        $admin = $this->person(twoFactor: true);
        $linked = $this->person('noe@schule.example', true);
        $organization = $this->organization($admin);
        $member = $organization->members()->create(['user_id' => $linked->id, 'role' => 'member', 'status' => 'active']);
        $this->assertFalse($linked->countsAsPrivileged());
        $this->linkIdent($linked);
        $this->assertTrue($linked->countsAsPrivileged());
        $this->assertTrue(LocalStanding::countsAsPrivileged((string) $linked->id));

        $this->expectException(AccessDenied::class);
        app(OrganizationService::class)->resetTwoFactor($admin, $member);
    }

    /** Auflage 129: Rechte aus Ident sind unbekannt; ein verknüpftes Konto verwaltet nur der Plattformbetrieb. */
    public function test_verknuepftes_konto_verwaltet_nur_der_betrieb(): void
    {
        IdentTransitions::connect();
        $manager = $this->person(twoFactor: true);
        $this->localPlatformRole($manager, 'user_manager');
        $operator = $this->person('betrieb@schule.example', true);
        $this->localPlatformRole($operator, 'operator');
        $this->localPlatformRole($operator, 'user_manager');
        $target = $this->person('noe@schule.example', true);
        $session = [StepUp::SESSION => now()->getTimestamp()];
        $this->actingAs($manager->fresh())->withSession($session)->get('/konto');
        $this->assertTrue(AccountManager::mayManage(auth()->user(), $target));
        $this->linkIdent($target);
        $this->assertFalse(AccountManager::mayManage(auth()->user(), $target));
        $this->actingAs($operator->fresh())->withSession($session)->get('/konto');
        $this->assertTrue(auth()->user()->isDeveloper());
        $this->assertTrue(AccountManager::mayManage(auth()->user(), $target));
    }

    /** Ein abgewiesenes Verknüpfen nimmt der lokalen Sitzung nichts; Abmelden beendet auch die Sitzung bei Ident. */
    public function test_abgewiesenes_verknuepfen_laesst_lokale_rollen(): void
    {
        $this->linkIdent($this->person('fremd@schule.example'));
        $user = $this->person(twoFactor: true);
        $this->localPlatformRole($user, 'moderator');
        $this->actingAs($user)->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $location = (string) $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD, 'code' => Totp::code(self::TOTP_SECRET)], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        $this->get($this->ident->authorize($location))->assertRedirect('/konto')->assertSessionHasErrors('ident');

        $this->actingAs($user->fresh())->get('/admin/vorschlaege')->assertOk()->assertInertia(fn (Assert $p) => $p->where('identHinweis', null)->where('auth.can.moderate', true));
        $this->post('/abmelden')->assertOk()->assertSee(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->assertGuest();
    }

    /** Befund der Prüfung: Eine Organisation bleibt nie ohne Mitglied zurück. */
    public function test_ruhender_einziger_admin_nimmt_die_organisation_mit(): void
    {
        foreach (['austritt', 'loeschung'] as $way) {
            $user = $this->person($way.'@schule.example');
            $organization = $this->organization($user, name: 'Schule '.$way);
            $this->linkIdent($user, 'fake-sub-'.$way);
            IdentLinkEffects::restAll();
            $this->assertCount(1, DB::table('security_events')->where('action', 'organization.admin_dormant')->where('target_id', $user->id)->get());
            $way === 'austritt' ? app(OrganizationService::class)->leave($user) : $user->delete();
            $this->assertNull(Organization::query()->find($organization->id), $way);
        }
    }

    /** Vor dem täglichen Lauf: Ein schon verknüpfter Organisations-Admin hat sofort keine Rechte mehr. */
    public function test_verknuepfter_admin_ohne_vermerk_hat_keine_rechte(): void
    {
        $user = $this->person(twoFactor: true);
        $other = $this->person('noe@schule.example');
        $organization = $this->organization($user);
        $organization->members()->create(['user_id' => $other->id, 'role' => 'member', 'status' => 'active']);
        $this->linkIdent($user);
        $this->assertNull(app(ServiceAccountManager::class)->adminOrganization($user));
        $this->actingAs($user)->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', false)->where('mitglieder.0.email', null)->where('mitglieder.1.email', null));
    }

    /** MX16: Die Anmeldung mit Passwort steht beim verknüpften Konto im Protokoll, sonst nicht. */
    public function test_lokale_anmeldung_steht_im_protokoll(): void
    {
        $user = $this->person();
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);
        $this->assertCount(0, $this->securityEvents('auth.local_login_linked'));
        $this->post('/abmelden');
        $this->linkIdent($user);
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertCount(1, $this->securityEvents('auth.local_login_linked'));
    }

    /** Rollen einer Organisation aus dem Token gelten nur, wenn das Glossary sie führt. */
    public function test_rollen_der_organisation_aus_dem_token(): void
    {
        $user = $this->person();
        $other = $this->person('noe@schule.example', true);
        $organization = $this->organization($other, $this->ident->organization);
        $organization->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active']);
        $this->linkIdent($user);
        $this->ident->roles['glossary'] = [['role' => 'org_service_manager', 'scopes' => ['organization' => $this->ident->organization], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => 'org_admin',
            'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d\TH:i:s\Z')]];
        ManifestReleases::baseline($this->ident->organization, 'GS-2026-1');   // freigegebener Stand der Rechte
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('auth.can.service-tokens', true)->missing('auth.can.moderate'));

        $organization->forceFill(['platform_id' => null])->save();
        $this->freshRequest();
        $this->get('/')->assertRedirect('/anmelden')->assertSessionHas('inertia.clear_history', true);   // nicht mehr zugeordnet: Die Sitzung endet (OA5)
        $this->assertGuest();
    }

    /** Auflagen 88, 132: Im Notfall zuerst alles beenden, dann widerrufen. */
    public function test_notfallbefehl_widerruft_zuletzt(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent('/anmelden/extern/ident');
        DB::table('sessions')->insert(['id' => 'andere-stelle', 'user_id' => $user->id, 'payload' => base64_encode((string) json_encode(session()->all())), 'last_activity' => now()->getTimestamp()]);
        config(['session.driver' => 'database']);
        $this->artisan('glossary:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Übung'])->expectsOutputToContain('widerrufen')->assertSuccessful();
        $this->assertCount(1, $this->ident->revoked);
        $this->assertSame(0, DB::table('sessions')->count());
    }

    /** Auflage 129: Wer nur über Ident verwaltet, zählt nicht als letztes Konto der Verwaltung im Glossary. */
    public function test_letztes_konto_zaehlt_nur_lokale_rollen(): void
    {
        IdentTransitions::connect();   // 30 Tage für die Rollen, die nur Ident vergibt (MX7)
        $local = $this->person(twoFactor: true);
        $this->localPlatformRole($local, 'user_manager');
        $linked = $this->person('noe@schule.example', true);
        $this->localPlatformRole($linked, 'user_manager');
        $this->linkIdent($linked);

        $this->assertTrue(app(AccountManager::class)->isProtected($local->fresh()));
        $this->assertFalse(app(AccountManager::class)->isProtected($linked->fresh()));
    }

    /** Auflage 132: Endet die Sitzung an anderer Stelle, wird das Refresh-Token bei Ident widerrufen. */
    public function test_sitzung_an_anderer_stelle_beenden_widerruft_das_token(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent('/anmelden/extern/ident');
        $payload = base64_encode((string) json_encode(session()->all()));
        DB::table('sessions')->insert(['id' => 'andere-stelle', 'user_id' => $user->id, 'payload' => $payload, 'last_activity' => now()->getTimestamp()]);
        config(['session.driver' => 'database']);

        app(AccountManager::class)->endSessions($user);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertCount(1, $this->ident->revoked);
    }

    public function test_kontoloeschung_entfernt_verknuepfung_und_rollen(): void
    {
        $user = $this->person();
        $this->localPlatformRole($user, 'moderator');
        $this->linkIdent($user);
        $user->delete();
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame(0, DB::table('access_platform_assignments')->count());
    }

    /** Auflage 130 */
    public function test_servicekonto_ohne_person_wird_gemeldet(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch', 'glossary.operations_email' => 'betrieb@plattform.example']);
        event(new ServiceAccountResponsibleLost('00000000-0000-4000-8000-0000000000aa', null, false, '2027-01-10T00:00:00Z'));
        Mail::assertQueued(ServiceResponsibleLostNotice::class, fn (ServiceResponsibleLostNotice $m): bool => str_contains($m->render(), '10.01.2027'));
        $this->assertTrue(config('eduksx.service_accounts.check_responsible'));
    }

    /** #821, Auflage 148: Organisations-Admins allein aus der Mitgliedschaft haben Zugang, solange ihre Aufgabe wirkt. */
    public function test_organisations_admin_aus_der_mitgliedschaft_gilt_nicht_als_ohne_zugang(): void
    {
        $user = $this->person();
        $this->assertSame(ServiceResponsibles::LOST, ServiceResponsibles::standing($user->id, null));
        $organization = $this->organization($user);
        $member = $organization->members()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(ServiceResponsibles::PRESENT, ServiceResponsibles::standing($user->id, $organization->id));
        $this->assertSame(ServiceResponsibles::PRESENT, ServiceResponsibles::standing($user->id, null));
        $this->assertSame(ServiceResponsibles::LOST, ServiceResponsibles::standing($user->id, (string) Str::uuid()));   // andere Organisation

        foreach ([['admin_dormant_at' => now()], ['role' => 'member'], ['status' => 'blocked']] as $change) {
            $member->forceFill(['admin_dormant_at' => null, 'role' => OrganizationMember::ADMIN, 'status' => 'active', ...$change])->save();
            $this->assertSame(ServiceResponsibles::LOST, ServiceResponsibles::standing($user->id, $organization->id));
        }
        $member->forceFill(['status' => 'active'])->save();
        $organization->forceFill(['locked_at' => now()])->save();
        $this->assertSame(ServiceResponsibles::LOST, ServiceResponsibles::standing($user->id, $organization->id));
        $organization->forceFill(['locked_at' => null])->save();
        $this->assertSame(ServiceResponsibles::PRESENT, ServiceResponsibles::standing($user->id, $organization->id));
        $user->forceFill(['status' => 'blocked'])->save();
        $this->assertSame(ServiceResponsibles::LOCKED, ServiceResponsibles::standing($user->id, $organization->id));
    }

    /** MX6: Eine ruhende Aufgabe als Organisations-Admin endet nach 12 Monaten, die Mitgliedschaft bleibt. */
    public function test_ruhender_organisations_admin_endet_nach_zwoelf_monaten(): void
    {
        $user = $this->person();
        $member = $this->organization($user)->members()->where('user_id', $user->id)->firstOrFail();
        $member->forceFill(['admin_dormant_at' => now()])->save();
        $this->travel(11)->months();
        $this->assertSame(0, IdentLinkEffects::endDormant());
        $this->travel(32)->days();
        $this->assertSame(1, IdentLinkEffects::endDormant());
        $this->assertSame(['member', null], [$member->fresh()->role, $member->fresh()->admin_dormant_at]);
    }

    /** MX14: Mails an die Verwaltung gehen an wirksame lokale Rollen, sonst ohne Namen an das Postfach des Betriebs. */
    public function test_empfaenger_der_mails_an_die_verwaltung(): void
    {
        IdentTransitions::connect();   // Übergang: lokale Plattformrollen wirken noch
        $lea = $this->person();
        $manager = $this->person('verwaltung@schule.example', true);
        $this->localPlatformRole($manager, 'user_manager');
        $this->assertSame(['verwaltung@schule.example'], ManagerRecipients::accounts($lea));
        $this->linkIdent($manager);
        $this->assertSame([], ManagerRecipients::accounts($lea));
        $this->assertNull(ManagerRecipients::fallback('Test'));
        config(['glossary.operations_email' => 'betrieb@eduksx.example']);
        $this->assertSame('betrieb@eduksx.example', ManagerRecipients::fallback('Test'));
    }

    /** R8: In einer Sitzung über Ident bestätigt die Verwaltung das Lösen dort, ein eigener Code zählt nicht. */
    public function test_verwaltung_loest_ueber_ident_mit_bestaetigung_dort(): void
    {
        $actor = $this->person(twoFactor: true);
        $this->linkIdent($actor);
        $target = $this->person('noe@schule.example');
        $this->linkIdent($target, 'fake-sub-0002');
        $this->platformRoles('operator', 'user_manager');
        $this->ident->authTime = now()->getTimestamp();
        $this->viaIdent('/anmelden/extern/ident');
        $this->travel(11)->minutes();
        $this->synced('00000000-0000-0000-0000-000000000000');
        $this->synced($this->ident->organization);
        $this->freshRequest();
        $url = "/admin/benutzer/{$target->id}/ident/loesen";
        $this->post($url, ['code' => Totp::code(self::TOTP_SECRET)], ['X-Inertia' => 'true']);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $target->id]);

        $this->ident->authTime = now()->getTimestamp();
        $this->viaIdent('/anmelden/extern/ident/bestaetigen');
        $this->freshRequest();
        $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.bei_ident', true));
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $target->id]);
    }

    public function test_systemseite(): void
    {
        $check = fn (): ?object => collect(GlossarySystemChecks::run())->first(fn ($c): bool => $c->name === 'Rollen aus EduKSX-Ident');
        $this->assertSame('eingeschaltet', $check()?->hint);
        config(['eduksx.access_state.local_with_ident' => false, 'glossary.ident.has_token' => false]);
        $this->assertStringContainsString('EDUKSX_IDENT_TOKEN', (string) $check()?->hint);
    }
}
