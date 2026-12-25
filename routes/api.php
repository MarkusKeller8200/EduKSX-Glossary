<?php

use App\Http\Controllers\Api\GlossaryApiController;
use App\Http\Controllers\Api\OpenApiController;
use App\Http\Controllers\Api\OrganizationApiController;
use App\Http\Controllers\Api\ProposalApiController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\SyncApiController;
use App\Http\Middleware\ApiLocale;
use App\Http\Middleware\CountUsage;
use Illuminate\Support\Facades\Route;

// Öffentliche Lese-API, versioniert (docs/KONZEPT-API.md, openapi/glossary-v1.yaml). Nur veröffentlichte Daten.
// Schreibend nur Vorschläge mit Token eines Servicekontos (#47, #113).
Route::prefix('v1')->middleware([ApiLocale::class, 'throttle:api', CountUsage::class])->group(function () {
    Route::get('/', StatusController::class)->name('api.v1');
    Route::get('terms', [GlossaryApiController::class, 'terms'])->name('api.v1.terms');
    Route::get('terms/{id_or_slug}', [GlossaryApiController::class, 'term'])->where('id_or_slug', '[A-Za-z0-9-]+')->name('api.v1.term');
    Route::get('index', [GlossaryApiController::class, 'index'])->name('api.v1.index');
    Route::get('categories', [GlossaryApiController::class, 'categories'])->name('api.v1.categories');
    Route::get('sources', [GlossaryApiController::class, 'sources'])->name('api.v1.sources');
    Route::get('releases/latest', [GlossaryApiController::class, 'latestRelease'])->name('api.v1.releases.latest');
    Route::get('changes', [GlossaryApiController::class, 'changes'])->name('api.v1.changes');
    Route::get('exports', [GlossaryApiController::class, 'export'])->name('api.v1.exports');

    // Servicekonten (#47): Token prüfen; Scopes nach Standard (#323); Vorschläge landen in der Moderation (#113)
    Route::get('service/whoami', [ServiceController::class, 'whoami'])->middleware('service.token')->name('api.v1.service.whoami');
    Route::post('proposals', [ProposalApiController::class, 'store'])->middleware(['throttle:30,1,api.v1.proposals.store', 'service.token:glossary:proposals.write'])->name('api.v1.proposals.store');
    // Organisation (#148): Begriffe in deren Darstellung; die Organisation kommt aus dem Servicekonto
    Route::get('org/terms', [OrganizationApiController::class, 'terms'])->middleware('service.token:glossary:terms.read')->name('api.v1.org.terms');
    Route::get('org/terms/{id_or_slug}', [OrganizationApiController::class, 'term'])->where('id_or_slug', '[A-Za-z0-9-]+')->middleware('service.token:glossary:terms.read')->name('api.v1.org.term');
    Route::delete('proposals/{id}', [ProposalApiController::class, 'destroy'])->where('id', '[0-9A-Za-z-]+')->middleware(['throttle:30,1,api.v1.proposals.destroy', 'service.token:glossary:proposals.write'])->name('api.v1.proposals.destroy');
    Route::get('proposals/{id}', [ProposalApiController::class, 'show'])->where('id', '[0-9A-Za-z-]+')->middleware('service.token:glossary:proposals.read')->name('api.v1.proposals.show');
});

// Entwicklungs-Sync zwischen dev, test und prod (#478, DEC-041 4a): intern (x-eduksx-internal, #703), nicht Teil der
// öffentlichen Doku. Pfad /api/v1/sync nach API-Standard A1; /api/sync bleibt bis 1.0 für Gegenstellen mit Stand bis 0.22.
$sync = function (string $name): void {
    // Vergleich und Detailansicht pro Datensatz (#503) brauchen mehr Abrufe als Dump und Hochladen
    // Zähler je Aufgabe (#761), für /api/sync und /api/v1/sync gemeinsam
    Route::get('state', [SyncApiController::class, 'state'])->middleware(['throttle:60,1,sync.state', 'service.token'])->name("{$name}.state");
    Route::post('items', [SyncApiController::class, 'items'])->middleware(['throttle:60,1,sync.items', 'service.token:glossary:sync.read'])->name("{$name}.items");
    Route::get('dump', [SyncApiController::class, 'dump'])->middleware(['throttle:10,1,sync.dump', 'service.token:glossary:sync.read'])->name("{$name}.dump");
    Route::post('upload', [SyncApiController::class, 'upload'])->middleware(['throttle:10,1,sync.upload', 'service.token:glossary:sync.write'])->name("{$name}.upload");
};
Route::prefix('v1/sync')->group(fn () => $sync('api.v1.sync'));
Route::prefix('sync')->group(fn () => $sync('api.sync'));

// Maschinenlesbare Beschreibung (OpenAPI 3.1) als YAML und JSON
Route::get('openapi.yaml', [OpenApiController::class, 'yaml'])->name('api.openapi');
Route::get('openapi.json', [OpenApiController::class, 'json'])->name('api.openapi.json');
// Postman-Sammlung zum Import (#158)
Route::get('postman.json', [OpenApiController::class, 'postman'])->name('api.postman');
