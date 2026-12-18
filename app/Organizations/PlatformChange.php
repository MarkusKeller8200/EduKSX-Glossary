<?php

namespace App\Organizations;

use App\Glossary\Journal;
use App\Models\User;
use Closure;
use EduKSX\Core\Data\Actor;

/**
 * Änderung durch die Verwaltung der Plattform an einer Organisation (#682, Datenschutzprüfung P9 Auflage 47): In der
 * Historie (`data_changes`) steht als Bezeichnung «Verwaltung der Plattform» statt des Namens; die Kennung bleibt für
 * die Löschkette, wer gehandelt hat, steht im Protokoll der Plattform (`user_audit`). Der Akteur der Historie wird in
 * AppServiceProvider über {@see self::actor()} bestimmt.
 */
final class PlatformChange
{
    public const LABEL = 'Verwaltung der Plattform';

    private static ?User $actor = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function run(User $actor, Closure $change): mixed
    {
        $previous = self::$actor;
        self::$actor = $actor;
        try {
            return $change();
        } finally {
            self::$actor = $previous;
        }
    }

    /** Akteur der Historie während einer Änderung durch die Plattform, sonst null. */
    public static function actor(): ?Actor
    {
        return self::$actor === null ? null : new Actor(Journal::actorType(self::$actor), self::$actor->id, self::LABEL);
    }
}
