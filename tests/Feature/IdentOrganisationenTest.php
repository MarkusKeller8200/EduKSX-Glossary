<?php

namespace Tests\Feature;

use App\Access\Sso\IdentOrganizations;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Proposal;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Proposals\ProposalService;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Organisationen und Mitgliedschaften aus EduKSX-Ident (#186; Plan Etappe 2 R4 und R5, OA3 bis OA9, Auflage 133). */
final class IdentOrganisationenTest extends TestCase
{
    use SendsPlatformEvents, WithIdentRoles;

    private const OTHER = '0193a1b2-0000-7000-8000-00000000b002';

    /** Rolle der Schule im Token. */
    private function roles(string $role = 'member', string $source = 'pedagogy.teacher', ?string $organization = null): void
    {
        $organization ??= $this->ident->organization;
        $this->ident->roles['glossary'] = [['role' => $role, 'scopes' => ['organization' => $organization], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => $source, 'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d\TH:i:s\Z')]];
    }

    private function school(?string $platformId, string $name = 'Schule Beispiel'): Organization
    {
        $organization = Organization::query()->create(['name' => $name]);
        $organization->forceFill(['platform_id' => $platformId])->save();

        return $organization;
    }

    private function linked(string $email = 'lea@schule.example'): User
    {
        $user = $this->person($email);
        $this->linkIdent($user);

        return $user;
    }

    /** @return array{string, string}|null Organisation und Herkunft */
    private function membership(User $user): ?array
    {
        $member = OrganizationMember::query()->where('user_id', $user->id)->first();

        return $member === null ? null : [$member->organization_id, (string) $member->joined_via];
    }

    public function test_mitgliedschaft_folgt_dem_token(): void
    {
        $school = $this->school($this->ident->organization);
        $user = $this->linked();
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSame([$school->id, 'ident'], $this->membership($user));
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('identOrganisation', 'Schule Beispiel'));   // OA9

        // Wechsel nur über eine neue Anmeldung (OA6); die frühere Mitgliedschaft aus Ident wird abgelöst
        $this->post('/abmelden');
        $other = $this->school(self::OTHER, 'Schule Zwei');
        $this->synced(self::OTHER);
        $this->ident->organization = self::OTHER;
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSame([$other->id, 'ident'], $this->membership($user));

        // ein Token ohne Organisation entfernt nichts
        $this->post('/abmelden');
        $this->ident->roles = null;
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSame([$other->id, 'ident'], $this->membership($user));
        $this->freshRequest();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('identOrganisation', null));
    }

    public function test_eigene_mitgliedschaft_wird_nie_still_ersetzt(): void
    {
        $school = $this->school($this->ident->organization);
        $own = $this->school(null, 'Eigene Gruppe');
        $user = $this->linked();
        $own->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/')->assertSessionHas('status');
        $this->assertSame([$own->id, 'invitation'], $this->membership($user));

        app(OrganizationService::class)->leave($user);
        $this->post('/abmelden');
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertSame([$school->id, 'ident'], $this->membership($user));
    }

    /** OA5, OA8: nicht zugeordnet oder gesperrt, mit und ohne Konto: dieselbe Antwort, nichts entsteht, keine Organisation im Protokoll. */
    public function test_fremde_oder_gesperrte_organisation_wird_abgewiesen(): void
    {
        $user = $this->linked();
        $this->roles();
        $this->ident->extraClaims = ['email' => 'neu@schule.example', 'email_verified' => true, 'given_name' => 'Mia', 'family_name' => 'Muster'];
        $refused = function (): void {
            $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden')->assertSessionHasErrors(['email' => IdentOrganizations::REFUSED]);
            $this->assertGuest();
        };
        $refused();
        $school = $this->school($this->ident->organization);
        $school->forceFill(['locked_at' => now()])->save();
        $this->flushSession();
        $refused();
        DB::table('identity_links')->delete();
        $this->flushSession();
        $refused();
        $this->assertSame(1, User::query()->count());
        $this->assertNull($this->membership($user));

        $events = $this->securityEvents('login.failed');
        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $this->assertNull($event->organization_id);
            $this->assertStringNotContainsString($this->ident->organization, (string) json_encode($event));
        }
    }

    public function test_sperre_der_organisation_beendet_die_sitzung(): void
    {
        $school = $this->school($this->ident->organization);
        $this->linked();
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/konto')->assertOk();
        $school->forceFill(['locked_at' => now()])->save();
        $this->freshRequest();
        $this->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_organisations_admin_aus_ident(): void
    {
        $school = $this->school($this->ident->organization);
        $colleague = $this->person('noe@schule.example');
        $school->members()->create(['user_id' => $colleague->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'ident']);
        $user = $this->linked();
        ManifestReleases::baseline($this->ident->organization, 'GS-2026-1');

        // Lehrperson: sieht in der Schule nur sich selbst, Vorschläge gehen direkt in die Moderation
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', false)->has('mitglieder', 1)->where('mitglieder.0.ich', true));
        $this->assertSame('submitted', app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user->fresh())->status);
        $this->assertSame(0, Proposal::query()->where('status', Proposal::ORG_REVIEW)->count());
        $this->post('/abmelden');

        $this->roles('org_service_manager', 'org_admin');
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', true)->has('mitglieder', 2));
        $member = $school->members()->where('user_id', $colleague->id)->firstOrFail();
        $this->post('/organisation/mitglieder/'.$member->id.'/admin', ['admin' => true]);
        $this->assertSame('member', $member->fresh()->role);   // MX9: Aufgaben vergibt dort nur Ident
        $this->delete('/organisation');
        $this->assertNotNull(Organization::query()->find($school->id));
    }

    public function test_entzug_in_ident(): void
    {
        config(['session.driver' => 'database']);
        $school = $this->school($this->ident->organization);
        $user = $this->linked();
        $member = $school->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'ident']);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $data = ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001', 'role' => 'member', 'organization_id' => $this->ident->organization];

        $this->postPlatformEvent('ident.membership.removed', ['organization_id' => self::OTHER] + $data)->assertNoContent();
        $this->assertNotNull($member->fresh());
        $this->postPlatformEvent('ident.membership.removed', $data)->assertNoContent();
        $this->postPlatformEvent('ident.membership.removed', $data)->assertNoContent();
        $this->assertNull($member->fresh());
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame('active', $user->fresh()->status);

        // eine eigene Mitgliedschaft rührt die Meldung nicht an
        $own = $school->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $this->postPlatformEvent('ident.membership.removed', $data)->assertNoContent();
        $this->assertNotNull($own->fresh());
    }

    public function test_organisation_in_ident_geloescht(): void
    {
        $school = $this->school($this->ident->organization);
        $mixed = $this->school(self::OTHER, 'Schule Zwei');
        $user = $this->person();
        $own = $this->person('noe@schule.example');
        $school->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'ident']);
        $mixed->members()->create(['user_id' => $own->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);

        foreach ([$this->ident->organization, self::OTHER] as $id) {
            $this->postPlatformEvent('ident.organization.deleted', ['organization_id' => $id])->assertNoContent();
        }
        $this->assertNull(Organization::query()->find($school->id));
        $this->assertNotNull(Organization::withTrashed()->find($school->id));
        $this->assertNull($mixed->fresh()->platform_id);
        $this->assertSame([$mixed->id, 'invitation'], $this->membership($own));
        $this->assertNotNull($user->fresh());
    }

    /** MX9, MX19: Zuerst nennt der Befehl die Konten ohne Weg über Ident, dann verlangt er deren Anzahl. */
    public function test_zuordnung_mit_bestaetigung(): void
    {
        $admin = $this->person('ina@schule.example', true);
        $organization = $this->organization($admin);
        $arguments = ['art' => 'organisation', 'glossary_id' => $organization->id, 'platform_id' => $this->ident->organization];
        $this->artisan('glossary:plattform-id', $arguments)->expectsOutputToContain('--bestaetigt=1')->assertFailed();
        $this->artisan('glossary:plattform-id', $arguments + ['--bestaetigt' => '2'])->assertFailed();
        $this->assertNull($organization->fresh()->platform_id);

        $this->artisan('glossary:plattform-id', $arguments + ['--bestaetigt' => '1'])->assertSuccessful();
        $this->assertSame($this->ident->organization, $organization->fresh()->platform_id);
        $this->assertTrue($organization->members()->firstOrFail()->isDormantAdmin());
        $event = $this->securityEvents('organization.ident_assigned')[0];
        $this->assertSame(1, $event->details['count']);
        $this->assertStringNotContainsString('schule.example', (string) json_encode($event));

        $this->artisan('glossary:plattform-id', ['art' => 'organisation', 'glossary_id' => $organization->id, '--entfernen' => true])->assertSuccessful();
        $this->assertNull($organization->fresh()->platform_id);
        $this->assertTrue($organization->members()->firstOrFail()->isDormantAdmin());   // Ruhendes ruht weiter (MX6)
    }
}
