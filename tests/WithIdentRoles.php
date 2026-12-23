<?php

namespace Tests;

use App\Access\CoreAccess;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Rollen aus EduKSX-Ident eingeschaltet, wie auf einem Server über die Umgebung (#186). Nur erfundene Daten. */
trait WithIdentRoles
{
    use WithIdent {
        setUp as private setUpIdent;
        tearDown as private tearDownIdent;
    }

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return [...self::IDENT_ENVIRONMENT, 'GLOSSARY_IDENT_ROLLEN' => 'true', 'GLOSSARY_IDENT_ZUGANGSROLLE' => 'true', 'GLOSSARY_ACCESS_CORE' => 'true',
            'EDUKSX_IDENT_URL' => 'https://ident-api.example', 'EDUKSX_IDENT_TOKEN' => 'fake-token-0001'];
    }

    protected function setUp(): void
    {
        CoreAccess::refresh();
        $this->setUpIdent();
        if (DB::getDriverName() === 'pgsql') {
            // Beim Start vermerkt die Anwendung den eingeschalteten Schalter ausserhalb der Testtransaktion (CoreAccess::remember).
            // Unter SQLite gibt es dann noch keine Tabellen; hier wäre der Vermerk für alle weiteren Tests gespeichert.
            $this->forgetSwitch();
            $this->beforeApplicationDestroyed($this->forgetSwitch(...));   // nach dem Zurückrollen, also endgültig
        }
        CoreAccess::boot();
        $this->ident->mfa = true;
        $this->ident->roles = null;   // ohne Rolle in einer Organisation nennt Ident keine
        $this->platformRoles('fake_role');   // ohne Rolle stellt Ident kein Token aus (OA4); diese kennt das Manifest nicht, sie gibt kein Recht
        $this->synced(AccessState::PLATFORM);
        $this->synced($this->ident->organization);
    }

    protected function tearDown(): void
    {
        CoreAccess::refresh();
        AccessAdmin::using(null);
        AccessAudit::using(null);
        $this->tearDownIdent();
    }

    private function forgetSwitch(): void
    {
        DB::table('security_events')->delete();
        DB::table('settings')->where('key', 'like', 'access.core%')->delete();
        CoreAccess::refresh();
    }

    /** Sperrstand von Ident als eben abgeglichen eintragen. */
    protected function synced(string $organization): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table('access_states')->updateOrInsert(['organization_id' => $organization, 'source' => 'ident'],
            ['id' => (string) Str::uuid7(), 'security_version' => 1, 'configuration_version' => 'v1', 'released' => (string) json_encode(ReleasedState::of()['roles']), 'released_version' => 'v1', 'synced_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** Plattformrollen im Token. */
    protected function platformRoles(string ...$roles): void
    {
        $this->ident->platform = $roles === [] ? null : ['version' => 'v1', 'actor' => 'person', 'modules' => ['glossary' => array_map(fn (string $role): array => [
            'role' => $role, 'assignment' => (string) Str::uuid7(), 'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d\TH:i:s\Z'),
        ], array_values($roles))]];
    }

    /** Lokale Plattformrolle, wirksam. */
    protected function localPlatformRole(User $user, string $role): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table('access_platform_assignments')->insert(['id' => (string) Str::uuid7(), 'actor' => 'person', 'subject' => (string) $user->id, 'role' => $role,
            'valid_from' => $now, 'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d H:i:s'), 'state' => 'active', 'tier' => 'standard',
            'requested_by_id' => 'konto-a', 'decided_by_id' => 'konto-b', 'decided_at' => $now, 'reviewed_at' => $now,
            'created_at' => $now, 'created_by_id' => 'system', 'updated_at' => $now, 'updated_by_id' => 'system']);
    }

    protected function viaIdent(string $path): TestResponse
    {
        return $this->get($this->ident->authorize((string) $this->get($path)->headers->get('Location')));
    }

    /** Zugangsrolle an einer Schule, die das Glossary führt; nur damit entsteht ein Konto (GR5). */
    protected function schoolRole(string $role = 'member', string $source = 'pedagogy.teacher'): void
    {
        $this->ident->roles['glossary'] = [['role' => $role, 'scopes' => ['organization' => $this->ident->organization], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => $source, 'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d\TH:i:s\Z')]];
        if (Organization::query()->where('platform_id', $this->ident->organization)->doesntExist()) {
            Organization::query()->create(['name' => 'Schule '.substr($this->ident->organization, -4)])->forceFill(['platform_id' => $this->ident->organization])->save();
        }
    }

    /** Hinweisseite bestätigen: Adresse der zweiten Anfrage bei Ident. */
    protected function confirmNotice(): string
    {
        return (string) $this->post(route('eduksx.federation.account.confirm'))->headers->get('Location');
    }

    /** Erste Anmeldung über Ident: Hinweis bestätigen, damit das Konto entsteht (GR6). */
    protected function firstViaIdent(): TestResponse
    {
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect(route('eduksx.federation.account'));

        return $this->get($this->ident->authorize($this->confirmNotice()));
    }

    protected function person(string $email = 'lea@schule.example', bool $twoFactor = false): User
    {
        return $this->userWithRoles([Role::USER], $email, $twoFactor);
    }

    protected function organization(User $admin, ?string $platformId = null, string $name = 'Schule Beispiel'): Organization
    {
        $organization = Organization::query()->create(['name' => $name, 'created_by_id' => $admin->id]);
        $organization->forceFill(['platform_id' => $platformId])->save();
        $organization->members()->create(['user_id' => $admin->id, 'role' => 'admin', 'status' => 'active']);

        return $organization;
    }

    /** Neue Anfrage: Konto und Rechte aus der Sitzung neu laden. */
    protected function freshRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
