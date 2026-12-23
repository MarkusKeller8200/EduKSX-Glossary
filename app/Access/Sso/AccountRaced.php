<?php

namespace App\Access\Sso;

use RuntimeException;

/** Zwei erste Anmeldungen gleichzeitig: Konto oder Adresse gibt es seit eben; die nächste Anmeldung entscheidet neu (#185). */
final class AccountRaced extends RuntimeException {}
