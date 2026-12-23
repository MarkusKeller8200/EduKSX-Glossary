<?php

namespace App\Access\Service;

use App\Access\Schema2\AccessSwitchMail;
use App\Mail\ServiceResponsibleLostNotice;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Service\ServiceAccountResponsibleLost;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Meldung an den Plattformbetrieb, wenn ein Servicekonto keine verantwortliche Person mit Zugang mehr hat (Core E108, MX15,
 * Auflage 130). Die Mail nennt nur das Servicekonto, nie die Person.
 */
final class ResponsibleLostNotice
{
    public static function handle(ServiceAccountResponsibleLost $event): void
    {
        $recipients = MailConnections::configured() ? AccessSwitchMail::recipients() : [];
        if ($recipients === []) {
            Log::warning('Meldung «Servicekonto ohne verantwortliche Person» nicht versendet: kein Mailversand oder keine Empfänger');

            return;
        }
        foreach ($recipients as $address) {
            try {
                Mail::to($address)->send(new ServiceResponsibleLostNotice($event->serviceAccountId, $event->suspended, $event->until));
            } catch (Throwable $e) {
                Log::warning('Mail «Servicekonto ohne verantwortliche Person» fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }
}
