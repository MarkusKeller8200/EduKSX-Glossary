<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use EduKSX\Core\Service\ServiceAccountToken as CoreServiceAccountToken;

/**
 * Token eines Servicekontos (#47): nur der SHA-256-Hash wird gespeichert, der Klartext einmal angezeigt. Felder und
 * Regeln kommen seit #697 aus eduksx/core (`EduKSX\Core\Service\ServiceAccountToken`); `account` liefert das Modell
 * des Glossary (Konfiguration `eduksx.service_accounts.models`).
 *
 * @property CarbonImmutable|null $created_at
 * @property-read ServiceAccount $account
 */
class ServiceAccountToken extends CoreServiceAccountToken {}
