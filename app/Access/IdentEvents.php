<?php

namespace App\Access;

use App\Access\Service\ResponsibleLostNotice;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\PlatformEventReceived;
use EduKSX\Core\Federation\Events\IdentityLinkChanged;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Problem\ProblemException;
use EduKSX\Core\Service\ServiceAccountResponsibleLost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * Anbindung an EduKSX-Ident (#185, #187, Plattform S3 und S4): Anmeldung, Sperre und Löschung laufen über eduksx/core
 * (Federation, IdentAccountEvents), die Wirkung im Glossary steht in {@see FederatedAccounts}.
 *
 * Ist die Anmeldung mit Ident ausgeschaltet, kennt Core den Aussteller nicht und nähme Sperren und Löschungen ohne
 * Wirkung an. Solange Verknüpfungen bestehen, weist das Glossary sie darum mit einem Fehler ab: Ident wiederholt.
 */
final class IdentEvents
{
    public static function register(): void
    {
        Federation::accountsUsing(new FederatedAccounts);
        // Eine Bestätigung bei Ident zählt nie als eigener zweiter Faktor (Auflage 119, Core #427): Das Glossary verlangt
        // ihn immer selbst, auch wenn das Konto noch keinen eingerichtet hat. Mit den Rollen aus Ident gilt der dort belegte (#186).
        config(['eduksx.step_up.own_factor' => true]);
        StepUp::ownFactorUsing(fn (): bool => ! IdentRoles::enabled());
        Federation::completeUsing(fn (Request $request, Identity $identity, #[\SensitiveParameter] array $profile = [], ?ModuleAssignment $assignment = null) => IdentLogin::complete($request, $identity, $profile, $assignment));
        Event::listen(IdentityLinkChanged::class, [IdentLinkEffects::class, 'handle']);
        Event::listen(ServiceAccountResponsibleLost::class, [ResponsibleLostNotice::class, 'handle']);
        foreach ([IdentAccountEvents::USER_DISABLED, IdentAccountEvents::USER_DELETED, IdentAccountEvents::MEMBERSHIP_REMOVED, IdentAccountEvents::ORGANIZATION_DELETED] as $type) {
            Event::listen('eduksx:'.$type, self::refuseWhileOff(...));
        }
    }

    public static function refuseWhileOff(PlatformEventReceived $event): void
    {
        if (! IdentAccountEvents::enabled() && DB::table(Federation::TABLE)->exists()) {
            Log::error('glossary.ident.events_while_off', ['type' => $event->type]);

            throw ProblemException::common(500, 'event_failed', 'Die Anbindung an Ident ist ausgeschaltet.');
        }
    }
}
