<?php

namespace Tests\Feature;

use App\Curation\QualityCheck;
use App\Curation\TextScanner;
use App\Glossary\GlossaryService;
use App\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/** Einsammeln und Prüfen (Konzept docs/KONZEPT-EINSAMMELN.md, Stufe 1, Prototyp). */
final class EinsammelnTest extends TestCase
{
    private const TEXT = <<<'TXT'
        Liebe Eltern
        Ab Montag unterstützt die Schulische Heilpädagogik (SHP) die Klassen der Mittelstufe. Die SL informiert am
        Elternabend über Deutsch als Zweitsprache (DaZ) und die neue BF-Stelle. Fragen zum Lehrplan 21 (LP21) beantwortet
        die SL gerne. Der SSD bleibt wie bisher. WICHTIG: Bitte melden Sie sich bis Freitag ab.
        TXT;

    private function begriff(string $abbreviation, string $name): void
    {
        $glossary = app(GlossaryService::class);
        $glossary->publish($glossary->save(null, ['official_abbreviation' => $abbreviation, 'official_name' => $name], null, true), null);
    }

    public function test_text_findet_bekannte_und_unbekannte_kuerzel_mit_langform(): void
    {
        $this->begriff('SL', 'Schulleitung');
        $result = TextScanner::scan(self::TEXT);

        $known = array_column($result['known'], 'count', 'abbreviation');
        $this->assertSame(['SL' => 2], $known);

        $candidates = array_column($result['candidates'], 'long_form', 'abbreviation');
        $this->assertSame('Schulische Heilpädagogik', $candidates['SHP']);
        $this->assertSame('Deutsch als Zweitsprache', $candidates['DaZ']);
        $this->assertSame('Lehrplan 21', $candidates['LP21'] ?? 'fehlt', 'Ziffern im Kürzel');
        $this->assertArrayHasKey('BF', $candidates);
        $this->assertArrayHasKey('SSD', $candidates);
        $this->assertArrayNotHasKey('WICHTIG', $candidates, 'Überschrift in Grossbuchstaben');
        $this->assertArrayNotHasKey('Liebe', $candidates);
        $this->assertStringContainsString('BF-Stelle', $result['candidates'][array_search('BF', array_column($result['candidates'], 'abbreviation'), true)]['context']);
    }

