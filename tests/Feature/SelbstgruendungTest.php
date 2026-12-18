<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Mail\DomainMembersJoined;
use App\Mail\OrganizationInvitationMail;
use App\Mail\OrganizationReported;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAudit;
use App\Organizations\OrganizationService;
use App\Support\Settings;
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
        $this->assertSame(1, UserAudit::query()->where('action', 'organization.created')->where('result', 'denied')->count());
        $this->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('gruenden_gesperrt', 'Ein Konto gründet höchstens eine Organisation.'));
    }

    public function test_sg2_sperrfrist_nach_dem_loeschen(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin);
        $this->organizations->delete($admin, $organization);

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
        // Gründung und erste Zuweisung im Protokoll
        $this->assertTrue(UserAudit::query()->where('action', 'organization.created')->where('result', 'ok')->exists());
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

    public function test_sg5_keine_automatische_aufnahme_nur_vorschlag(): void
    {
        [$organization, $admin] = $this->organisation();
        $this->actingAs($admin)->put('/organisation/domain', ['setzen' => true])->assertSessionHasNoErrors();
        $lea = $this->konto('lea@schule-muster.example');

        // Einschalten abgewiesen und protokolliert, Abschalten erlaubt
        $this->expectDenied(fn () => $this->organizations->setDomainAutoJoin($admin, $organization, true), 'gibt es nicht mehr');
        $this->assertTrue(UserAudit::query()->where('action', 'organization.domain_auto_join')->where('result', 'denied')->exists());
        $this->organizations->setDomainAutoJoin($admin, $organization, false);
        $this->assertNull($this->organizations->membershipOf($lea));

        // Vorschlag auf der Seite, mit Kennzeichen
        $this->actingAs($lea)->get('/organisation')->assertInertia(fn (Assert $p) => $p
            ->where('vorschlag.id', $organization->id)
            ->where('vorschlag.name', 'Schule Muster')
            ->where('vorschlag.verifiziert', false));

        // selbst beitreten
        $this->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasNoErrors();
        $member = OrganizationMember::query()->where('user_id', $lea->id)->firstOrFail();
        $this->assertSame([$organization->id, 'domain', 'member'], [$member->organization_id, $member->joined_via, $member->role]);
        $audit = UserAudit::query()->where('action', 'organization.joined')->where('actor_id', $lea->id)->firstOrFail();
        $this->assertSame(['organization_id' => $organization->id, 'via' => 'Vorschlag'], $audit->new_values);
        Mail::assertQueued(DomainMembersJoined::class, fn (DomainMembersJoined $m): bool => $m->hasTo('admin@schule-muster.example'));

        // danach kein Vorschlag mehr
        $this->assertNull($this->organizations->domainSuggestion($lea->fresh() ?? $lea));
    }

    public function test_sg5_vorschlag_nur_fuer_passende_bestaetigte_konten(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example'])->save();
        $unbestaetigt = $this->konto('ben@schule-muster.example', false);
        $fremd = $this->konto('eva@andere.example');

        $this->actingAs($unbestaetigt)->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasErrors('organisation');
        $this->actingAs($fremd)->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasErrors('organisation');
        $this->assertSame(1, OrganizationMember::query()->count());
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
        $organization->forceFill(['email_domain' => 'schule-muster.example'])->save();
        $plattform = $this->plattform();
        $lea = $this->konto('lea@schule-muster.example');
        $fremd = $this->konto('eva@andere.example');

        $this->actingAs($lea)->post("/organisation/{$organization->id}/melden", ['grund' => 'taeuschung'])->assertSessionHasNoErrors();
        $audit = UserAudit::query()->where('action', 'organization.reported')->where('result', 'ok')->firstOrFail();
        $this->assertSame(['organization_id' => $organization->id, 'grund' => 'taeuschung'], $audit->new_values);
        Mail::assertQueued(OrganizationReported::class, fn (OrganizationReported $m): bool => $m->hasTo($plattform->email)
            && $m->reason === 'täuscht eine Schule oder Behörde vor' && ! str_contains(serialize($m), $lea->name));

        // ungültiger Grund und nicht sichtbare Organisation abgewiesen
        $this->post("/organisation/{$organization->id}/melden", ['grund' => 'frei'])->assertSessionHasErrors('grund');
        $this->actingAs($fremd)->post("/organisation/{$organization->id}/melden", ['grund' => 'name'])->assertSessionHasErrors('organisation');
    }

    public function test_sg6_melden_begrenzt(): void
    {
        [$organization] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example'])->save();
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
            $audit = UserAudit::query()->where('action', $action)->where('result', 'ok')->firstOrFail();
            $this->assertSame(['organization_id' => $organization->id], $audit->new_values, $action);
        }

        // gesperrt: keine Einladungen, keine Verwaltung, kein Beitritt
        $locked = $organization->fresh() ?? $organization;
        $this->expectDenied(fn () => $this->organizations->invite($admin, $locked, 'x@andere.example'), 'gesperrt');
        $this->expectDenied(fn () => $this->organizations->rename($admin, $locked, 'Neu'), 'gesperrt');

        $this->post("/admin/organisationen/{$organization->id}/entsperren")->assertSessionHasNoErrors();
        $this->assertNull($organization->fresh()?->locked_at);
        $this->assertTrue(UserAudit::query()->where('action', 'organization.unlocked')->exists());
    }

    public function test_sg6_gesperrt_kein_beitritt(): void
    {
        [$organization, $admin] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example'])->save();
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
        $this->assertTrue(UserAudit::query()->where('action', 'organization.locked')->where('result', 'denied')->exists());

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
