<?php

namespace Tests\Feature;

use App\Access\Schema2\Manifest;
use EduKSX\Core\Logging\UseEduksxFormat;
use EduKSX\Core\Testing\AssertsConformance;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/** Konformitätstest der Plattform aus eduksx/core (DB-Standard E5, API-Standard D8, #334). */
final class ConformanceTest extends TestCase
{
    use AssertsConformance;

    public function test_datenbank(): void
    {
        $this->assertDatabaseConforms();
    }

    public function test_api_grundlagen(): void
    {
        $this->assertApiBasicsConform();
    }

    public function test_openapi_und_routen(): void
    {
        $this->assertOpenApiConforms(base_path('openapi/glossary-v1.json'));
    }

    /**
     * Protokoll im Image (LOG_FORMAT=json): Format und Maskierung von eduksx/core (KONZEPT-PROTOKOLLIERUNG §6, #521).
     */
    public function test_protokoll_maskiert_personendaten(): void
    {
        $previous = getenv('LOG_FORMAT');
        putenv('LOG_FORMAT=json');
        $_ENV['LOG_FORMAT'] = $_SERVER['LOG_FORMAT'] = 'json';
        try {
            $channels = (require base_path('config/logging.php'))['channels'];
        } finally {
            $previous === false ? putenv('LOG_FORMAT') : putenv('LOG_FORMAT='.$previous);
            unset($_ENV['LOG_FORMAT'], $_SERVER['LOG_FORMAT']);
        }
        config(['logging.channels.stderr' => $channels['stderr']]);

        $this->assertLoggingMasksPersonalData('stderr');
    }

    /** Ausser auf dem eigenen Rechner gilt das maskierte Format in jedem Kanal (#961): Der Text einer Ausnahme kann eine Adresse enthalten. */
    public function test_ausnahmen_in_jedem_protokollkanal_ohne_text(): void
    {
        $file = storage_path('logs/maskierung-'.getmypid().'.log');
        try {
            foreach (array_diff(array_keys(config('logging.channels')), ['stack', 'null', 'emergency']) as $channel) {
                $this->assertSame([UseEduksxFormat::class], config("logging.channels.{$channel}.tap"), $channel);
            }
            config(['logging.channels.single.path' => $file]);
            Log::channel('single')->warning('Mail fehlgeschlagen', ['exception' => new RuntimeException('550 <lea.muster@schule.example> unbekannt')]);
            $line = (string) file_get_contents($file);
        } finally {
            File::delete($file);
        }
        $this->assertStringContainsString('RuntimeException', $line);
        $this->assertStringNotContainsString('lea.muster', $line);
    }

    /** «Meine Daten» (#961): Jede Tabelle mit Personenbezug hat einen Abschnitt oder einen Grund, jede Spalte eine Angabe. */
    public function test_auskunft_vollstaendig(): void
    {
        $this->assertPersonalDataComplete();
    }

    public function test_berechtigungsmanifest(): void
    {
        $this->assertAccessManifestConforms(Manifest::definition());
    }

    public function test_servicekonten(): void
    {
        $this->assertServiceAccountsConform();
    }

    /** Steckbrief und /health nach spec/v1 (#189). */
    public function test_steckbrief_und_health(): void
    {
        $this->assertPlatformEndpointsConform();
    }
}
