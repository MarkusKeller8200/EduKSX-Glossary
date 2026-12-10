<?php

namespace Tests\Feature;

use App\Glossary\GlossaryService;
use App\Glossary\MasterTermLocked;
use App\Models\Category;
use App\Models\Role;
use App\Models\Term;
use App\Support\Settings;
use App\Sync\MasterSync;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/** Abgleich mit dem öffentlichen Glossary (Master, #180, docs/KONZEPT-ABGLEICH.md A1–A11). */
final class AbgleichMasterTest extends TestCase
{
    private const A = '0b6f3a52-6d0e-4f43-9a0e-0d6c1b1a0001';

    private const B = '0b6f3a52-6d0e-4f43-9a0e-0d6c1b1a0002';

    private const C = '0b6f3a52-6d0e-4f43-9a0e-0d6c1b1a0003';

    /** @var array<string, array<mixed>> Antworten des Masters nach Pfad (ohne Abfrage bei /changes) */
    private array $master = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->master = [
            '/api/v1/categories' => ['data' => [
                ['key' => 'schule', 'abbreviation' => null, 'label' => 'Schule', 'name' => 'Schule', 'description' => null, 'url' => null, 'color' => 'blue', 'translations' => []],
                ['key' => 'amt', 'abbreviation' => null, 'label' => 'Amt', 'name' => 'Amt', 'description' => null, 'url' => null, 'color' => 'green', 'translations' => []],
            ]],
            '/api/v1/sources' => ['data' => [
                ['key' => 'vsa', 'abbreviation' => 'VSA', 'label' => 'VSA', 'name' => 'Volksschulamt', 'description' => null, 'url' => null, 'color' => null, 'translations' => []],
            ]],
            '/api/v1/exports?format=json' => ['cursor' => 10, 'release' => 3, 'terms' => [
                $this->payload(self::A, 'SL', 'Schulleitung', 1, ['relations' => [['type' => 'see_also', 'id' => self::B]]]),
                $this->payload(self::B, 'LP', 'Lehrperson', 1),
            ]],
            '/api/v1/changes' => ['data' => [], 'meta' => ['next_cursor' => 10, 'has_more' => false]],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(string $id, string $abbr, string $name, int $revision, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'slug' => strtolower($abbr), 'code' => null,
            'abbreviation' => $abbr, 'name' => $name, 'official_abbreviation' => $abbr, 'official_name' => $name,
            'official_aliases' => [], 'alternative_aliases' => [], 'search_terms' => [],
            'short_description' => "Kurz {$name}", 'description' => null, 'url' => null, 'links' => [],
            'categories' => [['key' => 'schule']], 'sources' => [['key' => 'vsa']],
            'status' => 'current', 'is_active' => true, 'valid_from' => null, 'valid_until' => null,
            'translations' => ['fr' => ['abbreviation' => null, 'name' => "{$name} (fr)", 'short_description' => null, 'description' => null]],
            'revision' => $revision, 'research_basis' => null, 'reviewed_at' => null,
        ];
    }

    /** @return Closure(string): array<mixed> */
    private function fetch(): Closure
    {
        return function (string $path): array {
            $key = str_starts_with($path, '/api/v1/changes') ? '/api/v1/changes' : $path;

            return $this->master[$key] ?? throw new RuntimeException("unbekannter Pfad {$path}");
        };
    }

    private function sync(): MasterSync
    {
        return app(MasterSync::class);
    }

