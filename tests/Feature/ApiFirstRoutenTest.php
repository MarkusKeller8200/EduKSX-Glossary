<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * API-First G4 Regel B (#727): Jede schreibende Web-Route nennt ihre API-Operation (`eduksx.operation`) oder steht in
 * tests/ApiFirst/fehlende-operationen.php. Ersetzt wird der Test durch die Prüfung aus eduksx/core, sobald es sie gibt.
 */
final class ApiFirstRoutenTest extends TestCase
{
    public function test_jede_schreibende_web_route_nennt_eine_operation_oder_steht_auf_der_liste(): void
    {
        /** @var array<string, 'operation'|'ausnahme'> $fehlend */
        $fehlend = require base_path('tests/ApiFirst/fehlende-operationen.php');
        $operationen = $this->operationIds();
        $gesehen = [];

        foreach ($this->schreibendeWebRouten() as $route) {
            $name = (string) $route->getName();
            $this->assertNotSame('', $name, 'Schreibende Web-Route ohne Namen: '.$route->uri());
            $gesehen[] = $name;
            $operation = $route->defaults['eduksx.operation'] ?? null;
            if ($operation !== null) {
                $this->assertContains($operation, $operationen, "Route {$name}: Operation «{$operation}» fehlt in openapi/glossary-v1.json.");
                $this->assertArrayNotHasKey($name, $fehlend, "Route {$name} nennt eine Operation: aus der Liste der fehlenden streichen.");

                continue;
            }
            $this->assertArrayHasKey($name, $fehlend, "Route {$name} nennt keine Operation (G4 Regel B): ->defaults('eduksx.operation', …) setzen oder in tests/ApiFirst/fehlende-operationen.php eintragen.");
        }

        $veraltet = array_diff(array_keys($fehlend), $gesehen);
        $this->assertSame([], array_values($veraltet), 'Liste der fehlenden Operationen nennt Routen, die es nicht mehr gibt.');
    }

    /** @return list<Route> */
    private function schreibendeWebRouten(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            // nur Routen des Glossary; Routen aus eduksx/core (z. B. eduksx.mail.*) prüft Core selbst
            fn (Route $r): bool => str_starts_with((string) $r->getControllerClass(), 'App\\')
                && in_array('web', $r->gatherMiddleware(), true)
                && array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [],
        ));
    }

    /** @return list<string> */
    private function operationIds(): array
    {
        /** @var array{paths: array<string, array<string, array{operationId?: string}>>} $spec */
        $spec = json_decode((string) file_get_contents(base_path('openapi/glossary-v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $ids = [];
        foreach ($spec['paths'] as $operations) {
            foreach ($operations as $operation) {
                if (is_array($operation) && isset($operation['operationId'])) {
                    $ids[] = $operation['operationId'];
                }
            }
        }

        return $ids;
    }
}
