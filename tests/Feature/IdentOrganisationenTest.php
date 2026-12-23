<?php

namespace Tests\Feature;

use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentOrganizations;
use App\Glossary\GlossaryService;
use App\Glossary\PublicGlossary;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationTermOverride;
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

    /** Welche Organisation gilt in dieser Sitzung? Und: Im Bestand steht nichts davon (GR6). */
    private function assertSession(?string $name, int $stored = 0): void
    {
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('identOrganisation', $name)
            ->where('organisation', fn (mixed $o): bool => ($o['name'] ?? null) === $name));
        $this->assertSame($stored, OrganizationMember::query()->count());
    }

    public function test_zugehoerigkeit_folgt_dem_token(): void
    {
        $school = $this->school($this->ident->organization);
        $glossary = app(GlossaryService::class);
        $term = $glossary->publish($glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung', 'short_description' => 'Leitet die Schule'], null, true), null);
        OrganizationTermOverride::query()->forceCreate(['organization_id' => $school->id, 'term_id' => $term->id, 'name_override' => 'Name der Schule']);
        $user = $this->linked();
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSession('Schule Beispiel');
        $this->assertSame('Name der Schule', app(PublicGlossary::class)->find($term->slug, $user)['bezeichnung'] ?? null);
        $this->post('/organisation/austreten')->assertSessionHasErrors('organisation');
        $this->post('/organisation', ['name' => 'Eigene Gruppe'])->assertSessionHasErrors('name');
        $this->put('/begriffe/'.$term->slug.'/meine-darstellung', ['name' => 'X'])->assertSessionHasErrors('organisation');

        // Wechsel nur über eine neue Anmeldung (OA6)
        $this->post('/abmelden');
        $this->school(self::OTHER, 'Schule Zwei');
        $this->synced(self::OTHER);
        $this->ident->organization = self::OTHER;
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSession('Schule Zwei');

        $this->post('/abmelden');
        $this->ident->roles = null;
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('identOrganisation', null)->where('organisation', null));
    }

    /** OA6: Nennt das erneuerte Token eine andere Organisation, endet die Sitzung. */
    public function test_andere_organisation_beim_erneuern_beendet_die_sitzung(): void
    {
        $this->school($this->ident->organization);
        $this->school(self::OTHER, 'Schule Zwei');
        $this->linked();
        $this->platformRoles();
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident');
        $this->ident->organization = self::OTHER;
        $this->roles();
        $this->travel(6)->minutes();
        $this->synced(self::OTHER);
        $this->synced('00000000-0000-4000-8000-000000000001');
        $this->freshRequest();
        $this->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    /** Eine eigene Mitgliedschaft bleibt, wie sie ist; in der Sitzung gilt die Schule. Eine Sperre in derselben Organisation wirkt. */
    public function test_eigene_mitgliedschaft_bleibt(): void
    {
        $school = $this->school($this->ident->organization);
        $own = $this->school(null, 'Eigene Gruppe');
        $user = $this->linked();
        $member = $own->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSession('Schule Beispiel', 1);
        $this->assertSame([$own->id, 'invitation'], [$member->fresh()->organization_id, $member->fresh()->joined_via]);

        $member->forceFill(['organization_id' => $school->id, 'status' => 'blocked'])->save();
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.gesperrt', true));
        $this->assertNull(app(OrganizationService::class)->activeOrganizationOf($user));
    }

    /** Auflage 123: beim Verknüpfen abgewiesen, die Sitzung bleibt lokal; das Abmelden beendet auch die bei Ident. */
    public function test_abgewiesenes_verknuepfen(): void
    {
        $user = $this->person();
        $this->roles();
        $this->actingAs($user);
        $start = $this->post('/konto/anmeldedienste/ident', ['password' => 'ein-langes-Test-Passwort-1']);
        $this->get($this->ident->authorize((string) $start->headers->get('Location')))->assertRedirect('/konto')->assertSessionHasErrors(['ident' => IdentOrganizations::refused()]);
        $this->assertSame(0, DB::table('identity_links')->count());
        $this->assertFalse(IdentLogin::session(request()));
        $this->assertTrue(IdentLogin::signsOut(request()));
    }

    /** OA5, OA8: nicht zugeordnet oder gesperrt, mit und ohne Konto: dieselbe Antwort, nichts entsteht, keine Organisation im Protokoll. */
    public function test_fremde_oder_gesperrte_organisation_wird_abgewiesen(): void
    {
        $this->linked();
        $this->roles();
        $this->ident->extraClaims = ['email' => 'neu@schule.example', 'email_verified' => true, 'given_name' => 'Mia', 'family_name' => 'Muster'];
        $refused = function (): void {
            $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden')->assertSessionHasErrors(['email' => IdentOrganizations::refused()]);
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
        $member = $school->members()->create(['user_id' => $colleague->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $user = $this->linked();
        ManifestReleases::baseline($this->ident->organization, 'GS-2026-1');

        // Lehrperson: sieht niemanden; Vorschläge gehen direkt in die Moderation und nennen die Schule nicht
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', false)->has('mitglieder', 0));
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user->fresh());
        $this->assertSame(['submitted', null], [$proposal->status, $proposal->organization_id]);
        $this->delete('/organisation/mitglieder/'.$member->id)->assertSessionHasErrors('organisation');
        $this->post('/abmelden');

        // nur Servicekonten: verwaltet die Organisation nicht
        $this->roles('org_service_manager', 'org_admin');
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', false));
        $this->post('/abmelden');

        // Organisations-Admin mit dem zweiten Faktor von Ident, ohne eigenen im Glossary
        $this->roles('org_manager', 'org_admin');
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', true)->where('organisation.zwei_faktor', true)->has('mitglieder', 1));
        $this->put('/organisation/mitglieder/'.$member->id.'/rolle', ['admin' => true])->assertSessionHasErrors(['organisation' => 'Diese Organisation führt EduKSX-Ident. Organisations-Admins ernennt die Schule dort.']);
        $this->assertSame('member', $member->fresh()->role);   // MX9
        $this->post('/organisation/loeschen')->assertSessionHasErrors('organisation');
        $this->assertNotNull(Organization::query()->find($school->id));
        $this->post('/organisation/mitglieder/'.$member->id.'/sperren')->assertSessionHasNoErrors();
        $this->assertSame('blocked', $member->fresh()->status);

        // Bestätigung bei Ident zu alt: zuerst dorthin, nichts ändert sich
        $this->ident->authTime = time() - 7200;
        $this->travel(2)->hours();
        $this->freshRequest();
        $this->delete('/organisation/mitglieder/'.$member->id);
        $this->assertNotNull($member->fresh());
        $this->travelBack();
        $this->ident->authTime = null;
        $this->post('/abmelden');

        // ohne belegten zweiten Faktor keine Verwaltung
        $this->ident->mfa = false;
        $this->viaIdent('/anmelden/extern/ident');
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('organisation.admin', false));
    }

    public function test_organisation_in_ident_geloescht(): void
    {
        $school = $this->school($this->ident->organization);
        $mixed = $this->school(self::OTHER, 'Schule Zwei');
        $own = $this->person('noe@schule.example');
        $member = $mixed->members()->create(['user_id' => $own->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $this->linked();
        $this->roles();
        $this->viaIdent('/anmelden/extern/ident');

        foreach ([$this->ident->organization, self::OTHER] as $id) {
            $this->postPlatformEvent('ident.organization.deleted', ['organization_id' => $id])->assertNoContent();
        }
        $this->assertNull(Organization::query()->find($school->id));
        $this->assertNotNull(Organization::withTrashed()->find($school->id));
        $this->assertNull($mixed->fresh()->platform_id);
        $this->assertNotNull($member->fresh());
        // der Core verwirft das Token: keine Rollen und keine Schule mehr
        $this->freshRequest();
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('identOrganisation', null)->where('organisation', null));
    }

    /** MX9, MX19: Zuerst nennt der Befehl die Konten ohne Weg über Ident, dann verlangt er deren Anzahl. */
    public function test_zuordnung_mit_bestaetigung(): void
    {
        $admin = $this->person('ina@schule.example', true);
        $organization = $this->organization($admin);
        $arguments = ['art' => 'organisation', 'glossary_id' => $organization->id, 'platform_id' => $this->ident->organization];
        $member = $this->person('noe@schule.example');
        $organization->members()->create(['user_id' => $member->id, 'role' => 'member', 'status' => 'active', 'joined_via' => 'invitation']);
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $member);
        $this->assertSame(Proposal::ORG_REVIEW, $proposal->status);
        $this->artisan('glossary:plattform-id', $arguments)->expectsOutputToContain('--bestaetigt=1')->assertFailed();
        $this->artisan('glossary:plattform-id', $arguments + ['--bestaetigt' => '2'])->assertFailed();
        $this->assertNull($organization->fresh()->platform_id);

        $this->artisan('glossary:plattform-id', $arguments + ['--bestaetigt' => '1'])->assertSuccessful();
        $this->assertSame($this->ident->organization, $organization->fresh()->platform_id);
        $this->assertTrue($organization->members()->where('role', 'admin')->firstOrFail()->isDormantAdmin());
        $this->assertSame('submitted', $proposal->fresh()->status);   // hier bestätigt ihn niemand mehr
        $this->artisan('glossary:plattform-id', ['platform_id' => self::OTHER] + $arguments)->assertFailed();   // zuerst aufheben
        $event = $this->securityEvents('organization.ident_assigned')[0];
        $this->assertSame(1, $event->details['count']);
        $this->assertStringNotContainsString('schule.example', (string) json_encode($event));

        $this->artisan('glossary:plattform-id', ['art' => 'organisation', 'glossary_id' => $organization->id, '--entfernen' => true])->assertSuccessful();
        $this->assertNull($organization->fresh()->platform_id);
        $this->assertTrue($organization->members()->where('role', 'admin')->firstOrFail()->isDormantAdmin());   // Ruhendes ruht weiter (MX6)
    }
}
