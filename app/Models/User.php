<?php

namespace App\Models;

use App\Access\Audit;
use App\Access\BasicRights;
use App\Access\CoreAccess;
use App\Access\EmergencyUsers;
use App\Access\Permission;
use App\Access\ProcessingRestriction;
use App\Access\Sso\IdentRoles;
use App\Enums\InstitutionKind;
use App\Glossary\Journal;
use App\Notifications\ResetPasswordNotification;
use App\Organizations\OrganizationService;
use App\Proposals\ProposalService;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * Persönliches Konto (DEC-014, DEC-017). Rechte ergeben sich aus den Rollen (App\Access\Permission); geprüft wird
 * serverseitig über Gates. Rollen ändern nur über App\Access\RoleManager (Schutzregeln, Audit).
 *
 * @property string $id
 * @property bool $is_processing_restricted Bearbeitung eingeschränkt (#312, DB B13)
 * @property string|null $restriction_case_ref Geschäftsnummer der Einschränkung (#872)
 * @property CarbonImmutable|null $restriction_started_at
 * @property CarbonImmutable|null $restriction_review_on Datum der Überprüfung
 * @property CarbonImmutable|null $restriction_grace_until Nachfrist nach dem Ende bei abgelaufener Löschfrist
 * @property int|null $restriction_grace_left_days ruhender Rest der Nachfrist bei erneuter Einschränkung
 * @property int|null $emergency_number Notfallkonto 1 oder 2, ohne Person (#893)
 * @property string|null $platform_id Plattform-ID aus EduKSX-Ident (#311)
 * @property string $name Anzeigename (Vor- und Nachname, vom Model nachgeführt)
 * @property string $first_name
 * @property string $last_name
 * @property string|null $community_name
 * @property string|null $function
 * @property string|null $institution_type bis 0.16.0, ersetzt durch institution_kind (#415)
 * @property string|null $institution_kind
 * @property bool $is_unified_municipality
 * @property string|null $institution_name
 * @property CarbonImmutable|null $last_login_on
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $privacy_notice_version
 * @property bool $has_news_opt_in Einwilligung in News, keine Werbung (#169)
 * @property CarbonImmutable|null $news_answered_at NULL = noch nie gefragt
 * @property CarbonImmutable|null $moderator_notice_seen_at Hinweis «Als Moderator/in bewerben» gezeigt (#460)
 * @property CarbonImmutable|null $privacy_notice_acknowledged_at
 * @property CarbonImmutable|null $inactivity_notice_sent_at
 * @property bool $has_password false = nur über Anmeldedienst (#45)
 * @property-read Collection<int, UserIdentity> $identities
 * @property string $email
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes Hashes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property string $status active, blocked, pending (Registrierung noch nicht bestätigt)
 * @property CarbonImmutable|null $blocked_at Sperre der Verwaltung
 * @property string|null $blocked_reason Grund der Sperre durch die Verwaltung, Schlüssel aus dem Core (#894)
 * @property CarbonImmutable|null $ident_blocked_at von EduKSX-Ident gemeldete Sperre (MX13)
 * @property bool $is_from_ident Konto aus der ersten Anmeldung über EduKSX-Ident (#185)
 * @property CarbonImmutable|null $ident_ended_at Ident meldet: gehört nicht mehr zur Schule (#186)
 * @property CarbonImmutable|null $ident_last_ended_at letzte solche Meldung; zählt für den Abgleich (Core #495)
 * @property CarbonImmutable|null $deletion_scheduled_at zum Löschen vorgemerkt (#626)
 * @property string|null $deletion_scheduled_by_id
 * @property CarbonImmutable|null $organization_founding_blocked_until Sperrfrist für eine neue Gründung (RO14 SG2,
 *                                                                     Datenschutzprüfung P9 Auflage 50); geht mit dem Konto
 * @property-read Collection<int, Role> $roles
 */
class User extends Authenticatable
{
    use HasUuids, Notifiable;
    use RecordsDataChanges;

    /** Arten öffentlicher Einrichtungen bis 0.16.0 – ersetzt durch App\Enums\InstitutionKind (#415), entfällt mit der Spalte. */
    public const INSTITUTION_TYPES = [
        'school' => 'Schule', 'school_district' => 'Schulgemeinde', 'municipality' => 'Gemeinde', 'canton' => 'Kanton',
        'other' => 'andere',
    ];

    /** @var list<string> */
    protected $fillable = [
        'name', 'first_name', 'last_name', 'email', 'password', 'community_name', 'function', 'institution_type',
        'institution_name', 'institution_kind', 'is_unified_municipality',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'has_password' => true, 'has_news_opt_in' => false, 'is_processing_restricted' => false, 'is_from_ident' => false, 'is_unified_municipality' => false];

    /** @var list<string>|null Rechte dieser Instanz (je Anfrage neu berechnet) */
    private ?array $permissionCache = null;

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * @return array<string, string>
     */
    /** Einrichtung für die Anzeige (#415), z. B. «Schule Musterdorf (Primarschule, Einheitsgemeinde)». */
    public function institutionLabel(): string
    {
        $kind = InstitutionKind::tryFrom((string) $this->institution_kind);
        $details = array_filter([
            $kind?->label(),
            $kind?->isSchool() === true && $this->is_unified_municipality ? 'Einheitsgemeinde' : null,
        ]);

        $name = trim((string) $this->institution_name);
        if ($name === '' || $details === []) {
            return $name !== '' ? $name : implode(', ', $details);
        }

        return $name.' ('.implode(', ', $details).')';
    }

    /** Notfallkonto für den Ausfall von EduKSX-Ident, ohne Person (#893)? */
    public function isEmergency(): bool
    {
        return $this->emergency_number !== null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'privacy_notice_acknowledged_at' => 'immutable_datetime',
            'inactivity_notice_sent_at' => 'immutable_datetime',
            'has_password' => 'boolean',
            'is_processing_restricted' => 'boolean',
            'emergency_number' => 'integer',
            'restriction_started_at' => 'immutable_datetime',
            'restriction_review_on' => 'immutable_date',
            'restriction_grace_until' => 'immutable_datetime',
            'restriction_grace_left_days' => 'integer',
            'has_news_opt_in' => 'boolean',
            'is_unified_municipality' => 'boolean',
            'news_answered_at' => 'immutable_datetime',
            'moderator_notice_seen_at' => 'immutable_datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'two_factor_last_step' => 'integer',
            'blocked_at' => 'immutable_datetime',
            'ident_blocked_at' => 'immutable_datetime',
            'deletion_scheduled_at' => 'immutable_datetime',
            'is_from_ident' => 'boolean',
            'ident_ended_at' => 'immutable_datetime',
            'ident_last_ended_at' => 'immutable_datetime',
            'organization_founding_blocked_until' => 'immutable_datetime',
            'last_login_on' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        // Anzeigename aus Vor- und Nachname; ohne diese (z. B. ältere Aufrufe mit «name») den Namen aufteilen
        static::saved(ProcessingRestriction::settle(...));
        static::saving(function (User $user): void {
            EmergencyUsers::assertUnchanged($user);
            if (($user->first_name ?? '') === '' && ($user->last_name ?? '') === '' && ($user->name ?? '') !== '') {
                $parts = preg_split('/\s+/', trim($user->name)) ?: [];
                $user->last_name = count($parts) > 1 ? (string) array_pop($parts) : '';
                $user->first_name = implode(' ', $parts);
            }
            $user->name = trim($user->first_name.' '.$user->last_name);
        });
        // Kontolöschung (jeder Weg): persönliche Darstellungen weg, Journal und Vorschläge ohne Personenbezug
        // (DEC-020, #113); Organisation mit Nachfolge im Admin (#148)
        static::deleting(function (User $user): void {
            EmergencyUsers::assertUnchanged($user, deleting: true);
            Journal::forget($user);
            DataChanges::forget($user->id);
            ProposalService::forget($user);
            OrganizationService::forget($user);
            IdentReconciliation::forgetAccount((string) $user->id);   // vor der Verknüpfung: Hier endet das Konto, nicht nur diese (#820)
            IdentityLinks::forgetAccount((string) $user->id);   // Verknüpfung mit Ident (#185, Core-Auflage P5), solange der Core das Konto noch kennt
            // vor Audit::forget(): Dort ersetzt der Core die Kennung in den Rechte-Tabellen, danach fänden sich die Zeilen nicht mehr
            CoreAccess::forgetAccount((string) $user->id);   // Zuweisungen, Plattformrollen, Vorschläge (#682, Auflagen 71, 115)
            Audit::forget($user);   // Protokoll ohne Bezug auf das Konto (#733)
        });
    }

    /** News-Einwilligung setzen (#169), mit Zeitpunkt der Antwort. */
    public function answerNews(bool $optIn): void
    {
        $this->forceFill(['has_news_opt_in' => $optIn, 'news_answered_at' => now()])->save();
    }

    /** Zweiter Faktor eingerichtet und bestätigt (#11). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    /** @return HasMany<UserIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    /** @return list<string> Schlüssel der zugewiesenen Rollen */
    public function roleKeys(): array
    {
        return array_values(array_map('strval', DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $this->id)->orderBy('roles.sort_order')->pluck('roles.key')->all()));
    }

    /** Passwort-Link deutsch und über die Warteschlange (#41). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** Registrierung noch nicht per E-Mail bestätigt (#41). */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** Nicht gesperrt (#37). */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Von der Verwaltung oder von EduKSX-Ident gesperrt; jede Sperre gilt für sich (MX13). Ein ruhendes Konto allein ist es nicht. */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null || $this->ident_blocked_at !== null;
    }

    /**
     * Darf sich das Konto anmelden und angemeldet bleiben? Zusätzlich zum Status gilt der Vermerk aus dem Bestandsabgleich mit
     * EduKSX-Ident (#820): Er steht getrennt, damit seine Aufhebung nie eine andere Sperre aufhebt.
     */
    public function maySignIn(): bool
    {
        return $this->isActive() && ! IdentReconciliation::isSuspended((string) $this->id);
    }

    public function isDeveloper(): bool
    {
        // Rollenmodell aus Core (#682): an die Stelle von «Developer» tritt die Betriebsrolle der Plattform
        if (CoreAccess::active()) {
            return CoreAccess::isOperator($this);
        }

        return in_array(Role::DEVELOPER, $this->roleKeys(), true);
    }

    /**
     * Effektive Rechte aus allen Rollen. Ein Konto ohne Rolle hat keine Rechte (wie Gast, #110).
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        if ($this->permissionCache !== null) {
            return $this->permissionCache;
        }
        if ($this->isEmergency()) {
            return $this->permissionCache = [];   // erst mit #202, nur auf dem Server (#893)
        }
        $core = CoreAccess::active();
        if (! $core && $this->isDeveloper()) {
            return $this->permissionCache = array_values(array_filter(Permission::keys(), BasicRights::enabled(...)));
        }
        $granted = DB::table('role_permissions')
            ->join('user_roles', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->where('user_roles.user_id', $this->id)
            ->pluck('role_permissions.permission')->all();
        $granted = array_map('strval', $granted);
        if ($core) {
            // Rollenmodell aus Core (#682, S4): Grundrechte weiter aus den Rollen des Glossary, alle übrigen Rechte nur
            // aus wirksamen Zuweisungen des Core; die alten Rollen geben dann nichts mehr frei (Auflage 69)
            $granted = [...array_values(array_filter($granted, Permission::isBasic(...))), ...CoreAccess::permissionsOf($this)];
        }

        // abgeschaltete Grundrechte fehlen für alle Konten (RO12 GK8)
        return $this->permissionCache = array_values(array_filter(Permission::keys(), fn (string $p): bool => in_array($p, $granted, true) && BasicRights::enabled($p)));
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Hat mindestens ein Recht, das den zweiten Faktor verlangt (alles ausser den Grundrechten, Permission::BASIC). */
    public function needsTwoFactor(): bool
    {
        return array_intersect($this->permissions(), Permission::privilegedArea()) !== [];
    }

    /** Hat mindestens ein Recht, das den Bereich /admin öffnet; der Entwicklermodus allein genügt nicht (#901). */
    public function mayAdministrate(): bool
    {
        return array_filter($this->permissions(), Permission::opensAdministration(...)) !== [];
    }

    /**
     * Gelten für das Konto die strengeren Regeln für erhöhte Rechte? Bei einem mit Ident verknüpften immer, weil seine
     * Rechte von dort ausserhalb seiner Sitzung nicht bekannt sind (#186, MX14).
     */
    public function countsAsPrivileged(): bool
    {
        return $this->needsTwoFactor() || IdentRoles::linked($this);
    }

    /** Nach Änderungen an Rollen oder Rechten neu berechnen. */
    public function flushPermissions(): void
    {
        $this->permissionCache = null;
        $this->unsetRelation('roles');
    }
}
