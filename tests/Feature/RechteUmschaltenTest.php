<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\CoreAccess;
use App\Access\Permission;
use App\Access\RoleDisplay;
use App\Access\RoleManager;
use App\Access\Schema2\AccessSwitchMail;
use App\Access\Schema2\Manifest;
use App\Access\Schema2\PreviousRoles;
use App\Http\Middleware\RequireAssignmentExpiry;
use App\Http\Middleware\RequireTwoFactor;
use App\Mail\AccessSwitchNotice;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Support\DeveloperMode;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\EmergencyAccountSetup;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\PlatformAudit;
use EduKSX\Core\Access\RoleProposals;
use EduKSX\Core\Access\RoleTakeoverSource;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Http\Middleware\EnsureRecentTwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Umschalten der Rechte auf das Rollenmodell aus Core (#682, Plan Abschnitt 8, S1–S10; Auflagen 13, 15, 69–75).
 * Nur erfundene Daten, Adressen unter `.example`.
 */
class RechteUmschaltenTest extends TestCase
{
    private const AUFTRAG = 'GS-2026-17';

    protected function tearDown(): void
    {
        CoreAccess::refresh();
        AccessAdmin::using(null);
        AccessAudit::using(null);
        parent::tearDown();
    }

    public function test_schalter_aus_alles_wie_bisher(): void
    {
        // S1, S10: ab Werk aus; Rollen des Glossary geben die Rechte, kein Manifest, keine Quelle der Übernahme
        $admin = $this->admin();
        $this->assertFalse(CoreAccess::active());
        $this->assertNull(config('eduksx.access.schema'));
        $this->assertFalse(app()->bound(RoleTakeoverSource::class));
        $this->assertTrue(Gate::forUser($admin)->allows('publish'));
        $this->assertContains('manage-users', $admin->permissions());
        $this->assertNull(DB::table('settings')->where('key', CoreAccess::SINCE)->value('value'));
        $this->assertSame('ok', collect(CoreAccess::checks())->firstWhere('pruefung', 'Rollenmodell')['status'] ?? null);
        // die Tabellen aus Core sind trotzdem angelegt (Migrationen laufen immer)
        foreach (['access_assignments', 'access_platform_assignments', 'access_role_proposals', 'access_state_entries'] as $table) {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table), $table);
        }
    }

    public function test_manifest_mit_betriebsrolle_ist_gueltig_und_ohne_kontrolle_bei_der_vergabe(): void
    {
        $manifest = Manifest::definition();
        $this->assertSame([], AccessManifest::problems($manifest));
        $this->assertSame([Manifest::OPERATOR_ABILITY], Manifest::ROLES[Manifest::PLATFORM_OPERATOR_ROLE]);
        // Rechte 13 und 14 bleiben system und stehen in keiner Modulrolle (R8)
        foreach (Manifest::ROLES as $role => $abilities) {
            $this->assertNotContains('settings.update', $abilities, $role);
            $this->assertNotContains('system.manage', $abilities, $role);
        }
        // Auflage 13: keine Modulrolle verbindet die Vergabe mit einem Kontrollrecht (Leserecht auf das Protokoll)
        foreach (Manifest::ROLES as $role => $abilities) {
            $categories = array_map(fn (string $a): string => (string) $manifest['abilities'][$a]['category'], $abilities);
            $this->assertFalse(in_array('users.manage', $abilities, true) && in_array('governance', $categories, true), $role);
            $this->assertNotContains('governance', $categories, $role);
            $this->assertSame([], array_intersect(PlatformAudit::RIGHTS, $abilities), $role);
        }
    }

    public function test_uebernahme_schlaegt_nie_eine_rolle_mit_leserecht_vor_und_nennt_nur_anzahlen(): void
    {
        $admin = $this->admin();
        $this->einschalten();
        // Auflage 13: Ziele der Übernahme sind nie die Protokoll-Rolle des Core und nie eine Rolle mit Kontrollrecht
        $manifest = Manifest::definition();
        foreach (PreviousRoles::map() as $previous => $target) {
            if (is_array($target)) {
                $this->assertNotSame(PlatformAudit::ROLE, $target['platform'], $previous);
                $this->assertNotSame(Manifest::PLATFORM_OPERATOR_ROLE, $target['platform'], $previous);
                foreach (Manifest::ROLES[$target['platform']] as $ability) {
                    $this->assertNotSame('governance', $manifest['abilities'][$ability]['category'], $previous);
                }
            } else {
                $this->assertSame(Manifest::ORGANIZATION_FUNCTION_ROLE, $target, $previous);
            }
        }

        // Auflage 15: Probe und Lauf nennen nur Anzahlen, keine Konten; Einträge mit System als Akteur
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => self::AUFTRAG, '--kuerzel' => 'mk1', '--probe' => true]));
        $probe = Artisan::output();
        $this->assertSame(0, DB::table('access_role_proposals')->count());
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => self::AUFTRAG, '--kuerzel' => 'mk1']));
        $run = Artisan::output();
        foreach ([$probe, $run] as $output) {
            $this->assertStringNotContainsString((string) $admin->id, $output);
            $this->assertStringNotContainsString('@', $output);
        }
        $this->assertSame(3, DB::table('access_role_proposals')->where('subject', $admin->id)->count());   // U2
        foreach ($this->securityEvents('access.proposal.created') as $event) {
            $this->assertSame('system', $event->actor_type);
        }
    }

    public function test_ohne_zuweisung_keine_rechte_ausser_den_grundrechten(): void
    {
        // S4, Auflage 69: die alten Rollen geben eingeschaltet nichts mehr frei, die Grundrechte bleiben
        $admin = $this->admin();
        $this->einschalten();
        $admin = $admin->fresh() ?? $admin;
        $this->actingAs($admin);
        $this->frischBestaetigt();
        $this->assertSame([], array_values(array_diff($admin->permissions(), Permission::BASIC)));
        $this->assertContains('propose', $admin->permissions());
        foreach (Permission::privilegedArea() as $permission) {
            $this->assertFalse(Gate::forUser($admin)->allows($permission), $permission);
        }
        $this->assertTrue(Gate::forUser($admin)->allows('propose'));
    }

    public function test_anzeige_nennt_die_wirksame_rolle_statt_der_bisherigen(): void
    {
        $this->travelTo('2026-12-23 12:00:00');
        // #838: «Developer» heisst nach dem Umschalten nur noch, was der Core zuweist
        $person = $this->userWithRoles([Role::DEVELOPER, Role::USER], 'betrieb1@plattform.example');
        $this->einschalten();
        $person = $person->fresh() ?? $person;
        $this->assertSame('Benutzer', RoleDisplay::highest($person));
        $this->assertSame([], RoleDisplay::effective($person));

        PlatformAssignments::installOperator((string) $person->id, self::AUFTRAG);
        $now = CarbonImmutable::now('UTC');
        DB::table('access_platform_assignments')->insert(['id' => (string) Str::uuid7(), 'actor' => 'person', 'subject' => (string) $person->id,
            'role' => 'user_manager', 'valid_from' => $now->format('Y-m-d H:i:s'), 'valid_until' => '2027-07-31 22:00:00', 'state' => 'active', 'tier' => 'standard',
            'requested_by_id' => 'konto-a', 'decided_by_id' => 'konto-b', 'decided_at' => $now->format('Y-m-d H:i:s'), 'reviewed_at' => $now->format('Y-m-d H:i:s'),
            'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame('Betrieb', RoleDisplay::highest($person));
        $roles = RoleDisplay::effective($person);
        $this->assertSame(['Betrieb', 'Benutzerverwaltung'], array_column($roles, 'name'));
        $this->assertSame([false, false], array_column($roles, 'ident'));
        $this->assertSame('2027-07-31', $roles[1]['bis']);   // endet am 1.8. um Mitternacht in Zürich: letzter Tag 31.7.

        $this->actingAs($person->fresh() ?? $person);
        $this->frischBestaetigt();
        // Entwicklermodus (#901): die Betriebsrolle allein genügt nicht
        $this->get('/admin/benutzer')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.rolle', 'Betrieb')->where('entwicklermodus', false)->where('rechte_core', ['pfad' => '/rechte/plattform', 'ident' => false]));
    }

    /** #804: Knöpfe und Felder einer Seite schreiben nichts ins Sicherheitsprotokoll, die Aktion schon */
    public function test_anzeige_ohne_eintrag_aktion_mit_eintrag(): void
    {
        $person = $this->userWithRoles([Role::USER], 'moderation@plattform.example');
        $this->einschalten();
        $this->zuweisen($person, 'moderator');
        $person = $person->fresh() ?? $person;
        $this->actingAs($person);
        $this->frischBestaetigt();

        $before = DB::table('security_events')->count();
        $this->assertTrue(CoreAccess::shows('moderate'));
        $this->assertFalse(CoreAccess::shows('edit-official'));
        $this->assertFalse(CoreAccess::shows('settings'));
        $this->assertFalse(CoreAccess::shows('unbekannt'));
        $this->assertTrue(CoreAccess::shows('propose'));
        $this->assertSame($before, DB::table('security_events')->count());

        // die Seite selbst: nur ihr Schutz (`edit-terms`) steht im Protokoll, nicht das Feld «offiziellErlaubt»
        $this->get('/admin/begriffe')->assertOk()->assertInertia(fn (Assert $p) => $p->where('offiziellErlaubt', false));
        $this->assertSame([], array_values(array_filter(DB::table('security_events')->where('id', '>', 0)->pluck('details')->all(),
            fn (mixed $d): bool => str_contains((string) $d, 'terms.update_official'))));

        $this->assertFalse(Gate::allows('edit-official'));
        $this->assertGreaterThan($before, DB::table('security_events')->count());
    }

    /** #804: Ohne angemeldete Person, ohne zweiten Faktor oder mit gesperrtem Konto zeigt die Seite nichts */
    public function test_anzeige_ohne_person_oder_zweiten_faktor_nichts(): void
    {
        $this->assertFalse(CoreAccess::shows('edit-terms'));
        $person = $this->userWithRoles([Role::USER], 'moderation@plattform.example', twoFactor: false);
        $this->einschalten();
        $this->zuweisen($person, 'moderator');
        $this->actingAs($person->fresh() ?? $person);
        $this->assertFalse(CoreAccess::shows('edit-terms'));
        $person->forceFill(['status' => 'blocked'])->save();
        $this->actingAs($person->fresh() ?? $person);
        $this->assertFalse(CoreAccess::shows('propose'));
    }

    /** #766: Personen in Protokollen nur mit eigener Rolle, auch für den Plattformbetrieb */
    public function test_personen_in_protokollen_nur_mit_eigener_rolle(): void
    {
        $this->assertSame(['logs.read_persons', 'mail_recipients.read'], Manifest::ROLES['log_reader']);
        DB::table('mail_log')->insert(['created_at' => now(), 'kind' => 'TestMail', 'recipient' => 'l***@schule.example', 'status' => 'sent', 'mailer' => 'smtp']);
        $person = $this->userWithRoles([Role::DEVELOPER, Role::USER], 'betrieb@plattform.example');
        $this->einschalten();
        PlatformAssignments::installOperator((string) $person->id, self::AUFTRAG);
        $this->actingAs($person->fresh() ?? $person);
        Settings::set($person, ['organizations.refound_days' => 30]);
        $this->frischBestaetigt();

        $page = $this->get('/admin/system')->assertOk()->assertInertia(fn (Assert $p) => $p->where('mails.versendet.0.art', 'Testmail')->missing('mails.versendet.0.an'));
        $this->assertStringNotContainsString('l***@schule.example', (string) $page->getContent());
        $this->get('/admin/einstellungen')->assertOk()->assertInertia(fn (Assert $p) => $p->where('protokoll.0.von', null));

        $this->zuweisen($person, 'log_reader');
        $this->actingAs($person->fresh() ?? $person);
        $this->frischBestaetigt();
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('mails.versendet.0.an', 'l***@schule.example'));
        $this->get('/admin/einstellungen')->assertInertia(fn (Assert $p) => $p->where('protokoll.0.von', $person->name));
    }

    /** #766: Die Rolle allein öffnet die Administration nicht */
    public function test_personen_in_protokollen_allein_oeffnet_nichts(): void
    {
        $person = $this->userWithRoles([Role::USER], 'lesen@plattform.example');
        $this->einschalten();
        $this->zuweisen($person, 'log_reader');
        $person = $person->fresh() ?? $person;
        $this->assertSame(['logs.read_persons'], $this->privileged($person->permissions()));
        $this->assertFalse($person->mayAdministrate());
        $this->actingAs($person);
        $this->frischBestaetigt();
        $this->get('/admin/system')->assertForbidden();
        $this->get('/admin/einstellungen')->assertForbidden();
    }

    /** #901: eigene Modulrolle ohne Betriebsrolle, die nur den Entwicklermodus freigibt */
    public function test_entwicklermodus_nur_mit_der_eigenen_rolle(): void
    {
        $manifest = Manifest::definition();
        $this->assertSame(['developer'], array_keys(array_filter(Manifest::ROLES, fn (array $a): bool => in_array('system.develop', $a, true))));
        $this->assertSame(['system.develop'], Manifest::ROLES['developer']);
        $this->assertSame(['read', 'technical'], [$manifest['abilities']['system.develop']['scope_action'], $manifest['abilities']['system.develop']['category']]);

        // das bisherige «Developer» gibt eingeschaltet nichts frei
        $person = $this->userWithRoles([Role::DEVELOPER, Role::USER], 'entwicklung@plattform.example');
        $this->einschalten();
        $this->assertFalse(DeveloperMode::allowed($person->fresh()));

        $now = CarbonImmutable::now('UTC');
        $assignment = ['id' => (string) Str::uuid7(), 'actor' => 'person', 'subject' => (string) $person->id,
            'role' => 'developer', 'valid_from' => $now->format('Y-m-d H:i:s'), 'valid_until' => $now->addMonths(3)->format('Y-m-d H:i:s'), 'state' => 'active', 'tier' => 'standard',
            'requested_by_id' => 'konto-a', 'decided_by_id' => 'konto-b', 'decided_at' => $now->format('Y-m-d H:i:s'), 'reviewed_at' => $now->format('Y-m-d H:i:s'),
            'created_at' => $now, 'updated_at' => $now];
        DB::table('access_platform_assignments')->insert($assignment);
        $person = $person->fresh() ?? $person;
        $this->assertSame(['system.develop'], $this->privileged($person->permissions()));
        $this->assertFalse($person->isDeveloper());   // keine Betriebsrolle
        $this->assertTrue($person->needsTwoFactor());

        // ohne frische Bestätigung, da der Modus keine Daten zeigt (Auflage 237); die Administration bleibt zu
        $this->actingAs($person);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('auth.rolle', 'Entwicklung')->where('entwicklermodus', true));
        $this->frischBestaetigt();
        $this->get('/admin')->assertForbidden();

        // die Benutzerverwaltung verwaltet das Konto auch ohne dieses Recht
        $manager = $this->userWithRoles([Role::USER], 'verwaltung@plattform.example');
        DB::table('access_platform_assignments')->insert([...$assignment, 'id' => (string) Str::uuid7(), 'subject' => (string) $manager->id, 'role' => 'user_manager']);
        $this->assertTrue(AccountManager::mayManage($manager->fresh() ?? $manager, $person));

        $this->app->detectEnvironment(fn (): string => 'production');
        config(['glossary.sync_role' => 'instance']);
        $this->assertFalse(DeveloperMode::allowed($person));
    }

    public function test_nach_uebernahme_und_bestaetigung_dieselben_rechte_wie_vorher(): void
    {
        // U5, S10: vor der Übernahme die Rechte nach den Rollen des Glossary festhalten
        $admin = $this->admin();
        $moderator = $this->userWithRoles([Role::MODERATOR], 'moderation@schule.example');
        $orgAdmin = $this->userWithRoles([Role::USER, Role::ORG_ADMIN], 'leitung@schule.example');
        $organization = Organization::query()->create(['name' => 'Schule Muster', 'created_by_id' => $orgAdmin->id]);
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $orgAdmin->id, 'role' => 'admin', 'status' => 'active']);
        $before = [];
        foreach ([$admin, $moderator, $orgAdmin] as $user) {
            $before[$user->id] = $this->privileged($user->permissions());
        }

        $this->einschalten();
        $betrieb1 = $this->userWithRoles([Role::USER], 'betrieb1@plattform.example');
        $betrieb2 = $this->userWithRoles([Role::USER], 'betrieb2@plattform.example');
        PlatformAssignments::installOperator((string) $betrieb1->id, self::AUFTRAG);
        PlatformAssignments::installOperator((string) $betrieb2->id, self::AUFTRAG);
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => self::AUFTRAG, '--kuerzel' => 'mk1']));

        // Plattform: Vorschlag bestätigen (Antrag mit Ende, Auflage 14), zweite Person des Betriebs bestätigt (E41)
        $until = CarbonImmutable::now('UTC')->addMonths(6);
        foreach (DB::table('access_role_proposals')->whereNull('organization_id')->where('state', 'open')->pluck('id') as $id) {
            $assignment = RoleProposals::confirmPlatform((string) $id, (string) $betrieb1->id, $until, true);
            PlatformAssignments::approve($assignment, (string) $betrieb2->id, true);
        }
        // Organisation: Ergebnis der Bestätigung wie der erste Organisations-Admin (wirksame Zuweisung `org_admin`)
        $this->assertSame(1, DB::table('access_role_proposals')->where('organization_id', $organization->id)->count());
        Assignments::installFirstAdmin((string) $organization->id, (string) $orgAdmin->id, self::AUFTRAG);

        foreach ([$admin, $moderator, $orgAdmin] as $user) {
            $user = $user->fresh() ?? $user;
            $after = $this->privileged($user->permissions());
            $this->assertEqualsCanonicalizing($before[$user->id], $after, (string) $user->email);
        }

        // ausgeübt wird ein Recht nur mit frischer Bestätigung des zweiten Faktors (Auflage 74)
        $admin = $admin->fresh() ?? $admin;
        $this->actingAs($admin);
        $this->assertFalse(Gate::forUser($admin)->allows('publish'));
        $this->frischBestaetigt();
        $this->assertTrue(Gate::forUser($admin)->allows('publish'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($admin)->allows('settings'));   // Rechte 13 und 14 nur mit der Betriebsrolle

        // Organisation: nur über die aktive Mitgliedschaft (Auflage 74)
        $orgAdmin = $orgAdmin->fresh() ?? $orgAdmin;
        $this->actingAs($orgAdmin);
        $this->frischBestaetigt();
        $this->assertTrue(Gate::forUser($orgAdmin)->allows('service-tokens'));
        OrganizationMember::query()->where('user_id', $orgAdmin->id)->update(['status' => 'blocked']);
        $this->assertFalse(Gate::forUser($orgAdmin->fresh() ?? $orgAdmin)->allows('service-tokens'));
    }

    public function test_rollenseite_nur_anzeige(): void
    {
        // S5: Rechte ausser den Grundrechten werden nicht mehr über die Rollen des Glossary vergeben
        $admin = $this->admin();
        $ziel = $this->userWithRoles([Role::USER], 'ziel@schule.example');
        $this->einschalten();
        $manager = app(RoleManager::class);
        try {
            $manager->assign($admin, $ziel, Role::byKey(Role::MODERATOR));
            $this->fail('Vergabe über die Rollen des Glossary hätte abgewiesen werden müssen.');
        } catch (AccessDenied $e) {
            $this->assertSame(RoleManager::CORE_MANAGED, $e->getMessage());
        }
        $this->assertNotContains(Role::MODERATOR, $ziel->fresh()?->roleKeys() ?? []);
        // die Rolle für neue Konten (nur Grundrechte) bleibt möglich
        $neu = User::query()->create(['name' => 'Neu Konto', 'email' => 'neu@schule.example', 'password' => 'ein-langes-Test-Passwort-1']);
        $manager->assignDefault($neu, 'Registrierung');
        $this->assertContains(Role::USER, $neu->fresh()?->roleKeys() ?? []);
    }

    public function test_seiten_rechte_nur_mit_zweitem_faktor_und_eigener_organisation(): void
    {
        // Auflage 73: Middleware der Seiten «Rechte» und Kontext nur der eigenen, aktiven Organisation
        $this->einschalten();
        $middleware = (array) config('eduksx.access_admin.middleware');
        foreach (['auth', RequireTwoFactor::class, EnsureRecentTwoFactor::class, RequireAssignmentExpiry::class] as $required) {
            $this->assertContains($required, $middleware);
        }
        $this->assertTrue(config('eduksx.access_admin.enabled'));
        $this->assertSame(CoreAccess::ADMIN_PATH, config('eduksx.access_admin.path'));

        $leitung = $this->userWithRoles([Role::USER], 'leitung@schule-a.example');
        $fremd = $this->userWithRoles([Role::USER], 'leitung@schule-b.example');
        $ohne = $this->userWithRoles([Role::USER], 'ohne@schule.example');
        $a = Organization::query()->create(['name' => 'Schule A', 'created_by_id' => $leitung->id]);
        $b = Organization::query()->create(['name' => 'Schule B', 'created_by_id' => $fremd->id]);
        OrganizationMember::query()->create(['organization_id' => $a->id, 'user_id' => $leitung->id, 'role' => 'admin', 'status' => 'active']);
        OrganizationMember::query()->create(['organization_id' => $b->id, 'user_id' => $fremd->id, 'role' => 'admin', 'status' => 'active']);

        $this->assertSame(strtolower((string) $a->id), AccessAdmin::context($this->anfrage($leitung))['organization'] ?? null);
        $this->assertSame(strtolower((string) $b->id), AccessAdmin::context($this->anfrage($fremd))['organization'] ?? null);
        $this->assertNull(AccessAdmin::context($this->anfrage($ohne)));   // ohne aktive Organisation keine Organisationsrechte
    }

    public function test_bestaetigung_in_der_organisation_nur_mit_ablaufdatum(): void
    {
        // Auflage 72: Bestätigen eines Vorschlags bzw. Anlegen einer Zuweisung ohne Ablaufdatum wird abgewiesen
        Route::post('/test-rechte/vorschlaege/{id}/{step}', fn () => 'weiter')->middleware(['web', RequireAssignmentExpiry::class])->name('eduksx.access.proposal.decide');
        Route::post('/test-rechte/zuweisungen', fn () => 'weiter')->middleware(['web', RequireAssignmentExpiry::class])->name('eduksx.access.assignments.store');
        $id = (string) Str::uuid();

        $this->post("/test-rechte/vorschlaege/{$id}/bestaetigen", ['bereich_typ' => 'organization'])->assertSessionHasErrors('gueltig_bis');
        $this->post("/test-rechte/vorschlaege/{$id}/bestaetigen", ['bereich_typ' => 'organization', 'gueltig_bis' => '2027-06-30'])->assertOk();
        $this->post("/test-rechte/vorschlaege/{$id}/ablehnen")->assertOk();   // Ablehnen braucht kein Datum
        $this->post('/test-rechte/zuweisungen', ['gueltig_ab' => '2026-12-19'])->assertSessionHasErrors('gueltig_bis');
        $this->post('/test-rechte/zuweisungen', ['gueltig_ab' => '2026-12-19', 'gueltig_bis' => '2027-06-30'])->assertOk();
        // Auflage 82: nicht in der Vergangenheit, höchstens 24 Monate voraus
        $past = CarbonImmutable::now('UTC')->subDay()->format('Y-m-d');
        $this->post('/test-rechte/zuweisungen', ['gueltig_bis' => $past])->assertSessionHasErrors('gueltig_bis');
        $this->post('/test-rechte/zuweisungen', ['gueltig_bis' => '9999-12-31'])->assertSessionHasErrors('gueltig_bis');
    }

    public function test_einbahn_und_protokoll_beim_umschalten(): void
    {
        // Auflagen 69 und 70: erstes Einschalten vermerkt und protokolliert, Ausschalten ändert das Modell nicht
        $admin = $this->admin();
        $this->einschalten();
        $this->assertNotNull(DB::table('settings')->where('key', CoreAccess::SINCE)->value('value'));
        $enabled = $this->securityEvents('access.core_enabled');
        $this->assertCount(1, $enabled);
        $this->assertSame('system', $enabled[0]->actor_type);

        config(['glossary.access_core' => false]);
        CoreAccess::refresh();
        $this->assertTrue(CoreAccess::active());   // Einbahn: der Vermerk gilt
        CoreAccess::remember();
        CoreAccess::remember();   // nur einmal je Wechsel
        $changed = $this->securityEvents('access.core_switch_changed');
        $this->assertCount(1, $changed);
        $this->assertFalse($changed[0]->details['an'] ?? null);
        $this->assertSame('warnung', collect(CoreAccess::checks())->firstWhere('pruefung', 'Rollenmodell')['status'] ?? null);

        // «aus nach ein»: entzogene Rechte kommen nicht über die alten Rollen zurück
        $admin = $admin->fresh() ?? $admin;
        $this->actingAs($admin);
        $this->frischBestaetigt();
        $this->assertNotContains('publish', $admin->permissions());
        $this->assertFalse(Gate::forUser($admin)->allows('publish'));
    }

    public function test_rueckweg_nur_per_befehl_mit_vorschau(): void
    {
        // Auflage 69, Kachel 19.12.2026: Rückweg setzt die bisherigen Rollen aus den wirksamen Zuweisungen des Core
        $admin = $this->admin();
        $moderator = $this->userWithRoles([Role::MODERATOR], 'moderation@schule.example');
        $gesperrt = $this->userWithRoles([Role::USER, Role::MODERATOR], 'gesperrt@schule.example');
        $this->einschalten();
        $betrieb1 = $this->userWithRoles([Role::USER], 'betrieb1@plattform.example');
        $betrieb2 = $this->userWithRoles([Role::USER], 'betrieb2@plattform.example');
        PlatformAssignments::installOperator((string) $betrieb1->id, self::AUFTRAG);
        PlatformAssignments::installOperator((string) $betrieb2->id, self::AUFTRAG);
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => self::AUFTRAG, '--kuerzel' => 'mk1']));
        // nur die Vorschläge des Admins bestätigen; die Moderation bleibt ohne Zuweisung (wie ein Entzug in Core)
        $until = CarbonImmutable::now('UTC')->addMonths(6);
        foreach (DB::table('access_role_proposals')->whereNull('organization_id')->where('state', 'open')->where('subject', (string) $admin->id)->pluck('id') as $id) {
            $assignment = RoleProposals::confirmPlatform((string) $id, (string) $betrieb1->id, $until, true);
            PlatformAssignments::approve($assignment, (string) $betrieb2->id, true);
        }

        $gesperrt->forceFill(['status' => 'blocked'])->save();

        // solange der Schalter an ist, verweigert der Befehl
        $this->assertSame(1, Artisan::call('glossary:rechte-zurueck'));

        config(['glossary.access_core' => false]);
        CoreAccess::refresh();
        $this->assertSame(0, Artisan::call('glossary:rechte-zurueck'));   // Vorschau ändert nichts
        $this->assertStringContainsString('moderator', Artisan::output());
        $this->assertTrue(CoreAccess::active());
        $this->assertTrue($moderator->fresh()?->roles()->where('key', Role::MODERATOR)->exists());

        $this->assertSame(1, Artisan::call('glossary:rechte-zurueck', ['--ausfuehren' => true]));   // ohne Grund nicht
        $this->assertSame(0, Artisan::call('glossary:rechte-zurueck', ['--ausfuehren' => true, '--grund' => self::AUFTRAG]));
        $this->assertFalse(CoreAccess::active());
        $this->assertTrue($admin->fresh()?->roles()->where('key', Role::ADMIN)->exists());
        $this->assertFalse($moderator->fresh()?->roles()->where('key', Role::MODERATOR)->exists());
        // Auflage 78: gesperrte Konten behalten höchstens die Grundrolle
        $this->assertFalse($gesperrt->fresh()?->roles()->where('key', Role::MODERATOR)->exists());
        // Auflage 80: Daten des Rollenmodells entfallen
        $this->assertSame(0, DB::table('access_role_proposals')->count());
        $this->assertSame(0, DB::table('access_platform_assignments')->count());
        $this->assertNotEmpty($this->securityEvents('access.roles_restored'));
        $this->assertCount(1, $this->securityEvents('access.core_disabled'));
    }

    public function test_mail_an_den_plattformbetrieb_beim_umschalten(): void
    {
        // Auflage 70: Mail ohne Namen an die feste Adresse des Betriebs und an Konten mit Betriebsrolle
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch', 'glossary.operations_email' => 'betrieb@plattform.example']);
        $this->einschalten();
        Mail::assertQueued(AccessSwitchNotice::class, 1);
        Mail::assertQueued(AccessSwitchNotice::class, fn (AccessSwitchNotice $m): bool => $m->kind === AccessSwitchNotice::ENABLED && $m->hasTo('betrieb@plattform.example'));

        $betrieb = $this->userWithRoles([Role::USER], 'betrieb1@plattform.example');
        PlatformAssignments::installOperator((string) $betrieb->id, self::AUFTRAG);
        config(['glossary.access_core' => false]);
        CoreAccess::refresh();
        CoreAccess::remember();
        Mail::assertQueued(AccessSwitchNotice::class, fn (AccessSwitchNotice $m): bool => $m->kind === AccessSwitchNotice::SWITCHED_OFF && $m->hasTo('betrieb@plattform.example'));
        Mail::assertQueued(AccessSwitchNotice::class, fn (AccessSwitchNotice $m): bool => $m->kind === AccessSwitchNotice::SWITCHED_OFF && $m->hasTo('betrieb1@plattform.example'));

        // ohne Namen, ohne Konten, ohne Grund
        $html = (new AccessSwitchNotice(AccessSwitchNotice::SWITCHED_OFF, '19.12.2026 10:00'))->render();
        $this->assertStringContainsString('Schalter ausgeschaltet', $html);
        $this->assertStringNotContainsString('betrieb1', $html);
        $this->assertStringNotContainsString(self::AUFTRAG, $html);

        // Rückweg: Empfänger vor dem Löschen der Betriebsrolle bestimmt
        $this->assertSame(0, Artisan::call('glossary:rechte-zurueck', ['--ausfuehren' => true, '--grund' => self::AUFTRAG]));
        Mail::assertQueued(AccessSwitchNotice::class, fn (AccessSwitchNotice $m): bool => $m->kind === AccessSwitchNotice::RESTORED && $m->hasTo('betrieb1@plattform.example'));
    }

    public function test_ohne_adresse_und_ohne_betriebsrolle_keine_mail_aber_hinweis(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch', 'glossary.operations_email' => '']);
        $this->einschalten();
        Mail::assertNothingQueued();
        $this->assertSame('warnung', collect(CoreAccess::checks())->firstWhere('pruefung', 'Meldung an den Plattformbetrieb')['status'] ?? null);

        // ungültige Adresse: nicht verwendet, Warnung (P16 Auflage 85)
        config(['glossary.operations_email' => 'kein-postfach']);
        $this->assertSame([], AccessSwitchMail::recipients());
        $this->assertStringContainsString('keine gültige Adresse', collect(CoreAccess::checks())->firstWhere('pruefung', 'Meldung an den Plattformbetrieb')['hinweis'] ?? '');
    }

    public function test_kontoloeschung_entfernt_zuweisungen_und_vorschlaege_auch_ausgeschaltet(): void
    {
        // Auflage 71: Löschkette unabhängig vom Schalter
        $user = $this->userWithRoles([Role::USER], 'weg@schule.example');
        $now = CarbonImmutable::now('UTC');
        DB::table('access_platform_assignments')->insert(['id' => (string) Str::uuid(), 'actor' => 'person', 'subject' => (string) $user->id,
            'role' => 'editor', 'valid_from' => $now, 'valid_until' => $now->addMonths(6), 'state' => 'requested',
            'requested_by_id' => 'system', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('access_role_proposals')->insert(['id' => (string) Str::uuid(), 'organization_id' => null, 'subject' => (string) $user->id,
            'previous_role' => 'admin:editor', 'role' => 'editor', 'state' => 'open', 'reference' => self::AUFTRAG,
            'expires_at' => $now->addDays(30), 'created_at' => $now, 'updated_at' => $now]);

        $user->delete();

        // ganze Tabellen: Der Core ersetzt die Kennung beim Vergessen, eine Suche danach fände stehen gebliebene Zeilen nicht
        foreach (['access_assignments', 'access_platform_assignments', 'access_role_proposals', 'access_emergency_grants'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertContains('access_platform_assignments.subject', config('eduksx.erasure.targets.account'));
        $this->assertContains('access_role_proposals.subject', config('eduksx.erasure.targets.account'));
    }

    public function test_taeglicher_lauf_laesst_vorschlaege_verfallen(): void
    {
        // Auflage 76: der tägliche Befehl des Core (Zeitplan bei eingeschaltetem Modell) lässt Vorschläge verfallen
        $admin = $this->admin();
        $this->einschalten();
        $this->assertTrue(config('eduksx.access_state.enabled'));
        $this->assertTrue(config('eduksx.access_state.local'));
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => self::AUFTRAG, '--kuerzel' => 'mk1']));
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(RoleProposals::validDays() + 1));
        try {
            $this->assertSame(0, Artisan::call('eduksx:zuweisungen-pruefen'));
        } finally {
            CarbonImmutable::setTestNow();
        }
        $this->assertSame(0, DB::table('access_role_proposals')->where('subject', $admin->id)->where('state', 'open')->count());
    }

    /** Mit dem Rollenmodell des Core und ohne EduKSX-Ident lässt sich unter «Rechte» eine Rolle zuweisen: Sie bleibt ohne Wirkung (P48 Auflage 264). */
    public function test_notfallkonto_bleibt_ohne_rechte(): void
    {
        config(['eduksx.federation.emergency_contacts' => 'betrieb@eduksx.example, leitung@eduksx.example', 'mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        EmergencyAccountSetup::store(1, EmergencyAccountSetup::credentials(1), 0, 'DS-2026-001');
        $user = User::query()->where('emergency_number', 1)->firstOrFail();
        $admin = $this->userWithRoles([Role::USER], 'verwaltung@eduksx.example');
        $organization = Organization::query()->create(['name' => 'Schule Beispiel', 'created_by_id' => $admin->id]);
        $organization->members()->create(['user_id' => $user->id, 'role' => 'admin', 'status' => 'active']);
        $this->einschalten();
        foreach ([$user, $admin] as $account) {
            foreach (['user_manager', 'operator'] as $role) {
                $this->zuweisen($account, $role);
            }
        }
        $admin = $admin->fresh();
        $this->assertContains('manage-users', $admin->permissions());   // Gegenprobe: Die Zuweisung wirkt sonst
        $user = $user->fresh();
        $this->assertSame([], $user->permissions());
        $this->assertSame([], CoreAccess::localPermissionsOf($user));
        $this->assertFalse(CoreAccess::isOperator($user));
        $this->assertFalse(CoreAccess::isLocalOperator($user));
        $this->assertTrue(app(AccountManager::class)->isLastAdministrator($admin));   // das Notfallkonto ist kein Ersatz für das letzte echte
        $this->assertFalse($user->mayAdministrate());
        $this->actingAs($user)->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $this->assertNull(CoreAccess::platformClaimOf($user));
        $this->assertNull(CoreAccess::claimOf($user));
        $this->assertFalse(app(OrganizationService::class)->mayManage($user, $organization));
        $this->get('/admin/benutzer')->assertForbidden();
        foreach (['/rechte', '/rechte/plattform'] as $path) {
            $this->assertContains($this->get($path)->status(), [302, 403, 404], $path);
        }
    }

    /** Sperren und Zurücksetzen nach den Regeln des Core (#894) mit der Rolle «Konten» statt der bisherigen Rolle. */
    public function test_benutzerverwaltung_mit_rolle_aus_dem_core(): void
    {
        config(['eduksx.account_management.contact' => 'konten@eduksx.example', 'mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        $admin = $this->userWithRoles([Role::ADMIN], 'verwaltung@eduksx.example');   // bisherige Rolle ohne Zuweisung: keine Rechte mehr
        $manager = $this->userWithRoles([Role::USER], 'konten@eduksx.example');
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->einschalten();
        $this->zuweisen($manager, 'user_manager');

        $this->actingAs($admin->fresh())->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left'])->assertForbidden();

        $this->flushSession();
        $this->actingAs($manager->fresh())->withSession([StepUp::SESSION => now()->getTimestamp()]);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor")->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->maySignIn());
    }

    /** Wie beim Start mit GLOSSARY_ACCESS_CORE=true (register und boot des AppServiceProvider). */
    private function einschalten(): void
    {
        config(['glossary.access_core' => true]);
        CoreAccess::refresh();
        CoreAccess::apply();
        CoreAccess::boot();
        $this->assertTrue(CoreAccess::active());
    }

    /** Wirksame Plattformrolle für drei Monate, vergeben von zwei anderen Konten. */
    private function zuweisen(User $person, string $role): void
    {
        $now = CarbonImmutable::now('UTC');
        DB::table('access_platform_assignments')->insert(['id' => (string) Str::uuid7(), 'actor' => 'person', 'subject' => (string) $person->id,
            'role' => $role, 'valid_from' => $now->format('Y-m-d H:i:s'), 'valid_until' => $now->addMonths(3)->format('Y-m-d H:i:s'), 'state' => 'active', 'tier' => 'standard',
            'requested_by_id' => 'konto-a', 'decided_by_id' => 'konto-b', 'decided_at' => $now->format('Y-m-d H:i:s'), 'reviewed_at' => $now->format('Y-m-d H:i:s'),
            'created_at' => $now, 'updated_at' => $now]);
    }

    /** Bestätigung mit dem zweiten Faktor in der Sitzung des angemeldeten Kontos (Step-up). */
    private function frischBestaetigt(): void
    {
        app('session')->put(StepUp::SESSION, CarbonImmutable::now()->getTimestamp());
    }

    private function anfrage(User $user): Request
    {
        $request = Request::create('/'.CoreAccess::ADMIN_PATH);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function privileged(array $permissions): array
    {
        return array_values(array_diff($permissions, Permission::BASIC));
    }
}
