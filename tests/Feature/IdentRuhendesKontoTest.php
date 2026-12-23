<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Sso\RestingAccounts;
use App\Mail\AccountResting;
use App\Mail\InactivityNotice;
use App\Mail\SecurityNotice;
use App\Models\Proposal;
use App\Models\User;
use App\Proposals\ProposalService;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Konto ohne Schule (#186; EduKSX-Architektur KONZEPT-ROLLEN §8j GR8): ruhen, zurückholen, übernehmen, löschen. */
final class IdentRuhendesKontoTest extends TestCase
{
    use SendsPlatformEvents;
    use WithIdentRoles {
        setUp as private setUpIdentRoles;
    }

    protected function setUp(): void
    {
        $this->setUpIdentRoles();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example', 'session.driver' => 'database']);
        Mail::fake();
    }

    private function fromIdent(string $email = 'neu@schule.example'): User
    {
        $user = $this->person($email);
        $user->forceFill(['is_from_ident' => true, 'has_password' => false, 'last_login_on' => today()])->save();
        $this->linkIdent($user);

        return $user;
    }

    private function removed(): void
    {
        $this->postPlatformEvent('ident.membership.removed', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001', 'role' => 'member',
            'organization_id' => $this->ident->organization])->assertNoContent();
    }

    /** Link aus der einzigen Mitteilung. */
    private function link(): string
    {
        $url = '';
        Mail::assertQueued(AccountResting::class, 1);
        Mail::assertQueued(AccountResting::class, function (AccountResting $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        return $url;
    }

    /** Ziel des Formulars mit dieser Aktion auf der Seite. */
    private function form(string $url, string $action): string
    {
        $page = (string) $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('~action="([^"]*/'.$action.'\?[^"]*)"~', $page, $match), $action);

        return html_entity_decode($match[1]);
    }

    public function test_konto_ruht_und_wird_geloescht(): void
    {
        $user = $this->fromIdent();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->removed();
        $this->removed();
        $this->assertSame('blocked', $user->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertCount(1, $this->securityEvents('account.ident_ended'));
        $this->link();

        // auch lokal keine Anmeldung, und die Verwaltung hebt das Ruhen nicht auf
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'ein-langes-Test-Passwort-1']);
        $this->assertGuest();
        try {
            app(AccountManager::class)->unblock(null, $user->fresh());
            $this->fail('Das Ruhen liess sich aufheben.');
        } catch (AccessDenied) {
        }

        $this->travel(29)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen', ['--trocken' => true]);
        $this->assertNotNull($user->fresh());
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    public function test_anmeldung_fuer_eine_andere_schule_holt_es_zurueck(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->viaIdent('/anmelden/extern/ident');   // ohne Zuweisung ruht es weiter
        $this->assertGuest();
        $this->assertNotNull($user->fresh()->ident_ended_at);

        $this->platformRoles('moderator');
        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_ended_at]);
    }

    public function test_sperre_der_verwaltung_bleibt(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $url = $this->link();
        app(AccountManager::class)->block(null, $user->fresh());
        $this->get($url)->assertRedirect('/anmelden');
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertGuest();
        $this->assertSame('blocked', $user->fresh()->status);
    }

    public function test_uebernehmen(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user);
        $this->removed();
        $url = $this->link();
        $this->assertStringNotContainsString('schule.example', $url);
        $this->get(str_replace('konto-ruht/', 'konto-ruht/x', $url))->assertNotFound();
        $this->get($url.'x')->assertForbidden();
        $adopt = $this->form($url, 'uebernehmen');
        $this->assertSame('blocked', $user->fresh()->status);   // der Aufruf allein ändert nichts

        $data = ['first_name' => 'Mia', 'last_name' => 'Muster', 'password' => 'Ein-langes-Kennwort-2026', 'password_confirmation' => 'Ein-langes-Kennwort-2026'];
        $this->post($adopt, $data)->assertSessionHasErrors('datenschutz');
        $this->post($adopt, $data + ['datenschutz' => '1'])->assertRedirect('/anmelden')->assertSessionHas('status');
        $fresh = $user->fresh();
        $this->assertSame(['active', false, true, 'Mia Muster', null], [$fresh->status, $fresh->is_from_ident, $fresh->has_password, $fresh->name, $fresh->ident_ended_at]);
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame([null, Proposal::ANONYMOUS], [$proposal->fresh()->author_id, $proposal->fresh()->author_label]);
        $this->assertCount(1, $this->securityEvents('account.ident_adopted'));
        $this->post($adopt, $data + ['datenschutz' => '1'])->assertSessionHasErrors('email');   // nur einmal
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'Ein-langes-Kennwort-2026']);
        $this->assertAuthenticatedAs($fresh);
        $this->travel(40)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
    }

    public function test_uebernehmen_mit_vorschlaegen_und_ohne_registrierung(): void
    {
        config(['glossary.registration_open' => false]);
        $user = $this->fromIdent();
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user);
        $this->removed();
        $url = $this->link();
        $this->get($url)->assertOk()->assertDontSee('Als eigenes Konto übernehmen');
        config(['glossary.registration_open' => true]);
        $this->post($this->form($url, 'uebernehmen'), ['first_name' => 'Mia', 'last_name' => 'Muster', 'password' => 'Ein-langes-Kennwort-2026',
            'password_confirmation' => 'Ein-langes-Kennwort-2026', 'datenschutz' => '1', 'beitraege' => '1'])->assertSessionHas('status');
        $this->assertSame($user->id, $proposal->fresh()->author_id);
    }

    public function test_sofort_loeschen(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->post($this->form($this->link(), 'loeschen'))->assertRedirect('/anmelden')->assertSessionHas('status');
        $this->assertNull($user->fresh());
    }

    /** Ein eigenes Konto bleibt nutzbar und verliert nach der Frist nur die Verknüpfung (MX6). */
    public function test_eigenes_konto_verliert_nur_die_verknuepfung(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->removed();
        $this->assertSame('active', $user->fresh()->status);
        Mail::assertNotQueued(AccountResting::class);
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertSame('active', $user->fresh()?->status);
        $this->assertNull($user->fresh()->ident_ended_at);
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_ENDED);
    }

    public function test_ohne_anmeldung_nach_zwoelf_monaten(): void
    {
        $user = $this->fromIdent();
        $own = $this->person('noe@schule.example');
        foreach ([$user, $own] as $account) {
            $account->forceFill(['last_login_on' => now()->subMonths(12)->toDateString()])->save();
        }
        $this->artisan('glossary:loeschfristen');
        Mail::assertQueued(InactivityNotice::class, 1);
        Mail::assertQueued(InactivityNotice::class, fn (InactivityNotice $m): bool => $m->months === 12 && $m->hasTo('neu@schule.example'));
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
        $this->assertNotNull($own->fresh());
    }

    /** Nach dem Zurückspielen ruht wieder, was seither ruhte; wer seither zurück ist, wird nicht gelöscht. */
    public function test_nach_dem_zurueckspielen(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $user = $this->fromIdent();
        $this->removed();
        $user->fresh()->forceFill(['status' => 'active', 'ident_ended_at' => null])->save();
        CoreBackup::reconcileAccountState($since);
        $this->assertTrue(RestingAccounts::rests($user->fresh()));

        $this->travel(1)->minutes();
        RestingAccounts::resume($user->fresh());
        $user->fresh()->forceFill(['status' => 'blocked', 'ident_ended_at' => now()])->save();
        $this->assertSame([(string) $user->id], CoreBackup::reconcileAccountState($since)['review']);
        $this->assertNull($user->fresh()->ident_ended_at);
    }
}
