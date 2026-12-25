<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Schalter der Umgebung verstehen `off` und `no` als aus (#891, EduKSX-Core #512); Unlesbares gilt als ein. */
final class UmgebungsschalterTest extends TestCase
{
    private const SWITCHES = [
        'EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION' => ['eduksx', 'access_state.local_production'],
        'EDUKSX_MAIL_SMTP_PRIVATE_HOSTS' => ['eduksx', 'mail.smtp_private_hosts'],
        'GLOSSARY_REGISTRATION_OPEN' => ['glossary', 'registration_open'],
        'GLOSSARY_STATISTIK' => ['glossary', 'usage_enabled'],
    ];

    public function test_schalter(): void
    {
        foreach (self::SWITCHES as $name => [$file, $key]) {
            $before = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            try {
                foreach (['off' => false, 'no' => false, '0' => false, '' => false, 'false' => false, 'on' => true, 'true' => true, '1' => true, 'ja' => true] as $value => $expected) {
                    $_ENV[$name] = $_SERVER[$name] = (string) $value;
                    $this->assertSame($expected, data_get(require config_path("{$file}.php"), $key), "{$name}={$value}");
                }
            } finally {
                [$_ENV[$name], $_SERVER[$name]] = $before;
                if ($before[0] === null) {
                    unset($_ENV[$name]);
                }
                if ($before[1] === null) {
                    unset($_SERVER[$name]);
                }
            }
        }
    }
}
