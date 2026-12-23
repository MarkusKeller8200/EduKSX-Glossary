<?php

namespace App\Access\Sso;

use EduKSX\Core\Access\IdentClaims;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sitzungen in der Datenbank von einer anderen Stelle aus beenden. Eine Sitzung über Ident hält ein Refresh-Token; nur mit
 * dem Griff aus der Sitzung lässt es sich lesen und bei Ident widerrufen. Darum zuerst widerrufen, dann löschen
 * (Auflage 132). Antwortet Ident nicht, endet die Sitzung trotzdem.
 */
final class IdentSessions
{
    public static function end(string $userId, ?string $exceptSession = null): int
    {
        return self::endWhere(fn (Builder $q): Builder => $q->where('user_id', $userId)->when($exceptSession !== null, fn (Builder $b) => $b->where('id', '!=', $exceptSession)));
    }

    public static function endAll(): int
    {
        return self::endWhere(fn (Builder $q): Builder => $q);
    }

    /** @param  callable(Builder): Builder  $only */
    private static function endWhere(callable $only): int
    {
        $sessions = fn (): Builder => $only(DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions')));
        $handles = [];
        if (IdentLogin::issuesClaims()) {
            foreach ($sessions()->whereNotNull('user_id')->select('payload')->cursor() as $row) {
                $handle = self::handle((string) $row->payload);
                if ($handle !== null) {
                    $handles[] = $handle;
                }
            }
        }
        $ended = $sessions()->delete();
        foreach ($handles as $handle) {
            self::revoke($handle);
        }

        return $ended;
    }

    private static function handle(string $payload): ?string
    {
        try {
            $data = (string) base64_decode($payload, true);
            if (config('session.encrypt')) {
                $data = (string) Crypt::decrypt($data);
            }
            $values = config('session.serialization') === 'json' ? json_decode($data, true) : @unserialize($data, ['allowed_classes' => false]);
            $handle = data_get($values, IdentClaims::SESSION);
        } catch (Throwable) {
            return null;
        }

        return is_string($handle) && $handle !== '' ? $handle : null;
    }

    private static function revoke(string $handle): void
    {
        try {
            $session = new Store('ident-ende', new ArraySessionHandler(1));
            $session->put(IdentClaims::SESSION, $handle);
            $request = new Request;
            $request->setLaravelSession($session);
            IdentClaims::forget($request);
        } catch (Throwable $e) {
            Log::warning('glossary.ident.revoke_failed', ['exception' => $e::class]);
        }
    }
}
