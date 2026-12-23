<?php

namespace Tests\Feature;

use App\Access\Service\ServiceAccessView;
use App\Access\Service\ServiceAccountManager;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceAccountAudit;
use App\Models\User;
use App\Organizations\OrganizationService;
use EduKSX\Core\Service\IdentServiceTokens;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Zugriffe von Diensten und Servicekonten einsehbar (#852, Auflage 213). Nur erfundene Daten. */
final class DienstZugriffeTest extends TestCase
{
    private const URL = '/admin/servicekonten/dienste';

    /** @return array{0: User, 1: Organization} */
    private function school(string $name, string $email, bool $mapped = true): array
    {
        $admin = $this->userWithRoles([Role::USER], $email);
        $organization = app(OrganizationService::class)->create($admin, $name);
        if ($mapped) {
            $organization->forceFill(['platform_id' => (string) Str::uuid7()])->save();
        }

        return [$admin->fresh() ?? $admin, $organization];
    }

    /** @param  array<string, mixed>  $details */
    private function entry(string $action, array $details, string $result = 'ok'): void
    {
        ServiceAccountAudit::query()->create(['actor_label' => IdentServiceTokens::LABEL, 'action' => $action, 'details' => $details, 'result' => $result]);
    }

    public function test_organisations_admin_sieht_nur_die_eigene_organisation(): void
    {
        [$admin, $own] = $this->school('Schule Beispiel', 'a@schule.example');
        [, $other] = $this->school('Schule Muster', 'b@schule.example');
        $this->entry('service.access', ['service' => 'fake-dienst-1', 'organization' => $own->platform_id, 'scopes' => ['glossary:terms.read']]);
        $this->entry('service.access', ['service' => 'fake-dienst-1', 'organization' => $own->platform_id, 'scopes' => ['glossary:terms.read']]);
        $this->entry('ident_token.used', ['service' => 'fake-dienst-1', 'organization' => $own->platform_id, 'scope' => 'glossary:terms.read', 'reason' => 'Scope fehlt'], 'denied');
        $this->entry('service.access', ['service' => 'fake-dienst-2', 'organization' => $other->platform_id, 'scopes' => ['glossary:terms.read']]);
        $this->entry('ident_token.rejected', ['service' => 'fake-dienst-3', 'organization' => 'fake-unbekannt', 'reason' => 'service_organization'], 'denied');
        $this->entry('ident_token.rejected', ['reason' => 'token_expired'], 'denied');

        $this->actingAs($admin)->get(self::URL)->assertOk()->assertDontSee('fake-dienst-2')->assertDontSee('Schule Muster')->assertInertia(fn (Assert $p) => $p
            ->component('admin/service-accesses')->where('alle', false)
            ->has('uebersicht', 1)->where('uebersicht.0.dienst', 'fake-dienst-1')->where('uebersicht.0.organisation', 'Schule Beispiel')
            ->where('uebersicht.0.zugriffe', 2)->where('uebersicht.0.abgewiesen', 1)
            ->has('eintraege', 3)->where('eintraege.0.grund', 'Scope fehlt')->where('eintraege.0.scopes', ['glossary:terms.read'])
            ->where('eintraege.2.ergebnis', 'ok')->where('eintraege.2.scopes', ['glossary:terms.read']));

        // der Betrieb sieht alle, auch Abweisungen ohne geprüftes Token
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@glossary.example'))->get(self::URL)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('alle', true)->has('uebersicht', 4)->has('eintraege', 6)->where('eintraege.1.organisation', 'nicht zugeordnet (fake-unbekannt)')->where('eintraege.0.dienst', null)->where('eintraege.0.grund', 'Token ungültig'));
        $this->get('/admin/servicekonten')->assertInertia(fn (Assert $p) => $p->where('dienste', true));
    }

    /** Ohne zugeordnete Organisation gibt es nichts zu sehen, nie die Einträge aller. */
    public function test_ohne_zuordnung_oder_recht_kein_zugang(): void
    {
        [$admin] = $this->school('Schule Beispiel', 'a@schule.example', mapped: false);
        $this->entry('service.access', ['service' => 'fake-dienst-1', 'organization' => null, 'scopes' => ['glossary:terms.read']]);
        $this->actingAs($admin)->get(self::URL)->assertNotFound();
        $this->get('/admin/servicekonten')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dienste', false));
        $this->assertSame([[], []], [app(ServiceAccessView::class)->summary($admin), app(ServiceAccessView::class)->latest($admin)]);
        $this->actingAs($this->userWithRoles([Role::USER], 'person@schule.example'))->get(self::URL)->assertForbidden();
    }

    public function test_ohne_schalter_und_eintraege_keine_seite(): void
    {
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@glossary.example'))->get(self::URL)->assertNotFound();
        config(['eduksx.service_accounts.ident.enabled' => true]);
        $this->get(self::URL)->assertOk()->assertInertia(fn (Assert $p) => $p->has('uebersicht', 0)->has('eintraege', 0));
    }

    /** Eigene Servicekonten: jeder Zugriff mit einem Fachrecht einzeln, getrennt von den Änderungen. */
    public function test_eigene_servicekonten_halten_zugriffe_einzeln_fest(): void
    {
        [$admin, $organization] = $this->school('Schule Beispiel', 'a@schule.example');
        $manager = app(ServiceAccountManager::class);
        $account = $manager->create($admin, 'Intranet', 'Begriffe', [ServiceAccountManager::ORG_SCOPE]);
        ['plain' => $plain, 'token' => $token] = $manager->createToken($admin, $account, 'Produktion', 30);
        $header = ['Authorization' => "Bearer {$plain}"];
        $this->getJson('/api/v1/org/terms', $header)->assertOk();
        $this->getJson('/api/v1/org/terms', $header)->assertOk();
        $this->getJson('/api/v1/service/whoami', $header)->assertOk();   // ohne Fachrecht, kein Eintrag

        $entries = ServiceAccountAudit::query()->where('action', 'service.access')->get();
        $this->assertCount(2, $entries);
        $this->assertEquals(['organization' => $organization->id, 'scopes' => [ServiceAccountManager::ORG_SCOPE]], $entries[0]->details);
        $this->assertSame($token->id, $entries[0]->token_id);
        $this->assertStringNotContainsString($plain, (string) json_encode($entries));

        $this->actingAs($admin)->get("/admin/servicekonten/{$account->id}")->assertInertia(fn (Assert $p) => $p
            ->has('zugriffe', 2)->where('zugriffe.0.aktion', 'Zugriff')
            ->where('protokoll', fn ($log): bool => collect($log)->pluck('aktion')->sort()->values()->all() === ['Servicekonto angelegt', 'Token erstellt']));
        // eigene Servicekonten erscheinen nicht bei den Diensten von EduKSX-Ident
        config(['eduksx.service_accounts.ident.enabled' => true]);
        $this->get(self::URL)->assertInertia(fn (Assert $p) => $p->has('eintraege', 0));
    }
}
