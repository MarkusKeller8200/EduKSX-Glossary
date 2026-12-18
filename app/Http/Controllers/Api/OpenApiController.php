<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Maschinenlesbare Beschreibung der API (OpenAPI 3.1, openapi/glossary-v1.json). JSON ist gültiges YAML 1.2,
 * darum liefert /api/openapi.yaml denselben Inhalt mit YAML-Typ.
 *
 * Die Datei beschreibt auch die internen Endpunkte (`x-eduksx-internal: true`, API-Standard G4, #703, z. B.
 * /api/v1/sync/*). Die öffentliche Beschreibung, und damit die Doku unter /api/docs und /api/swagger, lässt sie aus.
 */
class OpenApiController extends Controller
{
    public const INTERNAL = 'x-eduksx-internal';

    public function json(): Response
    {
        return $this->file('application/json; charset=utf-8');
    }

    public function yaml(): Response
    {
        return $this->file('application/yaml; charset=utf-8');
    }

    /** Postman-Sammlung zum Import (#158), erzeugt mit scripts/postman.py (ohne interne Endpunkte). */
    public function postman(): Response
    {
        return response((string) file_get_contents(base_path('openapi/glossary-v1.postman.json')), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="eduksx-glossary.postman_collection.json"',
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Beschreibung ohne interne Operationen, Pfade und Tags. Als Objekte gelesen, damit leere Objekte `{}` erhalten
     * bleiben.
     */
    public static function publicSpec(): \stdClass
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/glossary-v1.json')), false, flags: JSON_THROW_ON_ERROR);
        $internal = fn (mixed $value): bool => $value instanceof \stdClass && ($value->{self::INTERNAL} ?? false) === true;
        $paths = new \stdClass;
        foreach (get_object_vars($spec->paths) as $path => $item) {
            $kept = false;
            foreach (get_object_vars($item) as $key => $value) {
                if ($internal($value)) {
                    unset($item->{$key});
                } elseif ($value instanceof \stdClass) {
                    $kept = true;
                }
            }
            if ($kept) {
                $paths->{$path} = $item;
            }
        }
        $spec->paths = $paths;
        if (isset($spec->tags) && is_array($spec->tags)) {
            $spec->tags = array_values(array_filter($spec->tags, fn (mixed $tag): bool => ! $internal($tag)));
        }

        return $spec;
    }

    private function file(string $type): Response
    {
        $body = json_encode(self::publicSpec(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return response($body."\n", 200, [
            'Content-Type' => $type,
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
