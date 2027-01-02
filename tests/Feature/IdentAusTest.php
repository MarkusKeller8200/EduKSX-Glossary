<?php

namespace Tests\Feature;

use App\Models\Role;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Ohne Einrichtung bleibt die Anbindung an EduKSX-Ident aus (#202). */
final class IdentAusTest extends TestCase
{
    use SendsPlatformEvents;

    public function test_kein_knopf_und_keine_route(): void
    {
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('ident', false));
        $this->get('/anmelden/extern/ident')->assertNotFound();
        $this->actingAs($this->userWithRoles([Role::USER], 'lea@schule.example'))
            ->post('/konto/anmeldedienste/ident', ['password' => 'egal'])->assertNotFound();
    }

    /** P27 Auflage 141 */
    public function test_bestehende_verknuepfung_laesst_sich_loesen(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $id = (string) Str::uuid7();
        DB::table(Federation::TABLE)->insert(['id' => $id, 'issuer' => 'https://ident.eduksx.example', 'subject' => '4711', 'account_id' => $user->id, 'linked_at' => now()]);
        $this->actingAs($user);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.verknuepfungen.0.aktuell', false));

        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => 'falsch'])->assertSessionHasErrors('ident');
        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => 'ein-langes-Test-Passwort-1'])->assertRedirect('/anmelden')->assertSessionHas('status')->assertSessionHas('inertia.clear_history', true);

        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertCount(1, $this->securityEvents('identity.unlinked'));
    }

    /** Mit bestehenden Verknüpfungen gingen Sperren sonst still verloren (P20 Auflage 101). */
    public function test_ereignisse_werden_mit_verknuepfungen_abgewiesen(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        DB::table(Federation::TABLE)->insert(['id' => (string) Str::uuid7(), 'issuer' => 'https://ident.eduksx.example', 'subject' => '4711', 'account_id' => $user->id, 'linked_at' => now()]);

        $this->postPlatformEvent('ident.user.disabled', ['user_id' => (string) Str::uuid7(), 'subject' => '4711'])->assertStatus(500);
        $this->assertDatabaseMissing('received_events', ['type' => 'ident.user.disabled']);

        DB::table(Federation::TABLE)->delete();
        $this->postPlatformEvent('ident.user.disabled', ['user_id' => (string) Str::uuid7(), 'subject' => '4711'])->assertNoContent();
    }
}
