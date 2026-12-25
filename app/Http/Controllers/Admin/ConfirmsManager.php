<?php

namespace App\Http\Controllers\Admin;

use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentRoles;
use App\Models\User;
use EduKSX\Core\Auth\StepUp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Eben bestätigter zweiter Faktor der handelnden Person (KONZEPT-ANMELDUNG VK6), nötig für jede Änderung an Verknüpfungen mit EduKSX-Ident. */
trait ConfirmsManager
{
    /**
     * In einer Sitzung über Ident zählt nur die Bestätigung dort, nie ein eigener Code (R8): Dann folgt die Antwort, die dorthin führt.
     *
     * @param  bool  $reuse  eine Bestätigung der letzten Minuten genügt, z. B. für den Entscheid nach dem Prüfen
     */
    private function confirmManager(Request $request, User $actor, User $target, bool $reuse = false): ?Response
    {
        if (IdentRoles::session()) {
            if (StepUp::isFresh($request)) {
                return null;
            }
            $request->session()->put('url.intended', route('admin.users.show', $target));

            return Inertia::location(route('eduksx.step-up'));
        }
        if (! $reuse || ! StepUp::isFresh($request)) {
            $this->confirmOwnFactor($request, $actor);
        }

        return null;
    }

    private function confirmOwnFactor(Request $request, User $actor): void
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $key = 'ident-admin|'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Zu viele Versuche. Bitte in '.RateLimiter::availableIn($key).' Sekunden nochmals.']);
        }
        RateLimiter::hit($key, 300);
        if (! app(FederatedAccounts::class)->verifySecondFactor($actor, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht.']);
        }
        RateLimiter::clear($key);
        StepUp::confirmed($request);
    }
}
