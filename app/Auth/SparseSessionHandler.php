<?php

namespace App\Auth;

use Illuminate\Session\DatabaseSessionHandler;

/**
 * Sitzungen in der Datenbank ohne IP-Adresse und Browser-Kennung (#876, Datenminimierung): Weder das Glossary noch
 * eduksx/core liest sie. Die Spalten bleiben (Tabelle von Laravel) und werden beim nächsten Schreiben geleert.
 */
class SparseSessionHandler extends DatabaseSessionHandler
{
    /**
     * @param  array<string, mixed>  $payload
     * @return $this
     */
    protected function addRequestInformation(&$payload)
    {
        $payload['ip_address'] = null;
        $payload['user_agent'] = null;

        return $this;
    }
}
