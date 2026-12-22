<?php

namespace Tests;

use App\Models\User;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Schaltet die Anbindung an EduKSX-Ident ein, wie auf einem Server über die Umgebung (#185): Core hängt Routen und
 * Empfänger der Ereignisse schon beim Start an, darum vor dem Start der Anwendung.
 */
trait WithIdent
{
    /** @var array<string, string> */
    private const IDENT_ENVIRONMENT = [
        'EDUKSX_IDENT_ISSUER' => FakeIdent::ISSUER,
        'EDUKSX_IDENT_CLIENT_ID' => 'fake-client-1',
        'EDUKSX_FEDERATION_IDENT_SECRET' => 'fake-secret-0001',
    ];

    protected FakeIdent $ident;

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return self::IDENT_ENVIRONMENT;
    }

    protected function setUp(): void
    {
        foreach ($this->identEnvironment() as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        // Laravel merkt sich, was ein früherer Test aus `.env` geladen hat, und überschriebe die Werte sonst damit
        Env::enablePutenv();
        parent::setUp();

        $provider = config('eduksx.federation.providers.ident');
        $this->ident = FakeIdent::install('glossary');
        config(['eduksx.federation.providers.ident' => $provider]);   // Einrichtung des Glossary statt der des Test-Anbieters
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (array_keys($this->identEnvironment()) as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
        Env::enablePutenv();
        putenv('EDUKSX_FEDERATION_IDENT_SECRET');
    }

    protected function linkIdent(User $user, string $subject = 'fake-sub-0001', string $issuer = FakeIdent::ISSUER): string
    {
        $id = (string) Str::uuid7();
        DB::table(Federation::TABLE)->insert(['id' => $id, 'issuer' => $issuer, 'subject' => $subject, 'account_id' => (string) $user->id, 'linked_at' => now()]);

        return $id;
    }
}