    public function test_erster_abgleich_neu_zuerst_pruefen_dann_einblenden(): void
    {
        $eigene = Category::query()->create(['key' => 'eigene', 'name' => 'Eigene', 'sort_order' => 5]);

        $result = $this->sync()->run(null, $this->fetch());
        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame(2, $result['counts']['neu']);
        $this->assertSame(10, MasterSync::state()['cursor']);

        $a = Term::query()->findOrFail(self::A);
        $this->assertTrue($a->isFromMaster());
        $this->assertTrue($a->is_hidden);   // Vorgabe «zuerst prüfen» (A6)
        $this->assertNull($a->published_revision_id);
        $this->assertSame(1, $a->master_revision);
        $this->assertSame(['schule'], $a->categories()->pluck('key')->all());
        $this->assertSame([self::B], $a->termRelations()->pluck('related_term_id')->all());
        $this->assertSame('Schulleitung (fr)', $a->translations()->where('locale', 'fr')->value('name'));

        // Listen mit Reihenfolge und Farbe wie im Master, eigene danach (A8)
        $this->assertSame([1, 'blue', 'master'], [(int) Category::query()->where('key', 'schule')->value('sort_order'), Category::query()->where('key', 'schule')->value('color'), Category::query()->where('key', 'schule')->value('origin')]);
        $this->assertSame(2, (int) Category::query()->where('key', 'amt')->value('sort_order'));
        $this->assertSame(1005, (int) $eigene->refresh()->sort_order);

        // ausgeblendet: nirgends öffentlich (A5)
        $this->getJson('/api/v1/terms/'.self::A)->assertNotFound();
        $this->get('/g/'.$a->code)->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/exports?format=json')->json('terms'));

        // einblenden durch die Redaktion; in der Administration mit Hinweis
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'redaktion@example.org'));
        $this->get('/admin/abgleich')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/master-sync')
            ->has('begriffe', 2)->where('begriffe.0.ausgeblendet', true));
        $this->post('/admin/abgleich/sichtbarkeit', ['ids' => [self::A], 'ausblenden' => false])->assertRedirect()->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertFalse($a->is_hidden);
        $this->assertNotNull($a->published_revision_id);
        $this->getJson('/api/v1/terms/'.self::A)->assertOk()->assertJsonPath('data.code', $a->code);
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'terms')->where('subject_id', self::A)->exists());

        // wieder ausblenden
        $this->post('/admin/abgleich/sichtbarkeit', ['ids' => [self::A], 'ausblenden' => true])->assertRedirect();
        $this->assertNull($a->refresh()->published_revision_id);
        $this->getJson('/api/v1/terms/'.self::A)->assertNotFound();
    }

    public function test_aenderungen_zurueckgezogen_und_zusammengefuehrt_folgen_dem_master(): void
    {
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['abgleich.mode' => 'show_new']);
        $this->assertTrue($this->sync()->run(null, $this->fetch())['ok']);
        $this->assertNotNull(Term::query()->findOrFail(self::A)->published_revision_id);   // sofort anzeigen

        $this->master['/api/v1/changes'] = ['data' => [
            ['cursor' => 11, 'action' => 'published', 'term_id' => self::A, 'revision' => 2, 'merged_into' => null,
                'term' => $this->payload(self::A, 'SL', 'Schulleitung', 2, ['short_description' => 'Neu beschrieben'])],
            ['cursor' => 12, 'action' => 'published', 'term_id' => self::C, 'revision' => 1, 'merged_into' => null,
                'term' => $this->payload(self::C, 'SLP', 'Schulleitungsperson', 1)],
            ['cursor' => 13, 'action' => 'merged', 'term_id' => self::C, 'revision' => null, 'merged_into' => self::A, 'term' => null],
            ['cursor' => 14, 'action' => 'unpublished', 'term_id' => self::B, 'revision' => null, 'merged_into' => null, 'term' => null],
        ], 'meta' => ['next_cursor' => 14, 'has_more' => false]];

        $result = $this->sync()->run(null, $this->fetch());
        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame(14, MasterSync::state()['cursor']);

        $a = Term::query()->findOrFail(self::A);
        $this->assertSame('Neu beschrieben', $a->short_description);
        $this->assertSame(2, $a->master_revision);
        $this->getJson('/api/v1/terms/'.self::A)->assertOk()->assertJsonPath('data.short_description', 'Neu beschrieben');

        $this->assertSame(self::A, Term::query()->findOrFail(self::C)->merged_into_id);
        $b = Term::query()->findOrFail(self::B);
        $this->assertNull($b->published_revision_id);
        $this->assertNull($b->master_revision);
        $this->assertFalse($b->is_hidden);   // Wahl der Instanz bleibt

        // einblenden bringt einen im Master zurückgezogenen Begriff nicht zurück
        $this->sync()->setHidden([$b], true, null);
        $this->sync()->setHidden([$b->refresh()], false, null);
        $this->assertNull($b->refresh()->published_revision_id);
    }

    public function test_master_begriffe_sind_schreibgeschuetzt_eigene_bleiben(): void
    {
        $glossary = app(GlossaryService::class);
        $own = $glossary->publish($glossary->save(null, ['official_abbreviation' => 'EIG', 'official_name' => 'Eigener Begriff'], null, true), null);
        $this->sync()->run(null, $this->fetch());
        $a = Term::query()->findOrFail(self::A);

        try {
            $glossary->save($a, ['short_description' => 'lokal geändert'], null, true);
            $this->fail('Master-Begriff liess sich ändern');
        } catch (MasterTermLocked) {
            $this->assertSame('Kurz Schulleitung', $a->refresh()->short_description);
        }

        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->get('/admin/begriffe/'.self::A.'/bearbeiten')->assertRedirect('/admin/begriffe/'.self::A);
        $this->put('/admin/begriffe/'.self::A, ['official_abbreviation' => 'X', 'official_name' => 'X'])->assertSessionHasErrors();
        $this->post('/admin/begriffe/veroeffentlichen', ['ids' => [self::A]])->assertRedirect();
        $this->assertNull($a->refresh()->published_revision_id);   // nur über «Abgleich» einblenden
        $this->get('/admin/begriffe/'.self::A)->assertInertia(fn (Assert $p) => $p->where('begriff.aus_master', true)->where('begriff.ausgeblendet', true));

        // eigener Begriff unverändert und weiter öffentlich
        $this->assertSame('local', $own->refresh()->origin);
        $this->getJson('/api/v1/terms/'.$own->id)->assertOk();
    }

    public function test_fehler_aendert_nichts_und_wird_gemeldet(): void
    {
        $this->sync()->run(null, $this->fetch());
        $this->master['/api/v1/changes'] = ['data' => [
            ['cursor' => 11, 'action' => 'published', 'term_id' => self::B, 'revision' => 2, 'merged_into' => null,
                'term' => $this->payload(self::B, 'LP', 'Lehrperson', 2, ['short_description' => 'geändert'])],
        ], 'meta' => ['next_cursor' => 11, 'has_more' => true]];
        // die zweite Seite scheitert: auch die erste bleibt ungeschehen (A11)
        $calls = 0;
        $fetch = function (string $path) use (&$calls): array {
            if (str_starts_with($path, '/api/v1/changes') && ++$calls > 1) {
                throw new RuntimeException('Master nicht erreichbar.');
            }

            return ($this->fetch())($path);
        };

        $result = $this->sync()->run(null, $fetch);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Master nicht erreichbar', $result['message']);
        $this->assertSame('Kurz Lehrperson', Term::query()->findOrFail(self::B)->short_description);
        $this->assertSame(10, MasterSync::state()['cursor']);
        $this->assertFalse(MasterSync::state()['ok']);
    }

    public function test_nur_auf_einer_instanz(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        Settings::set($dev, ['sync.role' => 'master']);
        $this->assertFalse(MasterSync::available());
        $this->expectException(InvalidArgumentException::class);
        Settings::set($dev, ['abgleich.enabled' => true]);
    }

    public function test_befehl_ohne_einschalten_tut_nichts(): void
    {
        $this->artisan('glossary:abgleich')->assertSuccessful()->expectsOutputToContain('ausgeschaltet');
        $this->assertSame(0, Term::query()->count());
    }
}
