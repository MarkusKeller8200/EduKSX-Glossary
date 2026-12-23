<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Spec\Schemas;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Plattform: Steckbrief und /health (#189), Empfang der Ereignisse von Ident (#187; Wirkung: IdentEreignisseTest). */
final class PlattformTest extends TestCase
{
    use SendsPlatformEvents;

    private const PLATTFORM_ID = '0193a1b2-0000-7000-8000-00000000b001';

    public function test_steckbrief_nach_schema(): void
    {
        $response = $this->get('/.well-known/eduksx-module.json');

        $response->assertOk();
        $this->assertSame([], Schemas::errors('module-manifest', json_decode((string) $response->getContent())));
        $response->assertJson([
            'module' => 'glossary',
            'name' => 'EduKSX-Glossary',
            'version' => config('glossary.version'),
            'operation_mode' => 'central',
            'events_consumed' => ['ident.membership.removed', 'ident.organization.deleted', 'ident.user.deleted', 'ident.user.disabled'],
            'urls' => ['up' => '/up', 'health' => '/health', 'openapi' => '/api/openapi.json', 'docs' => '/api/docs'],
            'data_license' => 'CC-BY-4.0',
        ]);
    }

    public function test_health_und_up(): void
    {
        $response = $this->get('/health');

        $response->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('module', 'glossary')
            ->assertJsonPath('checks.database.status', 'ok')->assertJsonPath('checks.migrations.status', 'ok');
        $this->assertSame([], Schemas::errors('health', json_decode((string) $response->getContent())));
        $this->get('/up')->assertOk();
    }

    public function test_health_meldet_ausstehende_migration_mit_503(): void
    {
        DB::table('migrations')->where('migration', '2026_11_14_000100_ereignisse_von_ident')->delete();

        $this->get('/health')->assertStatus(503)->assertJsonPath('checks.migrations.status', 'fail');
    }

    public function test_unbekannte_person_gilt_als_verarbeitet(): void
    {
        $this->postPlatformEvent('ident.user.deleted', ['user_id' => self::PLATTFORM_ID, 'subject' => 'unbekannt'])->assertNoContent();

        $this->assertDatabaseHas('received_events', ['type' => 'ident.user.deleted']);
    }

    public function test_unsignierte_und_veraltete_ereignisse_werden_abgewiesen(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $data = ['user_id' => self::PLATTFORM_ID, 'subject' => '99'];

        $this->postRawPlatformEvent('{"specversion":"1.0"}', key: '')->assertStatus(401)->assertHeader('Content-Type', 'application/problem+json');
        $this->postPlatformEvent('ident.user.deleted', $data, time: time() - 301)->assertStatus(401);
        $this->postPlatformEvent('ident.user.deleted', $data, key: 'falscher-schluessel-0123456789abcdef0')->assertStatus(401);

        $this->assertNotNull(User::query()->find($user->id));
    }

    /** #717: Absender ausserhalb von EDUKSX_EVENTS_SOURCES werden abgewiesen (Core 0.8.0 und ab 0.9.0). */
    public function test_fremder_absender_wird_abgewiesen(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        config(['eduksx.events.sources' => ['https://ident.eduksx.ch']]);

        $this->postPlatformEvent('ident.user.deleted', ['user_id' => self::PLATTFORM_ID, 'subject' => '77'])->assertForbidden();

        $this->assertNotNull(User::query()->find($user->id));
    }
}
