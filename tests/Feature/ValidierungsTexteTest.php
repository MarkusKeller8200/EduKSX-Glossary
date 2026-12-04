<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Deutsche Meldungen der Standardregeln (#612, Befund aus dem Pentest #578). */
final class ValidierungsTexteTest extends TestCase
{
    public function test_meldungen_sind_deutsch_statt_schluessel(): void
    {
        $messages = Validator::make(['email' => '', 'text' => str_repeat('x', 11)], ['email' => 'required', 'text' => 'max:10'])->errors()->all();
        $this->assertSame(['E-Mail-Adresse ist ein Pflichtfeld.', 'Text darf höchstens 10 Zeichen lang sein.'], $messages);
    }

    public function test_import_zu_grosse_datei(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/import', ['datei' => UploadedFile::fake()->create('gross.xlsx', 6000)])
            ->assertSessionHasErrors(['datei' => 'Die Datei darf höchstens 5120 KB gross sein.']);
    }
}
