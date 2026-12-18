<?php

namespace App\Models;

use EduKSX\Core\Service\ServiceAccountAudit as CoreServiceAccountAudit;

/**
 * Protokoll der Servicekonten (#47): Anlage, Token, Widerruf, Sperre und Zugriffe mit Ergebnis. Nur anfügen;
 * `event_id` und Unveränderlichkeit kommen seit #697 aus eduksx/core (`EduKSX\Core\Service\ServiceAccountAudit`).
 */
class ServiceAccountAudit extends CoreServiceAccountAudit {}
