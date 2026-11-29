<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    /** Credits bought. Positive. */
    case Purchase = 'purchase';

    /** The estimate's maximum, reserved when a generation is submitted. Zero or negative. */
    case Hold = 'hold';

    /** The hold given back once the generation finishes, whatever the outcome. Positive. */
    case Release = 'release';

    /** The actual cost plus markup, only for a succeeded generation. Zero or negative. */
    case Charge = 'charge';
}
