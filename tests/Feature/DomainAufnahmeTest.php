<?php

namespace Tests\Feature;

use App\Mail\JoinRequested;
use App\Models\Organization;
use App\Models\OrganizationJoinRequest;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Organizations\OrganizationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Domain der Organisation (#462). Seit RO14 SG5 (Entscheid 18.12.2026) keine automatische Aufnahme mehr. Seit der
 * Datenschutzprüfung P9 (Auflage 43) erscheint der Vorschlag nur, wenn die Organisations-Admins ihn einschalten; die
 * Person fragt an, ein Organisations-Admin bestätigt (weitere Fälle in SelbstgruendungTest). Domains nach Auflage 54
 * nur unter `.example` (öffentliche Anbieter wie gmail.com ausgenommen).
 */
final class DomainAufnahmeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Mail::fake();
    }

    /** @return array{0: Organization, 1: User} */
    private function organisation(string $email = 'admin@schule-muster.example'): array
    {
        $admin = $this->userWithRoles([Role::USER], $email, true);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $organization = app(OrganizationService::class)->create($admin, 'Schule Muster');

        return [$organization, $admin->fresh() ?? $admin];
    }

    private function konto(string $email, bool $bestaetigt = true): User
    {
        $u = $this->userWithRoles([Role::USER], $email);
        $u->forceFill(['email_verified_at' => $bestaetigt ? now() : null])->save();

        return $u;
    }

    public function test_domain_vorschlag_nur_nach_opt_in_und_beitritt_mit_bestaetigung(): void
    {
        [$organization, $admin] = $this->organisation();
        $lea = $this->konto('lea@schule-muster.example');
        $unbestaetigt = $this->konto('ben@schule-muster.example', false);
        $fremd = $this->konto('eva@andere.example');
        $service = app(OrganizationService::class);

        $this->actingAs($admin)->put('/organisation/domain', ['setzen' => true])->assertSessionHasNoErrors();
        $this->assertSame('schule-muster.example', $organization->fresh()->email_domain);
        // ohne Opt-in kein Vorschlag (P9 Auflage 43)
        $this->assertFalse($organization->fresh()->is_domain_suggestion);
        $this->assertNull($service->domainSuggestion($lea));

        $this->put('/organisation/domain/vorschlag', ['an' => true])->assertSessionHasNoErrors();
        $this->assertTrue($organization->fresh()->is_domain_suggestion);
        $this->assertNull(OrganizationMember::query()->where('user_id', $lea->id)->first());

        // Vorschlag nur für bestätigte Adressen der Domain
        $this->assertSame($organization->id, $service->domainSuggestion($lea)?->id);
        $this->assertNull($service->domainSuggestion($unbestaetigt));
        $this->assertNull($service->domainSuggestion($fremd));

        // Anfrage statt Beitritt; die Admins erhalten eine Mail mit dem Namen
        $this->actingAs($lea)->post("/organisation/vorschlag/{$organization->id}")->assertSessionHasNoErrors();
        $this->assertNull(OrganizationMember::query()->where('user_id', $lea->id)->first());
        $request = OrganizationJoinRequest::query()->where('user_id', $lea->id)->firstOrFail();
        Mail::assertQueued(JoinRequested::class, fn (JoinRequested $m): bool => $m->hasTo('admin@schule-muster.example') && $m->name === $lea->name);

        // Admin bestätigt: erst jetzt Mitglied, Hinweis bei der nächsten Anmeldung
        $this->actingAs($admin)->post("/organisation/anfragen/{$request->id}/bestaetigen")->assertSessionHasNoErrors();
        $this->assertSame('domain', OrganizationMember::query()->where('user_id', $lea->id)->value('joined_via'));
        $this->assertSame(0, OrganizationJoinRequest::query()->count());
        $this->assertSame('Schule Muster', $service->pendingDomainNotice($lea));
    }

    public function test_schalter_nur_fuer_organisations_admins_und_mit_domain(): void
    {
        [$organization, $admin] = $this->organisation();
        // ohne Domain abgewiesen
        $this->actingAs($admin)->put('/organisation/domain/vorschlag', ['an' => true])->assertSessionHasErrors('domain');
        $this->assertFalse($organization->fresh()->is_domain_suggestion);

        // einfaches Mitglied darf nicht schalten
        $organization->forceFill(['email_domain' => 'schule-muster.example'])->save();
        $mitglied = $this->konto('lea@andere.example');
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $mitglied->id, 'role' => 'member', 'status' => 'active']);
        $this->actingAs($mitglied)->put('/organisation/domain/vorschlag', ['an' => true])->assertSessionHasErrors('domain');
        $this->assertFalse($organization->fresh()->is_domain_suggestion);

        $this->actingAs($admin)->put('/organisation/domain/vorschlag', ['an' => true])->assertSessionHasNoErrors();
        $audit = DB::table('security_events')->where('action', 'organization.domain_suggestion')->where('result', 'ok')->first();
        $this->assertSame($organization->id, $audit->organization_id);
        $this->assertSame(['an' => true], json_decode((string) $audit->details, true));
    }

    public function test_neues_konto_nach_bestaetigung_nicht_aufgenommen(): void
    {
        [$organization] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_auto_join' => true, 'is_domain_suggestion' => true])->save();
        $neu = $this->konto('neu@schule-muster.example');

        // auch mit (altem) Schalter: kein Beitritt ohne Zutun, nur Vorschlag
        $this->actingAs($neu)->get('/organisation')->assertOk();
        $this->assertNull(OrganizationMember::query()->where('user_id', $neu->id)->first());
        $this->assertSame($organization->id, app(OrganizationService::class)->domainSuggestion($neu)?->id);
        Mail::assertNotQueued(JoinRequested::class);
    }

    public function test_oeffentliche_anbieter_und_doppelte_domain_abgewiesen(): void
    {
        [, $admin] = $this->organisation('lehrerin@gmail.com');
        $this->actingAs($admin)->put('/organisation/domain', ['setzen' => true])->assertSessionHasErrors('domain');

        [$erste] = $this->organisation2('chef@schule-x.example', 'Erste');
        $erste->forceFill(['email_domain' => 'schule-x.example'])->save();
        [, $zweiter] = $this->organisation2('andere@schule-x.example', 'Zweite');
        $this->actingAs($zweiter)->put('/organisation/domain', ['setzen' => true])->assertSessionHasErrors('domain');
    }

    public function test_ohne_bestaetigte_adresse_keine_domain(): void
    {
        [, $admin] = $this->organisation();
        $admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin)->put('/organisation/domain', ['setzen' => true])->assertSessionHasErrors('domain');
    }

    public function test_admin_kann_domain_loesen(): void
    {
        [$organization] = $this->organisation();
        $organization->forceFill(['email_domain' => 'schule-muster.example', 'is_domain_auto_join' => true, 'is_domain_suggestion' => true])->save();
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'chef@plattform.example', true));
        $this->delete("/admin/organisationen/{$organization->id}/domain")->assertRedirect();
        $this->assertNull($organization->fresh()->email_domain);
        $this->assertFalse($organization->fresh()->is_domain_auto_join);
        $this->assertFalse($organization->fresh()->is_domain_suggestion);
    }

    /** @return array{0: Organization, 1: User} */
    private function organisation2(string $email, string $name): array
    {
        $admin = $this->userWithRoles([Role::USER], $email, true);
        $admin->forceFill(['email_verified_at' => now()])->save();

        return [app(OrganizationService::class)->create($admin, $name), $admin->fresh() ?? $admin];
    }
}
