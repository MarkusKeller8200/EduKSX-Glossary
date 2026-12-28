<?php

namespace App\Access\Sso;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\EmergencyUsers;
use App\Glossary\TwoFactor;
use App\Mail\SecurityNotice;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Organizations\OrganizationService;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\AccountResolver;
use EduKSX\Core\Federation\EmergencyAccounts;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ManagesIdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Federation\OffersAccount;
use EduKSX\Core\Federation\RedirectsLinks;
use EduKSX\Core\Federation\RestsAccounts;
use EduKSX\Core\Federation\RetiresAccounts;
use EduKSX\Core\Service\ReportsModuleAccess;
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
 * Rolle an einer Schule, die das Glossary führt ({@see NewAccount}).
 */
final class FederatedAccounts implements AccountResolver, EmergencyAccounts, ManagesIdentityLinks, OffersAccount, RedirectsLinks, ReportsModuleAccess, RestsAccounts, RetiresAccounts
{
    /** Nachricht für das Lösen in {@see self::noticeOnUnlink()} */
    private static ?string $unlinkNotice = null;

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
        return ! self::user($account)->maySignIn() || AccountManager::mustUseLink(self::user($account));   // zweiter Faktor zurückgesetzt (#894)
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
        // von der Benutzerverwaltung freigegeben (#836): Die Adresse darf nur noch am bisherigen Konto stehen
        $replaced = IdentityLinks::replacedAccount($identity);
        if (NewAccount::possible($profile, $replaced)) {
            if ($replaced !== null) {
                $this->retireAccount($replaced);   // schon jetzt, damit die Adresse frei ist; prüft auch, was sich seit dem Entscheid geändert hat
            }

            return NewAccount::create($profile);
        }
        if (IdentityLinks::accountFor($identity) !== null) {
            throw FederationFailed::because('account_not_saved');   // eine andere Anmeldung war schneller, die nächste gelingt
        }
        if (! NewAccount::hasEmail($profile)) {
            // Ohne bestätigte Adresse entsteht kein Konto (FA8, strengere Regel je Modul); die gelieferten Angaben sind damit verworfen
            request()->attributes->set(NewAccount::NO_EMAIL, true);

            throw FederationFailed::because(NewAccount::NO_EMAIL_REASON);
        }
        // vergebene Adresse: IdentLinkFailure verlangt vor dem Verknüpfen eine neue Anmeldung bei Ident (Auflage 113)
        request()->attributes->set(NewAccount::LINK, true);

