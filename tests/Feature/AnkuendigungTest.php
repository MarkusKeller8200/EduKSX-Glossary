<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Banner zur Ankündigung einer Wartung (#907). */
class AnkuendigungTest extends TestCase
{
    private const WERTE = [
        'announcement.enabled' => true,
        'announcement.text' => 'Am Sonntag ist das Glossary nicht erreichbar.',
        'announcement.from' => '2026-12-25T12:00',
        'announcement.until' => '2026-12-27T05:00',
    ];

    private function banner(?string $text): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $text === null
            ? $p->where('ankuendigung', null)
            : $p->where('ankuendigung.text', $text)->where('ankuendigung.bis', '2026-12-27T05:00:00+01:00'));
    }

    public function test_ab_werk_kein_banner(): void
    {
        $this->banner(null);
    }

    public function test_banner_nur_zwischen_beginn_und_ende(): void
    {
        Carbon::setTestNow('2026-12-25 11:59');
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), self::WERTE);
        $this->banner(null);

        Carbon::setTestNow('2026-12-25 12:00');
        $this->banner(self::WERTE['announcement.text']);
        Carbon::setTestNow('2026-12-27 04:59');
        $this->banner(self::WERTE['announcement.text']);
        Carbon::setTestNow('2026-12-27 05:00');
        $this->banner(null);
    }

    public function test_ohne_beginn_sofort_und_ausgeschaltet_nie(): void
    {
        Carbon::setTestNow('2026-12-25 08:00');
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        Settings::set($dev, ['announcement.from' => ''] + self::WERTE);
        $this->banner(self::WERTE['announcement.text']);

        Settings::set($dev, ['announcement.enabled' => false]);
        $this->banner(null);
    }

    public function test_unvollstaendige_angaben_abgewiesen(): void
    {
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        foreach ([
            ['announcement.text' => ''],
            ['announcement.until' => ''],
            ['announcement.until' => '2026-12-25T12:00'],
            ['announcement.until' => '2027-02-31T12:00'],
            ['announcement.until' => 'morgen'],
        ] as $falsch) {
            $this->put('/admin/einstellungen', ['werte' => $falsch + self::WERTE])->assertSessionHasErrors('werte');
        }
        $this->assertFalse(Settings::bool('announcement.enabled'));

        $this->put('/admin/einstellungen', ['werte' => self::WERTE])->assertSessionHasNoErrors();
        $this->assertTrue(Settings::bool('announcement.enabled'));
    }
}
