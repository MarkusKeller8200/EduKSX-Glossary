<?php

namespace Tests\Feature;

use App\Access\Permission;
use App\Access\Schema2\Manifest;
use App\Access\Schema2\PlatformGrantNotice;
use App\Access\Schema2\PreviousRoles;
use App\Mail\PlatformRoleGrantedNotice;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\PlatformRoleGranted;
use EduKSX\Core\Access\RoleTakeoverSource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Vorbau der Umstellung auf das Rollenmodell nach Schema 2 (#682, Plan 6.2 und 6.3): Manifest gültig, Zerlegung der
 * bisherigen Rollen ohne Ausweitung (U5), Quelle der Übernahme. Ausgeschaltet: Das bisherige Modell gilt weiter (E32).
 */
class RollenmodellVorbauTest extends TestCase
{
    public function test_manifest_ist_gueltig_und_nicht_aktiv(): void
    {
        $this->assertSame([], AccessManifest::problems(Manifest::definition()));
        // ausgeschaltet: kein Schema unter eduksx.access, keine Quelle im Container
        $this->assertNull(config('eduksx.access.schema'));
        $this->assertFalse(app()->bound(RoleTakeoverSource::class));
    }

    public function test_jedes_recht_ausser_den_grundrechten_ist_zugeordnet(): void
    {
        $abilities = array_keys(Manifest::definition()['abilities']);
        foreach (Permission::keys() as $permission) {
            if (Permission::isBasic($permission)) {
                $this->assertArrayNotHasKey($permission, Manifest::PERMISSIONS, 'Grundrechte bleiben ausserhalb (RO12)');

                continue;
            }
            $this->assertArrayHasKey($permission, Manifest::PERMISSIONS, $permission);
            foreach (Manifest::PERMISSIONS[$permission] as $ability) {
                $this->assertContains($ability, $abilities, $permission);
            }
        }
    }

    public function test_grundrechte_abschliessend_ausgewiesen(): void
    {
        // GK7: abschliessende Liste; «Organisation gründen» ist Selbstgründung nach RO14, kein Grundrecht
        $this->assertSame(['propose', 'export', 'personal-display'], array_keys(Manifest::BASIC_RIGHTS));
        $this->assertEqualsCanonicalizing(Permission::BASIC, [...array_keys(Manifest::BASIC_RIGHTS), Manifest::SELF_FOUNDING]);
        foreach (array_keys(Manifest::BASIC_RIGHTS) as $permission) {
            $this->assertSame(Permission::NORMAL, Permission::classOf($permission), $permission);   // GK4
        }
        // GK5: Servicekonten reichen Vorschläge nur über ein Recht im Manifest ein, nie über das Grundrecht
        $ability = Manifest::definition()['abilities'][Manifest::SERVICE_PERMISSIONS['propose']];
        $this->assertSame(['service'], $ability['actors']);
        $this->assertContains('proposal_service', array_keys(Manifest::ROLES));
        // RO13: nur die Moderation ist fachliche Plattformrolle; ihre Rechte sind fachlich und ohne Aussenwirkung
        $this->assertSame(['moderator'], Manifest::PROFESSIONAL_PLATFORM_ROLES);
        foreach (Manifest::ROLES['moderator'] as $right) {
            $this->assertSame('functional', Manifest::definition()['abilities'][$right]['category']);
        }
        $this->assertNotContains('terms.publish', Manifest::ROLES['moderator']);
        $this->assertNotContains('terms.update_official', Manifest::ROLES['moderator']);
        $this->assertNotContains('terms.import', Manifest::ROLES['moderator']);
    }

    public function test_zerlegung_der_standardrollen(): void
    {
        $this->assertSame(['editor', 'user_manager', 'service_manager'], $this->split(Role::ADMIN)['platform']);   // U2
        $orgAdmin = $this->split(Role::ORG_ADMIN);   // U3
        $this->assertSame([], $orgAdmin['platform']);
        $this->assertSame(['org_service_manager'], $orgAdmin['organization']);
        $this->assertSame(['moderator'], $this->split(Role::MODERATOR)['platform']);
        foreach ([Role::USER, Role::GUEST] as $key) {
            $this->assertSame(['platform' => [], 'organization' => [], 'unmapped' => []], $this->split($key));
        }
    }

    public function test_niemand_erhaelt_mehr_rechte_als_vorher(): void
    {
        foreach (Role::query()->where('key', '!=', Role::DEVELOPER)->get() as $role) {
            $before = $role->permissionKeys();
            $split = Manifest::split($role->key, $before);
            $after = [];
            foreach ([...$split['platform'], ...$split['organization']] as $new) {
                array_push($after, ...Manifest::previousRightsOf($new));
            }
            $this->assertSame([], array_values(array_diff($after, $before)), "Rolle «{$role->key}»");
        }
    }

    public function test_angepasste_rolle_ohne_passende_modulrolle_wird_nicht_ausgeweitet(): void
    {
        // nur «Vorschläge prüfen»: Moderation hätte zusätzlich «Begriffe bearbeiten» → nicht übernommen (U4, U5)
        $split = Manifest::split('eigene', ['propose', 'moderate', 'settings']);
        $this->assertSame([], $split['platform']);
        $this->assertEqualsCanonicalizing(['moderate', 'settings'], $split['unmapped']);
    }

    public function test_quelle_liefert_referenzen_und_zuordnung(): void
    {
        $admin = $this->userWithRoles([Role::ADMIN], 'a@schule.example');
        $orgAdmin = $this->userWithRoles([Role::USER, Role::ORG_ADMIN], 'o@schule.example');
        $ohneOrg = $this->userWithRoles([Role::ORG_ADMIN], 'x@schule.example');
        $mitglied = $this->userWithRoles([Role::ORG_ADMIN], 'm@schule.example');
        $gesperrt = $this->userWithRoles([Role::ADMIN], 's@schule.example');
        $gesperrt->forceFill(['status' => 'blocked'])->save();
        $organization = Organization::query()->create(['name' => 'Schule Muster', 'created_by_id' => $orgAdmin->id]);
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $orgAdmin->id, 'role' => 'admin', 'status' => 'active']);
        // einfaches Mitglied mit der Rolle von Hand: keine Servicekonten der Organisation (Auflage 35)
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $mitglied->id, 'role' => 'member', 'status' => 'active']);

        $entries = iterator_to_array((new PreviousRoles)->accounts(), false);
        $this->assertEqualsCanonicalizing([
            ['organization_id' => null, 'subject' => $admin->id, 'role' => 'admin:editor'],
            ['organization_id' => null, 'subject' => $admin->id, 'role' => 'admin:user_manager'],
            ['organization_id' => null, 'subject' => $admin->id, 'role' => 'admin:service_manager'],
            ['organization_id' => $organization->id, 'subject' => $orgAdmin->id, 'role' => 'org-admin:org_service_manager'],
        ], $entries);
        foreach ($entries as $entry) {
            $this->assertStringNotContainsString('@', json_encode($entry, JSON_THROW_ON_ERROR));
        }
        $this->assertNotContains($ohneOrg->id, array_column($entries, 'subject'));
        $this->assertNotContains($mitglied->id, array_column($entries, 'subject'));

        $map = PreviousRoles::map();
        $this->assertSame(['platform' => 'editor'], $map['admin:editor']);
        $this->assertSame(Manifest::ORGANIZATION_FUNCTION_ROLE, $map['org-admin:org_service_manager']);
        $this->assertArrayNotHasKey('developer:editor', $map);

        $preview = collect(PreviousRoles::preview());
        $this->assertSame(1, $preview->firstWhere('role', Role::ADMIN)['skipped_inactive'] ?? null);
        $this->assertSame(2, $preview->firstWhere('role', Role::ORG_ADMIN)['skipped_no_organization'] ?? null);
        $developer = $preview->firstWhere('role', Role::DEVELOPER);
        $this->assertSame([], $developer['platform'] ?? null);
        $this->assertContains('system', $developer['unmapped'] ?? []);
    }

    /** @return array{platform: list<string>, organization: list<string>, unmapped: list<string>} */
    public function test_moderation_ist_fachliche_plattformrolle_mit_leichter_stufe(): void
    {
        $manifest = Manifest::definition();
        $this->assertSame(['moderator'], AccessManifest::functionalPlatformRoles($manifest));
        // Vergabe nur mit dem Recht der Rechteverwaltung, das selbst nicht in der leichten Stufe liegt (FP3)
        config(['eduksx.access' => $manifest, 'eduksx.access_platform.grant_ability' => Manifest::GRANT_ABILITY]);
        $this->assertSame('users.manage', PlatformAssignments::grantAbility());
        // Redaktion, Benutzerverwaltung und Servicekonten bleiben bei E41
        foreach (['editor', 'user_manager', 'service_manager', 'proposal_service'] as $role) {
            $this->assertNotContains($role, AccessManifest::functionalPlatformRoles($manifest));
        }
    }

    public function test_meldung_an_den_plattformbetrieb_ohne_namen(): void
    {
        Mail::fake();
        // ohne Betriebsrolle (Modell ausgeschaltet) geht keine Meldung
        (new PlatformGrantNotice)->handle(new PlatformRoleGranted('zuweisung-1'));
        Mail::assertNothingOutgoing();

        $html = (new PlatformRoleGrantedNotice)->render();
        $this->assertStringContainsString('/rechte/plattform', $html);
        $this->assertStringNotContainsString('zuweisung-1', $html);
    }

    public function test_meldung_ohne_empfaenger_oder_mailversand_warnt_im_log(): void
    {
        // P9 Auflage 52: Die Meldung geht nicht still verloren; die Warnung enthält keine Kennungen
        Mail::fake();
        Log::spy();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@plattform.example']);
        (new PlatformGrantNotice)->handle(new PlatformRoleGranted('zuweisung-1'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'keine Empfänger')
            && ! str_contains($message.json_encode($context), 'zuweisung-1'))->once();

        config(['mail.default' => 'log']);
        (new PlatformGrantNotice)->handle(new PlatformRoleGranted('zuweisung-2'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'kein Mailversand'))->once();
        Mail::assertNothingOutgoing();
    }

    /** @return array{platform: list<string>, organization: list<string>, unmapped: list<string>} */
    private function split(string $key): array
    {
        return Manifest::split($key, Role::byKey($key)->permissionKeys());
    }
}
