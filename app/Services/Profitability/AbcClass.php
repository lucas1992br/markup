<?php

namespace App\Services\Profitability;

/**
 * Class of a SKU in the ABC curve by contribution margin (US-5.4).
 */
enum AbcClass: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
}
