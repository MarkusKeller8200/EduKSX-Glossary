<?php

namespace App\Access\Sso;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Glossary\TwoFactor;
use App\Mail\SecurityNotice;
use App\Models\Organization;
use App\Models\User;
use App\Organizations\OrganizationService;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\AccountResolver;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ManagesIdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Federation\ProvisionsWithProfile;
use EduKSX\Core\Federation\RestsAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konten des Glossary für die Anmeldung über eduksx/core (#185) und für Sperren und Löschungen aus Ident (#187).
 * Bestehende Konten verknüpft nur die Person selbst. Ein neues Konto entsteht nur mit Rollen aus Ident und nur mit einer
 * Zuweisung dort ({@see NewAccount}).
 */
final class FederatedAccounts implements AccountResolver, ManagesIdentityLinks, ProvisionsWithProfile, RestsAccounts
{
    public function find(string $accountId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->find($accountId) : null;
    }

    public function findByLogin(string $login): ?User
    {
        return User::query()->where('email', Str::lower(trim($login)))->first();
    }

    public function isLocked(Authenticatable $account): bool
    {
        return ! self::user($account)->maySignIn();
    }

    /** Zweiter Faktor zum Verknüpfen: mit Verwaltungsrechten immer, sonst wenn die Person einen eingerichtet hat. */
    public function isPrivileged(Authenticatable $account): bool
    {
        $user = self::user($account);

        return $user->needsTwoFactor() || $user->hasTwoFactor();
    }

    public function verifyPassword(Authenticatable $account, #[\SensitiveParameter] string $password): bool
    {
        $user = self::user($account);

        // während einer Einschränkung der Bearbeitung entsteht keine neue Verknüpfung (gleiche Rechenzeit, gleicher Text)
        // Wer die Organisation als einzige Person verwaltet, regelt zuerst die Nachfolge (#186); wie alles hier ohne eigene
        // Meldung, sonst verriete die Antwort etwas über das Konto (Core-Auflage P7). Die Seite nennt den Fall allgemein.
        return Hash::check($password, $user->password) && $user->has_password && ! $user->is_processing_restricted
            && ! (request()->routeIs('eduksx.federation.link.confirm') && IdentLinkEffects::blocksLinking($user) !== null);
    }

    public function verifySecondFactor(Authenticatable $account, #[\SensitiveParameter] string $code): bool
    {
        $user = self::user($account);

        return $user->hasTwoFactor() && app(TwoFactor::class)->check($user, $code);
    }

    /** Kein neues Konto: Ohne Zuweisung in Ident entsteht kein Datensatz (KONZEPT-ANMELDUNG §4). */
    public function provision(Identity $identity): ?Authenticatable
    {
        return null;
    }

    public function provisionWithProfile(Identity $identity, #[\SensitiveParameter] array $profile, ModuleAssignment $assignment): ?Authenticatable
    {
        if (NewAccount::possible($profile, $assignment)) {
            return NewAccount::create($profile);
        }
        // Eben noch möglich ({@see IdentLogin::complete()}) oder schon verknüpft: Eine andere Anmeldung war schneller. Zum
        // Verknüpfen führt nur eine neue Anmeldung bei Ident (Auflage 113).
        if (! $identity->freshFactor || IdentityLinks::accountFor($identity) !== null) {
            throw new AccountRaced;
        }

        return null;
    }

    public function login(Request $request, Authenticatable $account, Identity $identity): Response
    {
        $user = self::user($account);
        // eben mit Passwort und, falls eingerichtet, zweitem Faktor verknüpft: der Code wird nicht nochmals verlangt
        $confirmed = $request->routeIs('eduksx.federation.link.confirm');
        if ($confirmed) {
            SecurityNotice::sendTo($user, SecurityNotice::IDENT_LINKED);
        }
        $roles = IdentRoles::enabled();
        // mit Rollen aus Ident gilt der dort belegte zweite Faktor (MX4); wer hier schon angemeldet ist, hat den eigenen gezeigt
        $proven = $confirmed || ($roles && ($identity->providerFactor || Auth::id() === $user->id));
        if ($user->hasTwoFactor() && ! $proven) {
            $request->session()->put('login.id', $user->id);
            IdentLogin::awaitSecondFactor($request);

            return redirect('/anmelden/code');
        }
        Auth::login($user);
        if ($user->hasTwoFactor() && ! $roles) {
            StepUp::confirmed($request);
        }
        $user->forceFill(['last_login_on' => today(), 'inactivity_notice_sent_at' => null])->save();   // nur das Datum (Löschfristen, #39, #42)

        if ($confirmed && $roles) {
            // Zum Bestätigen lag kein Token vor: einmal zurück zu Ident, wo die Sitzung offen ist, damit dessen Rollen gelten
            return redirect()->route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]);
        }

        if ($user->wasRecentlyCreated) {
            // die Kenntnisnahme der Datenschutzerklärung verlangt die Middleware beim nächsten Aufruf (#42)
            SecurityNotice::sendTo($user, SecurityNotice::IDENT_CREATED);
            $invitation = $request->session()->get('status');   // Hinweis auf eine Einladung, gesetzt beim Anmelden

            return redirect('/konto')->with('status', trim(NewAccount::WELCOME.' '.(is_string($invitation) ? $invitation : '')));
        }

        return redirect()->intended(! $roles && $user->needsTwoFactor() ? '/admin' : '/');
    }

    public function lock(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user === null) {
            return;
        }
        try {
            app(AccountManager::class)->blockByIdent($user);
        } catch (AccessDenied) {
            $this->hold($user, IdentHeld::LOCK);
        }
    }

    public function delete(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user === null) {
            return;
        }
        if ($user->is_processing_restricted && RestingAccounts::rests($user) && IdentReconciliation::isResting($accountId)) {
            // Ende der Frist: Die eingeschränkte Bearbeitung hält sie nur an, ohne Sperre und ohne Meldung an den Betrieb
            throw new RuntimeException('Eingeschränkte Bearbeitung: Das ruhende Konto bleibt.');
        }
        try {
            app(AccountManager::class)->delete(null, $user, 'source');
        } catch (AccessDenied) {
            $this->hold($user, IdentHeld::DELETE);
        }
    }

    /**
     * Die Person gehört nicht mehr zu dieser Schule (R5, GR8): überall abmelden; ein Konto aus Ident ruht. Welche Schule das Konto
     * bisher nutzte, weiss das Glossary nicht. Arbeitet die Person an einer anderen, holt die nächste Anmeldung das Konto
     * zurück. Eine Meldung zu einer Schule, die das Glossary nicht führt, bewirkt nichts.
     *
     * Ohne Rollen aus Ident enden nur die Sitzungen: Keine Anmeldung nennt dann eine Zuweisung, die Frist liesse sich nicht aufheben.
     */
    public function removeMembership(string $accountId, string $organizationId): void
    {
        $user = $this->find($accountId);
        if ($user === null) {
            return;
        }
        if (! IdentRoles::enabled()) {
            app(AccountManager::class)->endSessions($user);
        } elseif (Organization::query()->where('platform_id', strtolower($organizationId))->exists()) {
            RestingAccounts::end($user);
        }
    }

    public function removeOrganization(string $organizationId): void
    {
        $local = Organization::query()->where('platform_id', strtolower($organizationId))->value('id');
        app(OrganizationService::class)->removeIdent($organizationId);
        if (is_string($local) && IdentTransitions::installed()) {
            IdentTransitions::release($local);
        }
    }

    /**
     * Der Abgleich (#820) fragt je Konto ohne Schule, weil das Glossary sie nicht speichert (KONZEPT-ROLLEN §8j GR6). Diese und die
     * nächste Methode ruft der Core dann nicht auf. Vermerke je Schule darf es hier nie geben: Sie hielten die Schule beim Konto fest.
     */
    public function memberships(array $accountIds): array
    {
        return [];
    }

    /** In einer von Ident geführten Organisation gibt es keine eigenen Zuweisungen (MX9). */
    public function hasLocalAssignment(string $accountId, string $organizationId): bool
    {
        return false;
    }

    public function createdFromIdent(array $accountIds): array
    {
        return array_values(User::query()->whereIn('id', array_filter($accountIds, Str::isUuid(...)))->where('is_from_ident', true)->pluck('id')->map(strval(...))->all());
    }

    /** Austritt, den der Abgleich findet: wie eine Meldung von Ident (GR8). Ein inzwischen übernommenes Konto bleibt, wie es ist. */
    public function rest(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user !== null && $user->is_from_ident) {
            RestingAccounts::end($user);
        }
    }

    /** Vor jeder Anmeldung mit gültiger Zuweisung (Schule, die das Glossary führt, oder Plattform) und wenn Ident wieder `active` meldet. */
    public function wake(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user !== null) {
            RestingAccounts::resume($user);
        }
    }

    /**
     * Das Konto gibt es in Ident nicht mehr: Alle Sitzungen enden; die Anmeldung verhindert danach der Vermerk des Core
     * ({@see User::maySignIn()}). Das letzte Konto der Verwaltung bleibt wie bei einer gemeldeten Sperre zugänglich: Der Fehler
     * verhindert den Vermerk, und der Betrieb sieht das Konto, bis eine andere Person verwaltet.
     */
    public function suspend(string $accountId, ?string $organizationId): void
    {
        $user = $this->find($accountId);
        if ($user === null) {
            return;
        }
        if (app(AccountManager::class)->isLastAdministrator($user)) {
            $this->hold($user, IdentHeld::RUN);
        }
        app(AccountManager::class)->endSessions($user);
    }

    /** Nichts zu tun: Der Vermerk steht nur im Core, Sperren des Glossary und das Ruhen bleiben. */
    public function release(string $accountId, ?string $organizationId): void {}

    /**
     * Eine Schutzregel hält die Meldung zurück. Der Fehler sorgt dafür, dass Ident bzw. der nächste Abgleich es erneut versucht;
     * er rollt die laufende Transaktion zurück, darum folgt der Vermerk erst nach der Antwort.
     */
    private function hold(User $user, string $kind): never
    {
        $id = (string) $user->id;
        app()->terminating(fn () => IdentHeld::report($id, $kind));

        throw new RuntimeException('Schutzregel hält die Meldung von Ident zurück.');
    }

    /** Ohne eigenes Passwort bliebe keine Anmeldung, die das Glossary selbst bestätigen kann (Core #453, VK5). */
    public function hasOtherLogin(Authenticatable $account, string $provider): bool
    {
        return self::user($account)->has_password;
    }

    public function mayManageLinks(Authenticatable $manager, Authenticatable $account): bool
    {
        return AccountManager::mayManage(self::user($manager), self::user($account));
    }

    /**
     * Sitzungen über Ident beendet der Core mit einer Marke (`FederatedSessions`), «Angemeldet bleiben» gibt es dort nicht.
     * Ist das ausgeschaltet, lassen sich die Sitzungen nicht unterscheiden: Dann enden alle des Kontos.
     */
    public function endingLink(string $accountId, string $provider): void
    {
        $user = FederatedSessions::enabled() ? null : $this->find($accountId);
        if ($user !== null) {
            app(AccountManager::class)->endSessions($user);
        }
    }

    public function linkChanged(Authenticatable $account, string $provider, string $change): void
    {
        SecurityNotice::sendTo(self::user($account), $change === 'released' ? SecurityNotice::IDENT_RELEASED : SecurityNotice::IDENT_UNLINKED_BY_ADMIN);
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new LogicException('Kein Konto des Glossary.');
    }
}
