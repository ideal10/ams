<?php

namespace App\Services\Identity;

/**
 * What came of giving a Financiero user to an account.
 */
enum LinkOutcome
{
    case Linked;

    /** The user belongs to another account, of the same person as far as its number tells. */
    case TakenByAnother;

    /** The account already has another user in that entity. */
    case AlreadyHasOne;

    /** Its number or its state is not the one the proof was checked against. */
    case AccountChanged;
}
