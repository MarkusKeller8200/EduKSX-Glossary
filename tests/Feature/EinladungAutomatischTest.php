<?php

namespace Tests\Feature;

use App\Mail\ConfirmRegistration;
use App\Mail\InvitationAccepted;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Organizations\OrganizationService;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Einladung und Registrierung mit der eingeladenen Adresse (#461). Seit der Datenschutzprüfung P9 (Auflage 44, Variante
 * «selbst annehmen») kein automatischer Beitritt mehr: Die Einladung bleibt offen und erscheint unter «Meine
 * Organisation», die Person nimmt sie selbst an.
 */
final class EinladungAutomatischTest extends TestCase
{
    private const FORM = [
        'first_name' => 'Nora', 'last_name' => 'Neu', 'email' => 'Neu@Schule.example',
        'password' => 'ein-langes-Test-Passwort-7', 'password_confirmation' => 'ein-langes-Test-Passwort-7',
        'datenschutz' => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['glossary.registration_open' => true, 'mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Mail::fake();
    }

    private function bestaetigen(string $email): void
    {
        $url = '';
        Mail::assertQueued(ConfirmRegistration::class, function (ConfirmRegistration $m) use (&$url, $email): bool {
            $url = $m->url;

            return $m->hasTo($email);
        });
        $this->get($url)->assertRedirect('/anmelden');
    }

    public function test_registrierung_mit_eingeladener_adresse_nimmt_selbst_an(): void
    {
        $admin = $this->userWithRoles([Role::USER], 'admin@schule.example');
        $organization = app(OrganizationService::class)->create($admin, 'Schule Muster');
        $this->actingAs($admin)->post('/organisation/einladungen', ['adressen' => 'neu@schule.example'])->assertRedirect();
        auth()->logout();
        $this->travel(5)->seconds();

        $this->post('/registrieren', self::FORM)->assertRedirect('/anmelden');
        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->assertNull(OrganizationMember::query()->where('user_id', $user->id)->first());   // erst nach Bestätigung

        $this->bestaetigen('neu@schule.example');
        // kein automatischer Beitritt (P9 Auflage 44): Einladung bleibt offen, Hinweis nennt sie
        $this->assertNull(OrganizationMember::query()->where('user_id', $user->id)->first());
        $this->assertSame(1, OrganizationInvitation::query()->count());
        $this->assertStringContainsString('Einladung in die Organisation «Schule Muster»', (string) session('status'));
        Mail::assertNotQueued(InvitationAccepted::class);

        // auch die Anmeldung nimmt nicht an; die Einladung steht unter «Meine Organisation»
        $this->app['auth']->forgetGuards();
        $this->post('/anmelden', ['email' => 'neu@schule.example', 'password' => self::FORM['password']])->assertRedirect();
        $this->assertNull(OrganizationMember::query()->where('user_id', $user->id)->first());
        $this->actingAs($user->fresh() ?? $user)->get('/organisation')->assertInertia(fn (Assert $p) => $p->where('meine_einladungen.0.organisation', 'Schule Muster'));

        $invitation = OrganizationInvitation::query()->firstOrFail();
        $this->post("/organisation/einladungen/{$invitation->id}/annehmen")->assertSessionHasNoErrors();
        $this->assertSame($organization->id, OrganizationMember::query()->where('user_id', $user->id)->value('organization_id'));
    }

    public function test_ohne_einladung_oder_andere_adresse_keine_mitgliedschaft(): void
    {
        $admin = $this->userWithRoles([Role::USER], 'admin@schule.example');
        app(OrganizationService::class)->create($admin, 'Schule Muster');
        $this->actingAs($admin)->post('/organisation/einladungen', ['adressen' => 'jemand@schule.example'])->assertRedirect();
        auth()->logout();

        $this->post('/registrieren', self::FORM)->assertRedirect('/anmelden');
        $this->bestaetigen('neu@schule.example');
        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->assertNull(OrganizationMember::query()->where('user_id', $user->id)->first());
        $this->assertSame(1, OrganizationInvitation::query()->count());
        Mail::assertNotQueued(InvitationAccepted::class);
    }

    public function test_beim_laden_der_organisation_nur_erledigte_einladungen_entfernt(): void
    {
        $admin = $this->userWithRoles([Role::USER], 'admin@schule.example', true);
        $organization = app(OrganizationService::class)->create($admin, 'Schule Muster');
        $this->actingAs($admin)->post('/organisation/einladungen', ['adressen' => 'spaet@schule.example, schon@schule.example, alt@schule.example'])->assertRedirect();
        $this->travel(5)->seconds();

        // Konto nach der Einladung angelegt und bestätigt: bleibt eingeladen, kein Beitritt (P9 Auflage 44)
        $spaet = $this->userWithRoles([Role::USER], 'spaet@schule.example');
        $spaet->forceFill(['email_verified_at' => now()])->save();
        // schon Mitglied dieser Organisation
        $schon = $this->userWithRoles([Role::USER], 'schon@schule.example');
        OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $schon->id, 'role' => 'member', 'status' => 'active']);

        $this->actingAs($admin->fresh())->get('/organisation')->assertOk();
        $this->assertNull(OrganizationMember::query()->where('user_id', $spaet->id)->first());
        // nur die Einladung des schon aufgenommenen Mitglieds entfällt
        $this->assertEqualsCanonicalizing(['spaet@schule.example', 'alt@schule.example'], OrganizationInvitation::query()->pluck('email')->all());
    }
}
