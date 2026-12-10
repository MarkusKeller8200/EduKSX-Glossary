<?php

namespace App\Glossary;

use InvalidArgumentException;

/**
 * Begriff aus dem Master (#180, docs/KONZEPT-ABGLEICH.md A3): in der Instanz schreibgeschützt. Änderungen gehören in
 * den Master (z. B. als Vorschlag dort); angezeigt bzw. ausgeblendet wird er unter «Abgleich».
 */
final class MasterTermLocked extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('Der Begriff stammt aus dem öffentlichen Glossary und ist hier schreibgeschützt. Änderungen bitte dort vorschlagen; ein- oder ausblenden unter «Abgleich».');
    }
}