    public function test_seite_nur_mit_recht_und_ohne_speichern(): void
    {
        $this->actingAs($this->userWithRoles([Role::USER], 'lea@schule.example'));
        $this->get('/admin/einsammeln')->assertForbidden();

        $this->actingAs($this->userWithRoles([Role::ADMIN], 'red@schule.example'));
        $this->get('/admin/einsammeln')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/curation')->where('ergebnis', null));
        $tables = collect(DB::getSchemaBuilder()->getTables())->pluck('name')->all();
        $before = array_combine($tables, array_map(fn (string $t): int => DB::table($t)->count(), $tables));

        $this->post('/admin/einsammeln/text', ['text' => self::TEXT])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('admin/curation')->has('ergebnis.candidates', 6));
        foreach ($before as $table => $count) {
            // #435: nur die Kandidaten (Wort und Zähler) werden gemerkt, nie der Text
            if (! in_array($table, ['sessions', 'cache', 'cache_locks', 'term_candidates'], true)) {
                $this->assertSame($count, DB::table($table)->count(), "{$table}: nichts gespeichert");
            }
        }
        $words = DB::table('term_candidates')->orderBy('word')->pluck('word')->all();
        $this->assertCount(6, $words);
        $this->assertSame(['text'], DB::table('term_candidates')->distinct()->pluck('channel')->all());
        $this->assertNull(DB::table('term_candidates')->whereNotNull('first_url')->value('id'));
        $this->assertStringNotContainsString('Liebe Eltern', json_encode(DB::table('term_candidates')->get()));
    }

    public function test_kandidaten_zaehlen_hoch_und_verworfenes_kommt_nicht_wieder(): void
    {
        // #435
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'red@schule.example'));
        $this->post('/admin/einsammeln/text', ['text' => self::TEXT])->assertOk();
        $this->post('/admin/einsammeln/text', ['text' => self::TEXT])->assertOk();
        $this->assertSame(6, DB::table('term_candidates')->count());
        $this->assertSame(2, (int) DB::table('term_candidates')->where('word', 'SSD')->value('count'));

        $ssd = (string) DB::table('term_candidates')->where('word', 'SSD')->value('id');
        $this->post("/admin/kandidaten/{$ssd}/entscheid", ['entscheid' => 'rejected'])->assertRedirect();
        $this->post('/admin/einsammeln/text', ['text' => self::TEXT])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('ergebnis.candidates', 5)->where('ergebnis.verworfen', 1)
                ->where('ergebnis.candidates', fn ($c): bool => collect($c)->every(fn (array $k): bool => $k['abbreviation'] !== 'SSD' && is_string($k['kandidat']))));

        // als Alias eines bestehenden Begriffs
        $this->begriff('SL', 'Schulleitung');
        $bf = (string) DB::table('term_candidates')->where('word', 'BF')->value('id');
        $this->post("/admin/kandidaten/{$bf}/entscheid", ['entscheid' => 'alias', 'begriff' => 'xx'])->assertSessionHasErrors('entscheid');
        $this->post("/admin/kandidaten/{$bf}/entscheid", ['entscheid' => 'alias', 'begriff' => 'sl'])->assertRedirect();
        $this->assertSame('alias', DB::table('term_candidates')->where('id', $bf)->value('status'));
        $this->assertNotNull(DB::table('term_candidates')->where('id', $bf)->value('result_term_id'));
    }

    public function test_text_aus_datei_html_und_word(): void
    {
        // #434: Datei hochladen statt einfügen; nichts wird gespeichert
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'red@schule.example'));
        $html = '<html><head><style>.x{}</style><script>var SHP=1;</script></head><body><p>'.e(self::TEXT).'</p></body></html>';
        $this->post('/admin/einsammeln/text', ['datei' => UploadedFile::fake()->createWithContent('brief.html', $html)])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('admin/curation')->has('ergebnis.candidates', 6)->where('text', fn (string $t): bool => ! str_contains($t, 'var SHP')));

        $docx = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($docx, ZipArchive::OVERWRITE);
        $paragraphs = implode('', array_map(fn (string $line): string => '<w:p><w:r><w:t>'.htmlspecialchars($line).'</w:t></w:r></w:p>', explode("\n", self::TEXT)));
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$paragraphs.'</w:body></w:document>');
        $zip->close();
        $this->post('/admin/einsammeln/text', ['datei' => new UploadedFile($docx, 'brief.docx', null, null, true)])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('ergebnis.candidates', 6));

        $this->post('/admin/einsammeln/text', ['datei' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('datei');
        $this->post('/admin/einsammeln/text', [])->assertSessionHasErrors('text');
    }

    public function test_entwurf_vorausgefuellt_und_pruefbedarf(): void
    {
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'red@schule.example'));
        $this->get('/admin/begriffe/neu?official_abbreviation=SHP&official_name=Schulische%20Heilp%C3%A4dagogik&note=Aus%20Einsammeln')
            ->assertOk()->assertInertia(fn (Assert $p) => $p->where('werte.official_abbreviation', 'SHP')
            ->where('werte.official_name', 'Schulische Heilpädagogik')->where('werte.note', 'Aus Einsammeln'));

        $this->begriff('SL', 'Schulleitung');
        $rules = array_column(QualityCheck::run(), 'count', 'key');
        $this->assertSame(1, $rules['ohne-kurzbeschreibung']);
        $this->assertSame(1, $rules['ohne-herkunft']);
        $this->assertSame(1, $rules['ohne-kategorie']);
        $this->assertSame(0, $rules['abgelaufen']);
    }
}
