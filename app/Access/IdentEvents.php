<?php

namespace App\Access;

use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLogin;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\PlatformEventReceived;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Problem\ProblemException;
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
        // ihn immer selbst, auch wenn das Konto noch keinen eingerichtet hat.
        config(['eduksx.step_up.own_factor' => true]);
        StepUp::ownFactorUsing(fn (): bool => true);
        Federation::completeUsing(fn (Request $request, Identity $identity) => IdentLogin::complete($request, $identity));
        Event::listen('eduksx:'.IdentAccountEvents::USER_DISABLED, self::refuseWhileOff(...));
        Event::listen('eduksx:'.IdentAccountEvents::USER_DELETED, self::refuseWhileOff(...));
    }

    public static function refuseWhileOff(PlatformEventReceived $event): void
    {
        if (! IdentAccountEvents::enabled() && DB::table(Federation::TABLE)->exists()) {
            Log::error('glossary.ident.events_while_off', ['type' => $event->type]);

            throw ProblemException::common(500, 'event_failed', 'Die Anbindung an Ident ist ausgeschaltet.');
        }
    }
}
