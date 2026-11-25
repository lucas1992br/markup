<?php

namespace App\Services\Costs;

use App\Models\Product;
use DomainException;

/**
 * Raised when the cost of a kit is requested but the kit has no components to sum.
 */
class KitWithoutComponentsException extends DomainException
{
    /**
     * Build the exception for the given kit.
     */
    public static function for(Product $kit): self
    {
        return new self("O kit {$kit->sku} não possui componentes.");
    }
}
