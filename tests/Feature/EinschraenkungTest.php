<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\ProcessingRestriction;
use App\Mail\InactivityNotice;
use App\Mail\RestrictionEnded;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Eingeschränkte Bearbeitung: Geschäftsnummer, Überprüfung und Nachfrist (#872, DB-Standard B13 EB6). */
class EinschraenkungTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'glossary:einschraenken';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
    }

    private function restrict(User $user, string $case = 'DS-2026-001', int $days = 80): void
    {
        $this->artisan(self::COMMAND, ['konto' => $user->id, '--auftrag' => $case, '--bis' => now()->addDays($days)->toDateString()])->assertSuccessful();
    }

    private function daily(): void
    {
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
    }

    public function test_geschaeftsnummer_und_datum_sind_pflicht(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $valid = now()->addYear()->toDateString();
        foreach ([[], ['--auftrag' => 'DS-1'], ['--bis' => $valid], ['--auftrag' => 'Lea Muster', '--bis' => $valid], ['--auftrag' => 'DS-1', '--bis' => now()->toDateString()],
            ['--auftrag' => 'DS-1', '--bis' => now()->addYear()->addDay()->toDateString()], ['--auftrag' => 'DS-1', '--bis' => '2027-02-31']] as $options) {
            $this->artisan(self::COMMAND, ['konto' => $lea->id] + $options)->assertFailed();
        }
        $this->assertFalse($lea->fresh()->is_processing_restricted);
        $this->assertSame(7, DB::table('security_events')->where('action', 'account.processing_restricted')->where('result', 'denied')->count());

        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--auftrag' => 'DS-1', '--bis' => $valid])->assertSuccessful();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--auftrag' => 'DS-2', '--bis' => $valid])->assertFailed();   // schon eingeschränkt
        $this->assertSame('DS-1', $lea->fresh()->restriction_case_ref);
    }

    public function test_nachfrist_beginnt_bei_erneuter_einschraenkung_nicht_neu(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $lea->forceFill(['email_verified_at' => now()])->save();
        app(AccountManager::class)->scheduleDeletion(null, $lea);
        $this->restrict($lea);
        $this->travel(40)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true])->assertSuccessful();
        Mail::assertQueued(RestrictionEnded::class, fn (RestrictionEnded $m): bool => ! $m->keepable && $m->deleteOn === now()->addDays(30)->format('d.m.Y'));
        $this->assertSame(now()->addDays(30)->toDateString(), AccountManager::deletionDue($lea->fresh())?->toDateString());

        $this->travel(20)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--auftrag' => 'DS-2026-001', '--bis' => now()->addDays(80)->toDateString()])->assertFailed();   // neue Nummer nötig
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--auftrag' => 'DS-2026-002', '--bis' => now()->addDays(91)->toDateString()])->assertFailed();   // höchstens 90 Tage
        $this->restrict($lea, 'DS-2026-002');
        $this->travel(60)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true])->assertSuccessful();
        $this->travel(9)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->travel(2)->days();
        $this->daily();
        $this->assertNull($lea->fresh());
    }

    public function test_laufende_frist_bleibt_unveraendert(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        app(AccountManager::class)->scheduleDeletion(null, $lea);
        $this->restrict($lea);
        $this->travel(10)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true])->assertSuccessful();
        $this->assertNull($lea->fresh()->restriction_grace_until);
        $this->assertNull($lea->fresh()->restriction_case_ref);
        Mail::assertNotQueued(RestrictionEnded::class);
        $this->travel(21)->days();
        $this->daily();
        $this->assertNull($lea->fresh());
    }

    public function test_inaktives_konto_wird_nach_der_nachfrist_ohne_zweiten_hinweis_geloescht(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $lea->forceFill(['last_login_on' => today(), 'email_verified_at' => now()])->save();
        $tim = $this->userWithRoles([Role::USER], 'tim@schule.example');
        $tim->forceFill(['last_login_on' => today(), 'email_verified_at' => now()])->save();
        $this->travel(20)->months();
        $this->restrict($lea, days: 300);
        $this->restrict($tim, 'DS-2026-002', 300);
        $this->travel(6)->months();
        $this->daily();
        Mail::assertNotQueued(InactivityNotice::class);
        foreach ([$lea, $tim] as $user) {
            $this->artisan(self::COMMAND, ['konto' => $user->id, '--aufheben' => true])->assertSuccessful();
        }
        Mail::assertQueued(RestrictionEnded::class, fn (RestrictionEnded $m): bool => $m->keepable);
        $tim->refresh()->forceFill(['last_login_on' => today(), 'inactivity_notice_sent_at' => null])->save();   // meldet sich wieder an
        $this->travel(29)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->travel(2)->days();
        $this->daily();
        $this->assertNull($lea->fresh());
        $this->assertNotNull($tim->fresh());
        Mail::assertNotQueued(InactivityNotice::class);
    }

    public function test_ueberpruefung_meldet_sich_und_braucht_nach_fristablauf_eine_zweite_person(): void
    {
        $admin = $this->admin();
        $second = $this->userWithRoles([Role::ADMIN], 'zweite@schule.example');
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        app(AccountManager::class)->scheduleDeletion(null, $lea);
        $this->restrict($lea, days: 20);
        $events = fn (string $action): int => DB::table('security_events')->where('action', $action)->where('result', 'ok')->count();
        $this->daily();
        $this->assertSame(0, $events('account.processing_review_due'));
        $this->travel(21)->days();
        $this->daily();
        $this->daily();
        $this->assertSame(1, $events('account.processing_review_due'));

        // vor Ablauf der Löschfrist genügt eine Person, mit Begründung aus der Liste
        $review = ['konto' => $lea->id, '--ueberpruefen' => true, '--grund' => 'verfahren', '--durch' => $admin->email, '--bis' => now()->addDays(20)->toDateString()];
        $this->artisan(self::COMMAND, ['--grund' => 'weil Lea es will'] + $review)->assertFailed();
        $this->artisan(self::COMMAND, ['--durch' => $lea->email] + $review)->assertFailed();
        $this->artisan(self::COMMAND, $review)->assertSuccessful();
        $this->assertSame(0, ProcessingRestriction::reviewsDue()->count());

        $this->travel(51)->days();
        $this->daily();
        $this->assertSame(2, $events('account.processing_review_due'));
        $this->assertSame(1, $events('account.processing_review_overdue'));
        $review['--bis'] = now()->addDays(90)->toDateString();
        $this->artisan(self::COMMAND, $review)->assertFailed();
        $this->artisan(self::COMMAND, $review + ['--bestaetigt' => $admin->email])->assertFailed();
        $this->artisan(self::COMMAND, ['--bis' => now()->addDays(91)->toDateString()] + $review + ['--bestaetigt' => $second->email])->assertFailed();
        $this->artisan(self::COMMAND, $review + ['--bestaetigt' => $second->email])->assertSuccessful();
        $this->assertDatabaseHas('security_events', ['action' => 'account.processing_review_confirmed', 'actor_id' => $second->id, 'target_id' => $lea->id]);
        $this->assertNotNull($lea->fresh());
        $this->assertTrue($lea->fresh()->is_processing_restricted);
    }

    public function test_loeschgesuch_hebt_auf_und_loescht_sofort(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->restrict($lea);
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--loeschgesuch' => true])->assertFailed();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--loeschgesuch' => true, '--no-interaction' => true])->assertSuccessful();
        $this->assertNull($lea->fresh());
    }

    /** Nach einer Wiederherstellung gelten Nummer, Datum und Nachfrist weiter. */
    public function test_wiederherstellung(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $tim = $this->userWithRoles([Role::USER], 'tim@schule.example');
        app(AccountManager::class)->scheduleDeletion(null, $tim);
        $backup = CarbonImmutable::now()->addMinute();
        $this->travel(2)->minutes();
        $this->restrict($lea);
        $this->restrict($tim, 'DS-2026-002');
        $review = $lea->fresh()->restriction_review_on;
        $this->travel(40)->days();
        $this->artisan(self::COMMAND, ['konto' => $tim->id, '--aufheben' => true])->assertSuccessful();
        $until = $tim->fresh()->restriction_grace_until;
        User::query()->update(['is_processing_restricted' => false, 'restriction_case_ref' => null, 'restriction_started_at' => null, 'restriction_review_on' => null, 'restriction_grace_until' => null]);

        CoreBackup::reapplyAccountState($backup);
        $this->assertTrue($lea->fresh()->is_processing_restricted);
        $this->assertSame('DS-2026-001', $lea->fresh()->restriction_case_ref);
        $this->assertTrue($review->equalTo($lea->fresh()->restriction_review_on));
        $this->assertTrue($until->equalTo($tim->fresh()->restriction_grace_until));
        $this->daily();
        $this->assertNotNull($tim->fresh());
    }
}
