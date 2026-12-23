<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\Sso\IdentHeld;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use App\Support\GlossarySystemChecks;
use Carbon\CarbonImmutable;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Sperren und Löschungen aus EduKSX-Ident (#185, #187): Wirkung, Schutzregeln, Wiederherstellung. */
final class IdentEreignisseTest extends TestCase
{
    use SendsPlatformEvents, WithIdent;

    private function send(string $type, string $subject = 'fake-sub-0001'): TestResponse
    {
        return $this->postPlatformEvent($type, ['user_id' => (string) Str::uuid7(), 'subject' => $subject]);
    }

    private function person(string $email = 'lea@schule.example'): User
    {
        $user = $this->userWithRoles([Role::USER], $email);
        $this->linkIdent($user);

        return $user;
    }

    public function test_loeschung_entfernt_konto_und_verknuepfung(): void
    {
        $user = $this->person();

        $this->send('ident.user.deleted')->assertNoContent();

        $this->assertNull(User::query()->find($user->id));
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertCount(1, $this->securityEvents('account.deleted_by_ident'));
    }

    public function test_sperre_beendet_sitzungen_und_ist_wiederholbar(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->person();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->send('ident.user.disabled')->assertNoContent();
        $this->send('ident.user.disabled')->assertNoContent();

        $this->assertSame('blocked', $user->fresh()?->status);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertCount(1, $this->securityEvents('account.ident_blocked'));
    }

    public function test_unbekannte_kennung_hat_keine_wirkung(): void
    {
        $user = $this->person();

        $this->send('ident.user.deleted', 'andere-kennung')->assertNoContent();

        $this->assertNotNull(User::query()->find($user->id));
    }

    public function test_eingeschraenkte_bearbeitung_sperrt_immer_und_haelt_die_loeschung_zurueck(): void
    {
        $user = $this->person();
        $user->forceFill(['is_processing_restricted' => true])->save();

        $this->send('ident.user.deleted')->assertStatus(500);

        $this->assertSame('blocked', $user->fresh()?->status);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id]);
        $held = $this->securityEvents(IdentHeld::ACTION);
        $this->assertCount(1, $held);
        $this->assertSame(['denied', 'loeschung', 'eingeschraenkt'], [$held[0]->result, $held[0]->details['anlass'], $held[0]->details['grund']]);

        // Einschränkung aufgehoben: Die nächste Zustellung löscht
        $user->fresh()?->forceFill(['is_processing_restricted' => false])->save();
        $this->send('ident.user.deleted')->assertNoContent();
        $this->assertNull(User::query()->find($user->id));
    }

    public function test_letztes_konto_der_verwaltung_bleibt_und_wird_gemeldet(): void
    {
        $admin = $this->admin();
        $this->linkIdent($admin);

        $this->send('ident.user.disabled')->assertStatus(500);
        $this->send('ident.user.disabled')->assertStatus(500);
        $this->send('ident.user.deleted')->assertStatus(500);

        $this->assertSame('active', $admin->fresh()?->status);
        $this->assertCount(2, $this->securityEvents(IdentHeld::ACTION), 'je Anlass und Tag ein Eintrag');
        $this->assertSame([(string) $admin->id => IdentHeld::DELETE], IdentHeld::open());
        $this->actingAs($admin)->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('benutzer.0.ident_gemeldet', 'loeschung'));
        $names = array_map(fn ($c): string => $c->name, GlossarySystemChecks::run());
        $this->assertContains('Zurückgehaltene Meldungen aus EduKSX-Ident', $names);

        $this->userWithRoles([Role::ADMIN], 'zweite@example.org');
        $this->send('ident.user.disabled')->assertNoContent();
        $this->assertSame('blocked', $admin->fresh()?->status);
    }

    /** P20 Auflage 96: Core trägt die Kennung ein, bevor die Schutzregel greift. */
    public function test_wiederherstellung_loescht_geschuetzte_konten_nicht_und_nennt_sie(): void
    {
        $admin = $this->admin();
        $this->linkIdent($admin, 'sub-admin');
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->linkIdent($lea, 'sub-lea');
        $fremd = $this->userWithRoles([Role::USER], 'fremd@schule.example');
        $this->linkIdent($fremd, 'sub-fremd', 'https://anderer-aussteller.example');

        $this->assertSame(1, CoreBackup::eraseAccounts(['sub-admin', 'sub-lea', 'sub-fremd']));
        CoreBackup::afterRestore(CarbonImmutable::now()->subMinute());

        $this->assertNull(User::query()->find($lea->id));
        $this->assertNotNull(User::query()->find($admin->id));
        $this->assertNotNull(User::query()->find($fremd->id));
        $this->assertSame([(string) $admin->id], CoreBackup::review());
    }

    public function test_geloeste_verknuepfung_kommt_nicht_aus_der_sicherung_zurueck(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', twoFactor: false);
        $id = $this->linkIdent($user);
        $this->linkIdent($this->userWithRoles([Role::USER], 'remo@schule.example'), 'fake-sub-0002');
        $this->actingAs($user)->delete("/konto/anmeldedienste/ident/{$id}", ['password' => 'ein-langes-Test-Passwort-1']);
        $this->linkIdent($user);   // Stand der Sicherung
        DB::table(Federation::TABLE)->update(['linked_at' => now()->subDay()]);

        CoreBackup::afterRestore($since);

        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $user->id]);
        $this->assertDatabaseHas(Federation::TABLE, ['subject' => 'fake-sub-0002']);
    }

    /** Gelöst, danach in Ident gelöscht: Eine ältere Sicherung enthält die Verknüpfung noch, das Konto bleibt gültig. */
    public function test_wiederherstellung_loescht_kein_konto_mit_geloester_verknuepfung(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', twoFactor: false);
        $id = $this->linkIdent($user);
        $this->actingAs($user)->delete("/konto/anmeldedienste/ident/{$id}", ['password' => 'ein-langes-Test-Passwort-1']);
        $this->linkIdent($user);   // Stand der Sicherung
        DB::table(Federation::TABLE)->update(['linked_at' => now()->subDay()]);

        $this->assertSame(0, CoreBackup::eraseAccounts(['fake-sub-0001']));
        CoreBackup::afterRestore(CarbonImmutable::now()->subHour());

        $this->assertNotNull(User::query()->find($user->id));
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertSame([(string) $user->id], CoreBackup::review());
    }

    public function test_eigene_loeschung_traegt_die_verknuepfung_mit(): void
    {
        $user = $this->person();

        app(AccountManager::class)->delete($user, $user);

        $this->assertDatabaseEmpty(Federation::TABLE);
    }
}
