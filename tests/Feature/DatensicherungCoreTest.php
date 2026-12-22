<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\Audit;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use App\Support\DatabaseDump;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\Backup\BackupCipher;
use EduKSX\Core\Backup\BackupRestore;
use EduKSX\Core\Erasure\ErasureEntry;
use EduKSX\Core\Erasure\ErasureRegister;
use EduKSX\Core\Events\PlatformEventReceived;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\TestCase;
use Tests\WithIdent;

/** Datensicherung über den Core (#741): Alias, altes Format, Löschregister, Schritt nach der Wiederherstellung. */
final class DatensicherungCoreTest extends TestCase
{
    use WithIdent {
        tearDown as identTearDown;
    }

    private string $dir = '';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->dir);
        }
        $this->identTearDown();
    }

    /** Löschregister mit Testschlüssel in einem eigenen Ordner, wie in den Tests des Core. */
    private function register(): void
    {
        $this->dir = sys_get_temp_dir().'/glossary-loeschregister-'.bin2hex(random_bytes(4));
        config([
            'eduksx.erasure.key' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
            'eduksx.erasure.path' => $this->dir,
        ]);
        ErasureRegister::initialize();
    }

    /** @return list<ErasureEntry> */
    private function entries(): array
    {
        return [...ErasureRegister::read()];
    }

    /**
     * Ersatz für einen Befehl des Core, der die übergebenen Argumente festhält.
     *
     * @param  array<string, mixed>  $seen
     */
    private function fake(string $signature, array &$seen): void
    {
        $command = new ClosureCommand($signature, function () use (&$seen): int {
            $seen = [...$this->arguments(), ...$this->options()];

            return 0;
        });
        /** @var ConsoleKernel $kernel */
        $kernel = $this->app->make(Kernel::class);
        $kernel->bootstrap();   // Befehle des Glossary und des Core zuerst laden, dann ersetzen
        $kernel->registerCommand($command);
    }

    public function test_konfiguration_schalter_nach_auflage_17(): void
    {
        $this->assertTrue(config('eduksx.backups.features.create'));
        $this->assertFalse(config('eduksx.backups.features.download'));
        $this->assertTrue(config('eduksx.backups.features.restore_command'));
        $this->assertSame(30, config('eduksx.backups.retention_days'));
        $this->assertContains('access_assignments.subject', config('eduksx.erasure.targets.account'));
        // Litestream (#747): nie gesichert
        foreach (['_litestream_lock', '_litestream_seq'] as $table) {
            $this->assertContains($table, config('eduksx.backups.skip_tables'));
        }
    }

    public function test_taegliche_sicherung_ruft_den_core(): void
    {
        $seen = [];
        $this->fake('eduksx:sicherung {--ausloeser=manual} {--grund=} {--schluesselpaar}', $seen);
        config(['eduksx.backups.public_key' => BackupCipher::generateKeypair()['public_key']]);

        $this->artisan('glossary:sicherung')->assertSuccessful();

        $this->assertSame('scheduled', $seen['ausloeser'] ?? null);
    }

    public function test_kopie_des_uebergangs_wird_nach_erfolgreicher_sicherung_entfernt(): void
    {
        $seen = [];
        $this->fake('eduksx:sicherung {--ausloeser=manual} {--grund=} {--schluesselpaar}', $seen);
        config(['eduksx.backups.public_key' => BackupCipher::generateKeypair()['public_key']]);
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach (['taeglich.sqlite', 'taeglich.zip'] as $name) {
            file_put_contents($dir.'/'.$name, 'alt');
            $this->files[] = $dir.'/'.$name;
        }

        $this->artisan('glossary:sicherung')->assertSuccessful();

        $this->assertSame('scheduled', $seen['ausloeser'] ?? null);
        $this->assertFileDoesNotExist($dir.'/taeglich.sqlite');
        $this->assertFileDoesNotExist($dir.'/taeglich.zip');
    }

    public function test_ohne_oeffentlichen_schluessel_uebergang_mit_hinweis(): void
    {
        $seen = [];
        $this->fake('eduksx:sicherung {--ausloeser=manual} {--grund=} {--schluesselpaar}', $seen);
        config(['eduksx.backups.public_key' => null]);

        $this->files[] = storage_path('app/backups/taeglich.sqlite');
        $this->files[] = storage_path('app/backups/taeglich.zip');
        $this->artisan('glossary:sicherung')->expectsOutputToContain('EDUKSX_BACKUP_PUBLIC_KEY');

        $this->assertSame([], $seen);
    }

    public function test_wiederherstellen_reicht_sicherung_des_core_weiter(): void
    {
        $seen = [];
        $this->fake('eduksx:wiederherstellen {id} {--probelauf} {--bestaetigen=} {--schluessel-stdin} {--umzug}', $seen);
        $id = (string) Str::uuid7();

        $this->artisan('glossary:wiederherstellen', ['datei' => '/irgendwo/'.$id.'.eduksx-backup', '--trocken' => true])->assertSuccessful();
        $this->assertSame($id, $seen['id']);
        $this->assertTrue($seen['probelauf']);

        $this->artisan('glossary:wiederherstellen', ['datei' => $id, '--bestaetigen' => $id, '--umzug' => true])->assertSuccessful();
        $this->assertSame($id, $seen['bestaetigen']);
        $this->assertFalse($seen['probelauf']);
        $this->assertTrue($seen['umzug']);

        // --ja ersetzt die Bestätigung mit der Kennung nicht
        $seen = [];
        $this->artisan('glossary:wiederherstellen', ['datei' => $id, '--ja' => true])
            ->expectsOutputToContain('--bestaetigen')->assertExitCode(2);
        $this->assertSame([], $seen);
    }

    public function test_altes_zip_format_wird_erkannt(): void
    {
        $zip = storage_path('framework/testing/alt-'.bin2hex(random_bytes(4)).'.zip');
        DatabaseDump::create($zip, null);
        $this->files[] = $zip;
        $other = storage_path('framework/testing/kein-dump-'.bin2hex(random_bytes(4)).'.txt');
        file_put_contents($other, 'kein Dump');
        $this->files[] = $other;

        $this->assertSame(CoreBackup::FORMAT_LEGACY, CoreBackup::format($zip)['format'] ?? null);
        $this->assertSame(CoreBackup::FORMAT_CORE, CoreBackup::format((string) Str::uuid7())['format'] ?? null);
        $this->assertNull(CoreBackup::format($other));
        $this->assertNull(CoreBackup::format('/gibt/es/nicht.zip'));

        // altes Format geht wie bisher über DumpRestore (ausserhalb von production abgelehnt)
        $this->artisan('glossary:wiederherstellen', ['datei' => $zip, '--trocken' => true])
            ->expectsOutputToContain('Bisheriges Format')
            ->expectsOutputToContain('nur in production')
            ->assertFailed();
        $this->artisan('glossary:wiederherstellen', ['datei' => $other, '--trocken' => true])->assertFailed();
    }

    public function test_kontoloeschung_steht_im_loeschregister(): void
    {
        $this->register();
        $lea = $this->userWithRoles([Role::USER], 'lea.muster@schule.example');
        $id = (string) $lea->id;

        app(AccountManager::class)->delete($lea, $lea);

        $entries = $this->entries();
        $this->assertCount(1, $entries);
        $this->assertSame(['account', $id, 'request'], [$entries[0]->kind, $entries[0]->id, $entries[0]->reason]);
        $this->assertNull(User::query()->find($id));
    }

    public function test_loeschfrist_und_ident_mit_eigenem_grund(): void
    {
        $this->register();
        $offen = $this->userWithRoles([Role::USER], 'offen@schule.example');
        $offen->forceFill(['status' => 'pending', 'created_at' => now()->subDays(8)])->save();
        $ident = $this->userWithRoles([Role::USER], 'ident@schule.example');
        $this->linkIdent($ident, 'ident-sub-4711');

        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $event = new PlatformEventReceived((string) Str::uuid7(), 'ident.user.deleted', 'https://ident.example', now()->utc()->toIso8601ZuluString(), null, ['subject' => 'ident-sub-4711']);
        Event::dispatch($event->eventName(), $event);

        $reasons = [];
        foreach ($this->entries() as $entry) {
            $reasons[$entry->id] = $entry->reason;
        }
        $this->assertSame('retention', $reasons[(string) $offen->id] ?? null);
        $this->assertSame('source', $reasons[(string) $ident->id] ?? null);
    }

    public function test_ohne_register_wird_trotzdem_geloescht(): void
    {
        config(['eduksx.erasure.key' => null]);
        $lea = $this->userWithRoles([Role::USER], 'lea.muster@schule.example');

        app(AccountManager::class)->delete($lea, $lea);

        $this->assertNull(User::query()->find($lea->id));
    }

    public function test_schritte_nach_der_wiederherstellung_sind_eingetragen(): void
    {
        $after = new ReflectionProperty(BackupRestore::class, 'after');
        $this->assertArrayHasKey('glossary', $after->getValue());
        $callbacks = new ReflectionProperty(ErasureRegister::class, 'callbacks');
        $this->assertArrayHasKey('account', $callbacks->getValue());
    }

    public function test_registrierte_konten_werden_ueber_das_modell_erneut_geloescht(): void
    {
        $lea = $this->userWithRoles([Role::USER], 'lea.muster@schule.example');
        $ident = $this->userWithRoles([Role::USER], 'ident@schule.example');
        $this->linkIdent($ident, 'ident-sub-4711');
        $bleibt = $this->userWithRoles([Role::USER], 'bleibt@schule.example');

        $count = CoreBackup::eraseAccounts([(string) $lea->id, 'ident-sub-4711', 'keine-kennung', (string) Str::uuid7()]);

        $this->assertSame(2, $count);
        $this->assertNull(User::query()->find($lea->id));
        $this->assertNull(User::query()->find($ident->id));
        $this->assertNotNull(User::query()->find($bleibt->id));
    }

    public function test_sperrstand_wird_nach_der_wiederherstellung_abgeglichen(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $admin = $this->admin();
        $gesperrt = $this->userWithRoles([Role::USER], 'gesperrt@schule.example');
        $entsperrt = $this->userWithRoles([Role::USER], 'entsperrt@schule.example');
        $eingeschraenkt = $this->userWithRoles([Role::USER], 'eingeschraenkt@schule.example');
        Audit::log($admin, $gesperrt, 'account.blocked');
        Audit::log($admin, $entsperrt, 'account.blocked');
        Audit::log($admin, $entsperrt, 'account.unblocked');
        Audit::log($admin, $eingeschraenkt, 'account.processing_restricted');
        // Stand der Sicherung: alle aktiv, nichts eingeschränkt
        User::query()->update(['status' => 'active', 'blocked_at' => null, 'is_processing_restricted' => false]);

        $this->assertSame(2, CoreBackup::reapplyAccountState($since));

        $this->assertSame('blocked', $gesperrt->fresh()->status);
        $this->assertNotNull($gesperrt->fresh()->blocked_at);
        $this->assertSame('active', $entsperrt->fresh()->status);
        $this->assertTrue($eingeschraenkt->fresh()->is_processing_restricted);
        $this->assertSame('active', $eingeschraenkt->fresh()->status);

        // Einträge vor dem Zeitpunkt der Sicherung zählen nicht
        User::query()->update(['status' => 'active', 'blocked_at' => null, 'is_processing_restricted' => false]);
        $this->assertSame(0, CoreBackup::reapplyAccountState(CarbonImmutable::now()->addMinute()));
    }

    public function test_aufgehobene_loeschvormerkung_gilt_nach_der_wiederherstellung(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $admin = $this->admin();
        $konto = $this->userWithRoles([Role::USER], 'wiederhergestellt@schule.example');
        Audit::log($admin, $konto, 'account.deletion_restored');
        // Stand der Sicherung: vor mehr als 30 Tagen zum Löschen vorgemerkt
        $konto->forceFill(['status' => 'blocked', 'blocked_at' => now()->subDays(40), 'deletion_scheduled_at' => now()->subDays(40), 'deletion_scheduled_by_id' => $admin->id])->save();

        CoreBackup::afterRestore($since);

        $konto = User::query()->find($konto->id);
        $this->assertNotNull($konto, 'Löschfristen dürfen ein wiederhergestelltes Konto nicht löschen');
        $this->assertNull($konto->deletion_scheduled_at);
        $this->assertNull($konto->deletion_scheduled_by_id);
        $this->assertSame('blocked', $konto->status);
    }

    public function test_inaktivitaetshinweise_nach_der_wiederherstellung_neu(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Mail::fake();
        $hinweis = User::query()->create(['first_name' => 'H', 'last_name' => 'Hinweis', 'email' => 'hinweis@schule.example', 'password' => 'ein-langes-Test-Passwort-1']);
        $hinweis->forceFill(['last_login_on' => now()->subMonths(24)->toDateString(), 'inactivity_notice_sent_at' => now()->subDays(40)])->save();
        $neu = User::query()->create(['first_name' => 'N', 'last_name' => 'Neu', 'email' => 'neu@schule.example', 'password' => 'ein-langes-Test-Passwort-1']);
        $neu->forceFill(['last_login_on' => now()->subMonths(24)->toDateString(), 'inactivity_notice_sent_at' => null])->save();

        CoreBackup::afterRestore(CarbonImmutable::now()->subMinute());

        // alter Hinweis zurückgesetzt, im Wartungsmodus nichts gesendet und niemand gelöscht
        $this->assertNotNull(User::query()->find($hinweis->id));
        $this->assertNull($hinweis->fresh()->inactivity_notice_sent_at);
        $this->assertNull($neu->fresh()->inactivity_notice_sent_at);
        Mail::assertNothingSent();

        // der nächste tägliche Lauf sendet beiden einen neuen Hinweis mit voller Frist, löscht aber niemanden
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull(User::query()->find($hinweis->id));
        $this->assertNotNull($hinweis->fresh()->inactivity_notice_sent_at);
        $this->assertNotNull($neu->fresh()->inactivity_notice_sent_at);

        // erst nach Ablauf der vollen Frist ab dem neuen Hinweis wird gelöscht
        $this->travel(Settings::int('retention.notice_days') + 1)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNull(User::query()->find($hinweis->id));
    }

    /** Einträge ohne Salz (vor Core 0.11) leert der Core beim Löschen der handelnden Person ganz: Abgleich unvollständig. */
    public function test_geleerte_eintraege_seit_der_sicherung_werden_gezaehlt(): void
    {
        $alt = $this->userWithRoles([Role::USER], 'alt@schule.example');
        $admin = $this->admin();
        Audit::log($admin, $alt, 'account.blocked');
        DB::table('security_events')->update(['occurred_at' => now()->utc()->subDays(400)->toDateTimeString(), 'erased_at' => now()->utc()->toDateTimeString()]);
        CoreBackup::afterRestore(CarbonImmutable::now()->subMinute());
        $this->assertSame(0, CoreBackup::emptied(), 'Hüllen aus der Zeit vor der Sicherung zählen nicht');

        $gesperrt = $this->userWithRoles([Role::USER], 'gesperrt@schule.example');
        $loeschend = $this->userWithRoles([Role::ADMIN], 'geht@schule.example');
        Audit::log($loeschend, $gesperrt, 'account.blocked');
        DB::table('security_events')->where('action', 'account.blocked')->where('actor_id', $loeschend->id)->update(['actor_salt' => null, 'target_salt' => null]);
        $loeschend->delete();

        CoreBackup::afterRestore(CarbonImmutable::now()->subMinute());
        $this->assertSame(1, CoreBackup::emptied());
    }

    public function test_aufgehobene_sperren_werden_nur_mit_id_zur_pruefung_gemeldet(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $admin = $this->admin();
        $entsperrt = $this->userWithRoles([Role::USER], 'entsperrt@schule.example');
        $frei = $this->userWithRoles([Role::USER], 'frei@schule.example');
        Audit::log($admin, $entsperrt, 'account.unblocked');
        Audit::log($admin, $frei, 'account.processing_unrestricted');
        // Stand der Sicherung: gesperrt bzw. nicht eingeschränkt
        $entsperrt->forceFill(['status' => 'blocked', 'blocked_at' => now()->subDay()])->save();
        $frei->forceFill(['is_processing_restricted' => false])->save();

        $command = new ClosureCommand('eduksx:wiederherstellen {id} {--probelauf} {--bestaetigen=} {--schluessel-stdin} {--umzug}', function () use ($since): int {
            CoreBackup::afterRestore($since);

            return 0;
        });
        /** @var ConsoleKernel $kernel */
        $kernel = $this->app->make(Kernel::class);
        $kernel->bootstrap();
        $kernel->registerCommand($command);
        $id = (string) Str::uuid7();

        $this->artisan('glossary:wiederherstellen', ['datei' => $id, '--bestaetigen' => $id])
            ->expectsOutputToContain('1 Konten bleiben gesperrt')
            ->expectsOutputToContain((string) $entsperrt->id)
            ->doesntExpectOutputToContain('entsperrt@schule.example')
            ->assertSuccessful();

        $this->assertSame([(string) $entsperrt->id], CoreBackup::$review);
        $this->assertSame('blocked', $entsperrt->fresh()->status);
    }
}
