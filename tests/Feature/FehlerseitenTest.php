<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Fehlerseiten mit Fehlernummer (#586, Konzept Protokollierung §7). */
final class FehlerseitenTest extends TestCase
{
    public function test_404_zeigt_fehlernummer_wie_in_der_kopfzeile(): void
    {
        $response = $this->get('/gibt-es-nicht-'.uniqid())->assertNotFound()->assertSee('Seite nicht gefunden');
        $id = (string) $response->headers->get('X-Request-Id');
        $this->assertNotSame('', $id);
        $response->assertSee('Fehlernummer: <code>'.$id.'</code>', false);
    }
}
