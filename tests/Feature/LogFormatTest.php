<?php

namespace Tests\Feature;

use App\Logging\ModuleProcessor;
use App\Providers\AppServiceProvider;
use DateTimeImmutable;
use EduKSX\Core\Logging\UseEduksxFormat;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Monolog\Level;
use Monolog\LogRecord;
use PDOException;
use Tests\TestCase;

/** Logzeilen nennen Modul und Version (#192, #693): Version kommt aus dem Glossary, das Format aus eduksx/core. */
class LogFormatTest extends TestCase
{
    public function test_logzeile_enthaelt_modul_und_version(): void
    {
        $record = new LogRecord(new DateTimeImmutable, 'stderr', Level::Info, 'Test', [], ['request_id' => 'abc']);

        $text = (new ModuleProcessor)($record);
        $this->assertSame('glossary', $text->extra['module']);
        $this->assertSame((string) config('glossary.version'), $text->extra['version']);

        $json = UseEduksxFormat::shape($text, (string) config('eduksx.module'));
        $this->assertSame('glossary', $json->extra['module']);
        $this->assertSame((string) config('glossary.version'), $json->extra['version']);
        $this->assertSame('abc', $json->extra['request_id']);
    }

    /** Meldungen geplanter Befehle erreichen das Protokoll des Containers über einen vererbten Kanal (#810). */
    public function test_planer_schreibt_in_den_kanal_des_containers(): void
    {
        $script = (string) file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertMatchesRegularExpression('/php artisan optimize --no-ansi\n(\s*#.*\n)+\s*if \[ "\$ROLE" = "scheduler" \]; then\n\s*exec 9>&2\n\s*export LOG_STDERR_STREAM=php:\/\/fd\/9\n/', $script);

        $this->assertSame('php://fd/9', $this->stream('php://fd/9'));
        foreach (['', 'php://fd/1', '/tmp/datei', 'php://fd/9 '] as $value) {
            $this->assertSame('php://stderr', $this->stream($value), "«{$value}» darf nicht gelten");
        }
    }

    private function stream(string $value): mixed
    {
        putenv("LOG_STDERR_STREAM={$value}");
        config(['logging.channels.stderr.handler_with.stream' => 'php://stderr']);
        try {
            (new AppServiceProvider($this->app))->register();
        } finally {
            putenv('LOG_STDERR_STREAM');
        }

        return config('logging.channels.stderr.handler_with.stream');
    }

    /** Datenbankfehler nennen im Protokoll weder SQL noch Werte (#810). */
    public function test_datenbankfehler_ohne_werte_im_protokoll(): void
    {
        Log::spy();

        report(new QueryException('sqlite', 'insert into users (name) values (?)', ['Anna Muster'], new PDOException('Anna Muster gibt es schon')));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $message === 'glossary.database_error'
            && $context['exception'] === QueryException::class
            && ! str_contains((string) json_encode($context), 'Muster') && ! str_contains((string) json_encode($context), 'insert'));
    }
}
