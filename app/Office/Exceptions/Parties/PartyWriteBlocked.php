<?php

namespace App\Office\Exceptions\Parties;

use App\Exceptions\TranslatableException;

/**
 * A party could not be written: the feature is off, the entity's Financiero
 * cannot take it, Financiero is unreachable or refused it, or it changed
 * there first. Nothing was written in AMS. Reads keep working.
 */
class PartyWriteBlocked extends TranslatableException {}
