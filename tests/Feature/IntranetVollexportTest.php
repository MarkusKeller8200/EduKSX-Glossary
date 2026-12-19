<?php

namespace Tests\Feature;

use App\Glossary\ExcelFormat;
use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\DuplicateDecision;
use App\Models\Source;
use App\Models\Term;
use EduKSX\Core\Spreadsheet\SpreadsheetWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Vollexport des Intranets übernehmen (#85): eigene Spalten ignorieren, «Doppelte geprüft», Herkunft, Schutz. */
class IntranetVollexportTest extends TestCase
{
    private const A = '0195f6a2-7c1e-7a3b-9b2d-3f4e5a6b7c8d';

    private const B = '0195f6a2-7c1e-7a3b-9b2d-3f4e5a6b7c8e';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin());
        Category::query()->create(['key' => 'per', 'abbreviation' => 'PER', 'name' => 'Personal', 'label' => 'Personal']);
        Source::query()->create(['key' => 'vsa', 'abbreviation' => 'VSA', 'name' => 'Volksschulamt', 'label' => 'VSA']);
    }

    /** @param  list<array<string, string>>  $rows */
    private function preview(array $rows): TestResponse
    {
        // Spalten wie der Vollexport des Intranets: eigene Felder plus Zusatzspalten
        $header = ['ID', 'Kategorien', 'Abkürzung offiziell', 'Aliase offiziell', 'Abkürzung eigene', 'Alias eigene', 'Bezeichnung offiziell',
            'Bezeichnung eigene', 'Kurzbeschreibung', 'Beschreibung', 'URL', 'Notiz', 'Herkunft', 'Intern genutzt in', 'Status', 'Suchbegriffe',
            'Gültig ab', 'Gültig bis', 'Aktiv', ...ExcelFormat::INTRANET_FULL];
        $lines = array_map(fn (array $r): array => array_map(fn (string $c): string => $r[$c] ?? '', $header), $rows);

        return $this->post('/admin/import', ['datei' => UploadedFile::fake()->createWithContent('glossar-voll.xlsx', SpreadsheetWriter::xlsx($header, $lines))]);
    }

    /** @return array<string, string> */
    private function row(string $id, string $name, array $extra = []): array
    {
        return ['ID' => $id, 'Kategorien' => 'Personal', 'Abkürzung offiziell' => 'SL', 'Bezeichnung offiziell' => $name, 'Herkunft' => 'VSA',
            'Status' => 'aktuell', 'Aktiv' => 'ja', 'Abkürzung eigene' => 'SLe', 'Intern genutzt in' => 'Personalwesen',
            'Intern genutzt in (Schlüssel)' => 'personal', 'Erstellt' => '2025-08-01T10:00:00+02:00', 'Geändert' => '2026-10-01T09:00:00+02:00', ...$extra];
    }

    private function token(TestResponse $response): string
    {
        return (string) $response->viewData('page')['props']['token'];
    }

    public function test_vollexport_wird_angenommen_doppelte_und_herkunft_uebernommen(): void
    {
        $rows = [
            $this->row(self::A, 'Schulleitung', ['Doppelte geprüft' => 'abk:sl']),
            $this->row(self::B, 'Schulleiterin', ['Doppelte geprüft' => 'abk:sl']),
        ];
        $response = $this->preview($rows)->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/import-preview')
            ->where('neu', 2)->where('fehler', 0)
            ->where('ignorierteSpalten', ['Abkürzung eigene', 'Alias eigene', 'Bezeichnung eigene', 'Intern genutzt in', 'Intern genutzt in (Schlüssel)'])
            ->where('doppelte.uebernommen', ['SL']));
        $this->assertSame(0, DuplicateDecision::query()->count());

        $this->post('/admin/import/'.$this->token($response))->assertRedirect('/admin/begriffe');
        $this->assertSame(1, DuplicateDecision::query()->count());
        $revision = Term::query()->findOrFail(self::A)->revisions()->firstOrFail();
        $this->assertSame(['via' => 'excel', 'intranet' => ['erstellt' => '2025-08-01T10:00:00+02:00', 'geaendert' => '2026-10-01T09:00:00+02:00']], $revision->context);
    }

    public function test_gruppe_mit_weiteren_begriffen_wird_nur_gemeldet(): void
    {
        app(GlossaryService::class)->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung Kanton'], null, true);
        $rows = [
            $this->row(self::A, 'Schulleitung', ['Doppelte geprüft' => 'abk:sl']),
            $this->row(self::B, 'Schulleiterin', ['Doppelte geprüft' => 'abk:sl']),
        ];
        $this->post('/admin/import/'.$this->token($this->preview($rows)->assertInertia(fn (Assert $p) => $p
            ->where('doppelte.uebernommen', [])->where('doppelte.abweichend', ['SL']))));
        $this->assertSame(0, DuplicateDecision::query()->count());
    }

    public function test_im_glossary_geaenderte_felder_werden_gekennzeichnet(): void
    {
        $this->post('/admin/import/'.$this->token($this->preview([$this->row(self::A, 'Schulleitung')])));
        $term = Term::query()->findOrFail(self::A);
        app(GlossaryService::class)->save($term, ['short_description' => 'Im Glossary ergänzt.'], null, true);

        $this->preview([$this->row(self::A, 'Schulleitung', ['Kurzbeschreibung' => 'Aus dem Intranet.'])])
            ->assertInertia(fn (Assert $p) => $p->where('plan.0.art', 'geaendert')
                ->where('plan.0.geschuetzt', ['Kurzbeschreibung'])
                ->where('plan.0.meldungen', fn ($m): bool => str_contains(implode(' ', (array) collect($m)->all()), 'im Glossary geändert')));
    }

    public function test_altes_format_ohne_zusatzspalten_bleibt_abgelehnt(): void
    {
        $header = [...ExcelFormat::header(), 'Abkürzung eigene'];
        $file = UploadedFile::fake()->createWithContent('alt.xlsx', SpreadsheetWriter::xlsx($header, [array_map(fn (string $c): string => $c === 'Bezeichnung offiziell' ? 'Schulleitung' : '', $header)]));
        $this->post('/admin/import', ['datei' => $file])->assertSessionHasErrors('datei');
    }
}
