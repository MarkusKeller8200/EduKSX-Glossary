<?php

namespace App\Http\Middleware;

use App\Access\RoleDisplay;
use App\Access\RoleRequests;
use App\Access\Sso\IdentOrganizations;
use App\Access\Sso\IdentRoles;
use App\Models\User;
use App\Support\Announcement;
use App\Support\AppVersion;
use App\Support\DeveloperMode;
use App\Support\Manual;
use App\Support\Palette;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email']),
                // zufällige Kennung der Sitzung: Ändert sie sich, verwirft der Browser seinen Verlauf (#973, resources/js/lib/verlauf.ts)
                'sitzung' => $user !== null ? self::sessionMark($request, $user) : null,
                // Rechte für die Anzeige (Knöpfe, Navigation); geprüft wird immer serverseitig (#36)
                'can' => $user !== null ? array_fill_keys($user->permissions(), true) : (object) [],
                // Bezeichnung der höchsten Rolle für die Kopfzeile, mit dem Rollenmodell des Core die wirksame (#838)
                'rolle' => $user !== null ? RoleDisplay::highest($user) : 'Gast',
                // einmal nach der Anmeldung fragen, ob News erwünscht sind (#169)
                'newsFrage' => $user !== null && $user->isActive() && $user->news_answered_at === null,
            ],
            // Warum fehlen Rechte? `linked` oder `renew` (#186, MX5); null: nichts zu sagen
            'identHinweis' => $user !== null ? IdentRoles::hint($request) : null,
            // Organisation, für die diese Sitzung über Ident gilt (#186, OA9); null ohne
            'identOrganisation' => $user !== null ? IdentOrganizations::ofSession($user)?->name : null,
            // Hinweis «Als Moderator/in bewerben» genau einmal (#460); erst beim Anzeigen als gesehen vermerkt
            'moderatorHinweis' => fn (): ?array => $user !== null && app(RoleRequests::class)->consumeNotice($user)
                ? ['fehlt' => app(RoleRequests::class)->missing($user)]
                : null,
            // Banner zur Ankündigung einer Wartung (#907), von Hand eingeschaltet; null = keiner
            'ankuendigung' => fn (): ?array => Announcement::current(),
            'appVersion' => AppVersion::info(),
            // Entwicklermodus (#884): nur auf dev und test und nur mit dem Recht «system.develop»
            'entwicklermodus' => DeveloperMode::allowed($user),
            // Kapitel der Anleitung zur aktuellen Seite (#671), für die Hilfe-Schaltfläche
            'hilfeKapitel' => fn (): ?string => (new Manual)->chapterFor($request->route()?->getName()),
            'links' => [
                // einstellbar (#106); leer = Link ausblenden
                'githubRepo' => Settings::string('links.github_repo') ?: null,
                'pages' => Settings::string('links.pages_url') ?: null,
                'sponsor' => Settings::string('links.sponsor_url') ?: null,
                // Quellcode der laufenden Version, immer sichtbar (AGPL-3.0 §13, #336)
                'quellcode' => AppVersion::sourceUrl(),
            ],
            // Farben der Kategorien und Herkunft je Label (#77), für die farbigen Tags
            'farben' => fn (): array => Palette::listColors(),
            'labelInfo' => fn (): array => Palette::listInfo(),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }

    /** Je Sitzung und Konto verschieden, ohne Bezug zur Person oder zur Kennung des Cookies. */
    private static function sessionMark(Request $request, User $user): string
    {
        $secret = (string) $request->session()->remember('verlauf_kennung', fn (): string => Str::random(32));

        return substr(hash_hmac('sha256', (string) $user->id, $secret), 0, 32);
    }
}