        return null;
    }

    /** Hinweisseite vor dem Anlegen (GR6, #826); null, wenn kein Konto entstehen darf. Eine Rolle an der Schule prüft der Core. */
    public function accountNotice(Identity $identity, ModuleAssignment $assignment): ?AccountNotice
    {
        return IdentRoles::enabled() && IdentOrganizations::served($identity->organizationId) !== null ? NewAccount::notice() : null;
    }

    /** Übernommene Angaben für die Seite nach dem Anlegen, aus dem Konto gelesen. */
    public function accountProfile(Authenticatable $account): array
    {
        $user = self::user($account);

        return ['given_name' => $user->first_name ?: null, 'family_name' => $user->last_name ?: null, 'email' => $user->email];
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
            // zuerst zeigt der Core die übernommenen Angaben, danach verlangt die Middleware die Kenntnisnahme der Datenschutzerklärung (#42)
            SecurityNotice::sendTo($user, SecurityNotice::IDENT_CREATED);

            return redirect('/konto');
        }

        return redirect()->intended(! $roles && $user->mayAdministrate() ? '/admin' : '/');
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
        if ($user->is_processing_restricted && RestingAccounts::rests($user) && IdentReconciliation::isResting($accountId) && RestingAccounts::until($user)?->isPast() === true) {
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
            // auch der Abgleich weckt so; nur eine Anmeldung belegt, dass Ident die Person nicht mehr sperrt
            RestingAccounts::resume($user, request()->routeIs('eduksx.federation.*'));
        }
    }

    public function wakeResting(array $accountIds, CarbonImmutable $before): array
    {
        return RestingAccounts::wake($accountIds, $before);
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

    /**
     * Ohne eigenes Passwort bliebe keine Anmeldung, die das Glossary selbst bestätigen kann (Core #453, VK5). Ob die Verwaltung anstelle der
     * Person bestätigen darf, fragt zusätzlich {@see signsInElsewhere()}.
     */
    public function hasOtherLogin(Authenticatable $account, string $provider): bool
    {
        return self::user($account)->has_password;
    }

    /**
     * Eigenes Anmeldemittel ausser dem Passwort (VK4 f, #858): ein verknüpfter Dienst, den das Glossary zurzeit anbietet. Dann bestätigt nur
     * die Person selbst; die blosse Angabe, es gehe nicht mehr, genügt nicht.
     */
    public static function signsInElsewhere(User $user): bool
    {
        return app(MicrosoftLogin::class)->enabled() && $user->identities()->where('provider', 'microsoft')->exists();
    }

    /**
     * Das neue Konto entsteht (#836); der Core ruft das nach dem Anlegen nochmals auf. Lässt sich das bisherige inzwischen nicht mehr ersetzen, entsteht keines; der Eintrag dazu
     * folgt nach der Antwort, weil der Fehler die Transaktion zurückrollt.
     */
    public function retireAccount(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user === null) {
            return;
        }
        try {
            app(AccountManager::class)->replace($user);
        } catch (AccessDenied $e) {
            $id = (string) $user->id;
            app()->terminating(fn () => Audit::log(null, User::query()->find($id), 'account.deletion_scheduled', ['reason' => $e->getMessage()], 'denied', IdentLogin::LABEL));

            throw FederationFailed::because('account_locked');
        }
    }

    /**
     * Anderes Konto anstelle des bisherigen (VK4 d). «Selbe Organisation» heisst (VK4 e, #858): Das Zielkonto ist hier Mitglied genau der
     * Organisation, für die beide Personen der Verwaltung in ihrer Sitzung über Ident handeln und die das Token der bestätigenden Anmeldung
     * nennt. Ohne diese Angaben ist der Weg zu. Ein nie benutztes Konto kommt nicht in Frage: Dessen Passwort kennt, wer es angelegt hat.
     */
    public function mayRedirectLink(Authenticatable $previous, Authenticatable $target): bool
    {
        $target = self::user($target);
        if (! $target->maySignIn() || $target->last_login_on === null || $target->is_processing_restricted || $target->deletion_scheduled_at !== null || IdentLinkEffects::blocksLinking($target) !== null) {
            return false;
        }
        $member = OrganizationMember::query()->with('organization')->where('user_id', $target->id)->first();

        return $member !== null && $member->isActive() && IdentOrganizations::actsFor($member->organization, $target)
            && ! IdentLogin::releasedBefore(self::user($previous), $target, $member->created_at);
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

    /** Freigegeben, von der Benutzerverwaltung gelöst oder, ohne angemeldete Person, vom Abgleich nach der Frist (GR8, VK14 d). */
    /**
     * Nachricht an die Person, solange `$change` eine Verknüpfung löst (#828): Der Core nennt beim Lösen den Anlass nicht.
     *
     * @param  Closure(): mixed  $change
     */
    public static function noticeOnUnlink(string $kind, Closure $change): void
    {
        self::$unlinkNotice = $kind;
        try {
            $change();
        } finally {
            self::$unlinkNotice = null;
        }
    }

    public function linkChanged(Authenticatable $account, string $provider, string $change): void
    {
        SecurityNotice::sendTo(self::user($account), match (true) {
            $change === 'released' => SecurityNotice::IDENT_RELEASED,
            $change === 'confirmed' => SecurityNotice::IDENT_CONFIRMED,
            $change === 'new_account' => SecurityNotice::IDENT_NEW_ACCOUNT,
            $change === 'corrected' => SecurityNotice::IDENT_CORRECTED,
            $change === 'target' => SecurityNotice::IDENT_TARGET,
            self::$unlinkNotice !== null => self::$unlinkNotice,
            Auth::id() === null => SecurityNotice::IDENT_UNLINKED_ENDED,
            default => SecurityNotice::IDENT_UNLINKED_BY_ADMIN,
        });
    }

    public function isEmergency(Authenticatable $account): bool
    {
        return self::user($account)->isEmergency();
    }

    /** Erst im Modus `mixed` von Bedeutung; ihn lässt das Glossary nicht zu (`mixed_allowed`). */
    public function isExternal(Authenticatable $account): bool
    {
        return false;
    }

    /**
     * Riegel des Glossary: Die Notfallkonten haben noch keine Rolle, und das Umschalten des Anmeldemodus ist nicht gebaut (#202). Ob beide
     * Konten bereitstehen, zeigen Systemseite und `eduksx:notfallkonto status` trotzdem.
     */
    public function emergencyAccountsReady(): bool
    {
        return false;
    }

    public function revokeLocalSessions(Authenticatable $except): void
    {
        throw new LogicException('Das Umschalten des Anmeldemodus ist im Glossary nicht gebaut (#202).');
    }

    public function activeAccountIds(): iterable
    {
        return User::query()->where('status', 'active')->pluck('id')->map(strval(...))->all();
    }

    public function deactivate(string $accountId): void
    {
        throw new LogicException('Das Umschalten des Anmeldemodus ist im Glossary nicht gebaut (#202).');
    }

    public function emergencyAccount(int $number): ?User
    {
        return EmergencyUsers::find($number);
    }

    public function storeEmergencyAccount(int $number, string $login, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $totpSecret, int $totpStep): User
    {
        return EmergencyUsers::store($number, $login, $password, $totpSecret, $totpStep);
    }

    public function hasEmergencyCode(Authenticatable $account): bool
    {
        return self::user($account)->hasTwoFactor();
    }

    public function lockEmergencyAccount(Authenticatable $account): void
    {
        EmergencyUsers::lock(self::user($account));
    }

    public function removeEmergencyAccount(Authenticatable $account): void
    {
        EmergencyUsers::remove(self::user($account));
    }

    /**
     * Organisations-Admins allein aus der Mitgliedschaft haben Zugang, auch ohne Zuweisung im Core (#821, Auflage 148). Ruhende und
     * gesperrte Aufgaben und von der Plattform gesperrte Organisationen zählen nicht.
     */
    public function hasModuleAccess(Authenticatable $account, ?string $organizationId): bool
    {
        return OrganizationMember::query()->effectiveAdmins()->where('user_id', self::user($account)->id)
            ->whereHas('organization', fn ($q) => $q->whereNull('locked_at'))
            ->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))->exists();
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new LogicException('Kein Konto des Glossary.');
    }
}
