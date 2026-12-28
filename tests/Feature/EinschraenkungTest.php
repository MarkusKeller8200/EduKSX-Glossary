<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\ProcessingRestriction;
use App\Mail\InactivityNotice;
use App\Mail\RestrictionEnded;
use App\Mail\RestrictionReviewOverdue;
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

    private const BY = 'durch@schule.example';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        $this->userWithRoles([Role::ADMIN], self::BY);
    }

    private function restrict(User $user, string $case = 'DS-2026-001', int $days = 80): void
    {
        $this->artisan(self::COMMAND, ['konto' => $user->id, '--durch' => self::BY, '--auftrag' => $case, '--bis' => now()->addDays($days)->toDateString()])->assertSuccessful();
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
            $this->artisan(self::COMMAND, ['konto' => $lea->id, '--durch' => self::BY] + $options)->assertFailed();
        }
        $this->assertFalse($lea->fresh()->is_processing_restricted);
        $this->assertSame(7, DB::table('security_events')->where('action', 'account.processing_restricted')->where('result', 'denied')->count());

        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--durch' => self::BY, '--auftrag' => 'DS-1', '--bis' => $valid])->assertSuccessful();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--durch' => self::BY, '--auftrag' => 'DS-2', '--bis' => $valid])->assertFailed();   // schon eingeschränkt
        $this->assertSame('DS-1', $lea->fresh()->restriction_case_ref);
    }

    public function test_nachfrist_beginnt_bei_erneuter_einschraenkung_nicht_neu(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $lea->forceFill(['email_verified_at' => now()])->save();
        app(AccountManager::class)->scheduleDeletion(null, $lea);
        $this->restrict($lea);
        $this->travel(40)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
        Mail::assertQueued(RestrictionEnded::class, fn (RestrictionEnded $m): bool => ! $m->keepable && $m->deleteOn === now()->addDays(30)->format('d.m.Y'));
        $this->assertSame(now()->addDays(30)->toDateString(), AccountManager::deletionDue($lea->fresh())?->toDateString());

        $this->travel(20)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--durch' => self::BY, '--auftrag' => 'DS-2026-001', '--bis' => now()->addDays(80)->toDateString()])->assertFailed();   // neue Nummer nötig
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--durch' => self::BY, '--auftrag' => 'DS-2026-002', '--bis' => now()->addDays(91)->toDateString()])->assertFailed();   // höchstens 90 Tage
        $this->restrict($lea, 'DS-2026-002');
        $this->travel(60)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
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
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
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
            $this->artisan(self::COMMAND, ['konto' => $user->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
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

        // überfällig: einmal an die Funktionsadresse, nur mit Geschäftsnummer und Datum (Auflage 262)
        config(['eduksx.account_management.contact' => null]);
        $due = now()->addDays(20)->format('d.m.Y');
        Mail::assertNotQueued(RestrictionReviewOverdue::class);
        $this->travel(51)->days();
        $this->daily();
        Mail::assertNotQueued(RestrictionReviewOverdue::class);
        config(['eduksx.account_management.contact' => 'konten@eduksx.example']);   // fehlte bisher: der nächste Lauf holt es nach
        $this->daily();
        $this->daily();
        Mail::assertQueued(RestrictionReviewOverdue::class, 1);
        Mail::assertQueued(RestrictionReviewOverdue::class, fn (RestrictionReviewOverdue $m): bool => $m->hasTo('konten@eduksx.example') && str_contains($m->render(), 'DS-2026-001')
            && str_contains($m->render(), $due) && ! str_contains($m->render(), $lea->id) && ! str_contains($m->render(), 'lea@') && ! str_contains($m->render(), e($lea->name)));
        $this->assertSame(2, $events('account.processing_review_due'));
        $this->assertSame(1, $events('account.processing_review_overdue'));
        $this->assertSame(1, $events('account.processing_review_reported'));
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
        $request = ['konto' => $lea->id, '--aufheben' => true, '--loeschgesuch' => true, '--no-interaction' => true];
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--loeschgesuch' => true])->assertFailed();
        foreach ([[], ['--durch' => self::BY], ['--auftrag' => 'DS-2026-009'], ['--durch' => self::BY, '--auftrag' => 'DS-2026-001']] as $options) {   // Person und eigene Nummer des Gesuchs
            $this->artisan(self::COMMAND, $request + $options)->assertFailed();
        }
        $this->assertNotNull($lea->fresh());
        $this->artisan(self::COMMAND, $request + ['--durch' => self::BY, '--auftrag' => 'DS-2026-009'])->assertSuccessful();
        $this->assertNull($lea->fresh());
        $this->assertSame(4, DB::table('security_events')->where('action', 'account.processing_unrestricted')->where('result', 'denied')->count());
    }

    public function test_letztes_verwaltungskonto_bleibt_mit_eintrag(): void
    {
        $by = User::query()->where('email', self::BY)->firstOrFail();
        $operator = $this->userWithRoles([Role::DEVELOPER], 'betrieb@schule.example');
        $this->restrict($operator);
        $this->artisan(self::COMMAND, ['konto' => $operator->id, '--aufheben' => true, '--loeschgesuch' => true, '--no-interaction' => true, '--durch' => self::BY, '--auftrag' => 'DS-2026-009'])->assertFailed();
        $this->assertTrue($operator->fresh()->is_processing_restricted);
        $this->assertDatabaseHas('security_events', ['action' => 'account.processing_unrestricted', 'target_id' => $operator->id, 'actor_id' => $by->id, 'result' => 'denied']);
    }

    /** Ohne handelnde Person mit dem Recht «Benutzer und Rollen verwalten» geschieht nichts. */
    public function test_handelnde_person_ist_pflicht(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->userWithRoles([Role::MODERATOR], 'mod@schule.example');
        $set = ['konto' => $lea->id, '--auftrag' => 'DS-1', '--bis' => now()->addDays(10)->toDateString()];
        $this->artisan(self::COMMAND, $set)->assertFailed();
        $this->artisan(self::COMMAND, $set + ['--durch' => 'mod@schule.example'])->assertFailed();
        $this->artisan(self::COMMAND, $set + ['--durch' => 'lea@schule.example'])->assertFailed();
        // wer nicht in Frage kommt, steht nicht als Urheber
        $this->assertSame([null], DB::table('security_events')->where('action', 'account.processing_restricted')->where('result', 'denied')->distinct()->pluck('actor_id')->all());
        $this->assertFalse($lea->fresh()->is_processing_restricted);
        $this->restrict($lea);
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true])->assertFailed();
        $this->assertTrue($lea->fresh()->is_processing_restricted);
    }

    /** Eine unbestätigte Registrierung bleibt während der Einschränkung; danach gilt die Nachfrist, ohne mögliche Mitteilung. */
    public function test_unbestaetigte_registrierung(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $lea->forceFill(['status' => 'pending', 'email_verified_at' => null])->save();
        $this->restrict($lea);
        $this->travel(10)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--durch' => self::BY])->expectsOutputToContain('nicht per E-Mail benachrichtigen')->assertSuccessful();
        $this->travel(29)->days();
        $this->daily();
        $this->assertNotNull($lea->fresh());
        $this->travel(2)->days();
        $this->daily();
        $this->assertNull($lea->fresh());
    }

    /** Fällt der Grund der Löschung weg, endet die Nachfrist mit ihrer Geschäftsnummer. */
    public function test_nachfrist_endet_mit_dem_grund_der_loeschung(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea@schule.example');
        app(AccountManager::class)->scheduleDeletion(null, $lea);
        $this->restrict($lea);
        $this->travel(40)->days();
        $this->artisan(self::COMMAND, ['konto' => $lea->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
        $lea->refresh()->forceFill(['first_name' => 'Lea'])->save();
        $this->assertNotNull($lea->fresh()->restriction_grace_until);
        app(AccountManager::class)->restoreDeletion(null, $lea->fresh());
        $this->assertNull($lea->fresh()->restriction_grace_until);
        $this->assertNull($lea->fresh()->restriction_case_ref);
        $this->assertFalse(ProcessingRestriction::expired($lea->fresh()));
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
        $this->artisan(self::COMMAND, ['konto' => $tim->id, '--aufheben' => true, '--durch' => self::BY])->assertSuccessful();
        $until = $tim->fresh()->restriction_grace_until;
        User::query()->update(['is_processing_restricted' => false, 'restriction_case_ref' => null, 'restriction_started_at' => null, 'restriction_review_on' => null, 'restriction_grace_until' => null]);

        CoreBackup::reapplyAccountState($backup);
        $this->assertTrue($lea->fresh()->is_processing_restricted);
        $this->assertSame('DS-2026-001', $lea->fresh()->restriction_case_ref);
        $this->assertTrue($review->equalTo($lea->fresh()->restriction_review_on));
        $this->assertTrue($until->equalTo($tim->fresh()->restriction_grace_until));
        $this->daily();
        $this->assertNotNull($tim->fresh());

        // erneut eingeschränkt: Der ruhende Rest überlebt eine Wiederherstellung auch
        $this->travel(10)->days();
        $backup = CarbonImmutable::now()->addMinute();
        $this->travel(2)->minutes();
        $this->restrict($tim, 'DS-2026-003');
        $left = $tim->fresh()->restriction_grace_left_days;
        $this->assertSame(20, $left);
        $tim->fresh()->forceFill(['is_processing_restricted' => false, 'restriction_case_ref' => 'DS-2026-002', 'restriction_grace_left_days' => null, 'restriction_grace_until' => $until])->save();
        CoreBackup::reapplyAccountState($backup);
        $this->assertSame($left, $tim->fresh()->restriction_grace_left_days);
        $this->assertNull($tim->fresh()->restriction_grace_until);
    }
}
