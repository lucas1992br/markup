<?php

namespace App\Imports\Exceptions;

use App\Models\Marketplace;
use RuntimeException;

/**
 * No importer is registered for the marketplace of the account being imported.
 */
class ImporterNotAvailableException extends RuntimeException
{
    /**
     * Build the exception for the given marketplace.
     */
    public static function forMarketplace(Marketplace $marketplace): self
    {
        return new self("Importador ainda não disponível para {$marketplace->name}.");
    }
}
