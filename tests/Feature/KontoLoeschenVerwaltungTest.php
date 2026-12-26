<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\ProcessingRestriction;
use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Konten durch die Verwaltung löschen, mit Frist und Wiederherstellung (#626). */
final class KontoLoeschenVerwaltungTest extends TestCase
{
    public function test_vormerken_sperrt_sofort_und_loescht_nach_der_frist(): void
    {
        $admin = $this->admin();
        $user = $this->userWithRoles([Role::USER], 'konto@example.org');
        $this->actingAs($admin);

        $this->post("/admin/benutzer/{$user->id}/loeschen")->assertRedirect()->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertFalse($user->isActive());
        $this->assertNotNull($user->deletion_scheduled_at);
        $this->assertSame($admin->id, $user->deletion_scheduled_by_id);
        $this->assertDatabaseHas('security_events', ['action' => 'account.deletion_scheduled', 'target_id' => $user->id, 'result' => 'ok']);

        // Liste und Detail zeigen den Tag der endgültigen Löschung
        $due = now()->addDays(30)->toDateString();
        $this->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p
            ->where('benutzer', fn ($rows): bool => collect($rows)->contains(fn ($r): bool => $r['email'] === 'konto@example.org' && $r['loeschen_am'] === $due)));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p
            ->where('benutzer.loeschen_am', $due)
            ->where('benutzer.darf_wiederherstellen', false));

        // Entsperren geht erst nach dem Wiederherstellen
        $this->post("/admin/benutzer/{$user->id}/entsperren", ['code' => Totp::code(self::TOTP_SECRET)])->assertSessionHasErrors('konto');
        $this->assertFalse($user->refresh()->isActive());

        // vor der Frist bleibt das Konto
        $this->travel(29)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull(User::query()->find($user->id));

        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNull(User::query()->find($user->id));
        $deleted = $this->securityEvents('account.deleted');
        $this->assertCount(1, $deleted);
        $this->assertSame('ok', $deleted[0]->result);
        // Löschung: das Konto steht danach weder als Ziel noch als Akteur im Sicherheitsprotokoll
        $this->assertDatabaseMissing('security_events', ['target_id' => $user->id]);
        $this->assertDatabaseMissing('security_events', ['actor_id' => $user->id]);
        // und lässt sich aus der Referenz nicht nachrechnen: ohne Kennung kein Salz (#778); die Kette bleibt gültig
        $this->assertSame(0, DB::table('security_events')->whereNull('target_id')->whereNotNull('target_salt')->count());
        $this->assertSame(0, DB::table('security_events')->whereNull('actor_id')->whereNotNull('actor_salt')->count());
        $this->assertNotNull(DB::table('security_events')->whereNotNull('actor_id')->value('actor_salt'));
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    /** Wer verlangt, dass seine Daten bleiben (DB-Standard B13), verliert sie nicht mit dem Ablauf der Frist. */
    public function test_eingeschraenkte_bearbeitung_haelt_die_loeschung_auf(): void
    {
        $admin = $this->userWithRoles([Role::ADMIN], 'durch@example.org');
        $user = $this->userWithRoles([Role::USER], 'konto@example.org');
        $accounts = app(AccountManager::class);
        $accounts->scheduleDeletion(null, $user);
        app(ProcessingRestriction::class)->restrict($user, 'DS-2026-001', now()->addDays(80)->toDateString(), $admin);
        $this->travel(40)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull(User::query()->find($user->id));

        app(ProcessingRestriction::class)->lift($user->fresh(), $admin);
        $this->travel(29)->days();   // Nachfrist von 30 Tagen (#872)
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull(User::query()->find($user->id));
        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNull(User::query()->find($user->id));
    }

    /** Einträge von vor dem Umstieg haben kein Salz: Beim Löschen des Kontos bleibt nur die leere Hülle (#778). */
    public function test_aeltere_eintraege_ohne_salz_werden_beim_loeschen_geleert(): void
    {
        $user = $this->userWithRoles([Role::USER], 'konto@example.org');
        $id = SecurityLog::step('account.blocked', target: ['type' => 'account', 'id' => (string) $user->id], result: 'ok');
        $row = DB::table('security_events')->where('event_id', $id)->first();
        $this->assertNotNull($row);
        DB::table('security_events')->where('event_id', $id)->update(['target_salt' => null, 'target_ref' => hash('sha256', $id.'|'.$user->id)]);

        $user->delete();

        $after = DB::table('security_events')->where('id', $row->id)->first();
        $this->assertNotNull($after?->erased_at);
        $this->assertNull($after->target_ref);
        $this->assertNull($after->action);
    }

    public function test_wiederherstellen_nur_durch_super_admins(): void
    {
        $user = $this->userWithRoles([Role::USER], 'konto@example.org');
        $this->actingAs($this->admin());
        $this->post("/admin/benutzer/{$user->id}/loeschen")->assertRedirect();

        $this->post("/admin/benutzer/{$user->id}/wiederherstellen")->assertSessionHasErrors('konto');
        $this->assertNotNull($user->refresh()->deletion_scheduled_at);
        $this->assertDatabaseHas('security_events', ['action' => 'account.deletion_restored', 'target_id' => $user->id, 'result' => 'denied']);

        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->post("/admin/benutzer/{$user->id}/wiederherstellen")->assertRedirect()->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertNull($user->deletion_scheduled_at);
        $this->assertFalse($user->isActive());   // bleibt gesperrt

        $this->post("/admin/benutzer/{$user->id}/entsperren", ['code' => Totp::code(self::TOTP_SECRET)])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isActive());

        // nach dem Wiederherstellen löscht die Frist nichts mehr
        $this->travel(40)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull(User::query()->find($user->id));
    }

    public function test_schutzregeln_und_frist_aus_den_einstellungen(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        // eigenes Konto nicht über die Verwaltung; Developer nur durch Developer
        $this->post("/admin/benutzer/{$admin->id}/loeschen")->assertSessionHasErrors('konto');
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $this->post("/admin/benutzer/{$dev->id}/loeschen")->assertSessionHasErrors('konto');
        $this->assertNull($dev->refresh()->deletion_scheduled_at);

        // Moderation darf keine Konten löschen
        $user = $this->userWithRoles([Role::USER], 'konto@example.org');
        $this->actingAs($this->userWithRoles([Role::MODERATOR], 'mod@example.org'));
        $this->post("/admin/benutzer/{$user->id}/loeschen")->assertForbidden();

        // Serverbefehl mit kürzerer Frist
        config(['glossary.retention.account_deletion_days' => 7]);
        $this->artisan('glossary:konto-loeschen', ['konto' => 'konto@example.org'])->assertSuccessful();
        $this->assertNull($user->refresh()->deletion_scheduled_by_id);
        $this->travel(8)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNull(User::query()->find($user->id));
    }
}
