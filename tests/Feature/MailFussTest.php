<?php

namespace Tests\Feature;

use EduKSX\Core\Mail\TestMail;
use Tests\TestCase;

/** Fuss der Mails auf Deutsch und passend zu den Lizenzen statt «All rights reserved.» (#664). */
final class MailFussTest extends TestCase
{
    public function test_fuss_nennt_lizenzen_statt_all_rights_reserved(): void
    {
        $html = (new TestMail('Standard'))->render();

        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringContainsString('Inhalte unter CC BY 4.0, Quellcode unter AGPL-3.0.', $html);
    }
}
