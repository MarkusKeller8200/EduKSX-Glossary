<?php

namespace Tests\Unit;

use App\Support\AppVersion;
use Tests\TestCase;

/** Stufe als Stempel hinter der Version (#649, Blueprint release.py build-info). */
class AppVersionStufeTest extends TestCase
{
    public function test_ohne_app_stufe_gilt_dev(): void
    {
        config(['glossary.stufe' => null, 'glossary.app_version' => null, 'glossary.commit' => null]);
        $this->assertSame('dev', AppVersion::stufe());

        config(['glossary.stufe' => 'unbekannt']);
        $this->assertSame('dev', AppVersion::stufe());
    }

    public function test_stufen_aus_dem_build(): void
    {
        foreach (['dev', 'beta', 'rc', 'stabil'] as $stufe) {
            config(['glossary.stufe' => strtoupper($stufe)]);
            $this->assertSame($stufe, AppVersion::stufe());
        }
    }

    public function test_bezeichnung_ohne_build_info_und_commit(): void
    {
        config([
            'glossary.version' => '0.21.0',
            'glossary.build' => null,
            'glossary.build_describe' => null,
            'glossary.stufe' => 'dev',
            'glossary.app_version' => '0.22.0-dev.57+20261210.1726',
            'glossary.commit' => 'e93c409abcdef',
        ]);
        $info = AppVersion::info();
        $this->assertSame('0.22.0-dev.57', $info['label']);
        $this->assertSame('dev', $info['stufe']);
        $this->assertSame('e93c409', $info['commit']);
    }

    public function test_ohne_app_version_wie_bisher(): void
    {
        config([
            'glossary.version' => '0.21.0',
            'glossary.build' => 'main-1a2b3c4',
            'glossary.build_describe' => null,
            'glossary.stufe' => 'stabil',
            'glossary.app_version' => null,
            'glossary.commit' => null,
        ]);
        $info = AppVersion::info();
        $this->assertSame('0.21.0', $info['label']);
        $this->assertSame('stabil', $info['stufe']);
        $this->assertSame('1a2b3c4', $info['commit']);
    }
}
