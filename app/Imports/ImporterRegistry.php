<?php

namespace App\Imports;

use App\Imports\Contracts\MarketplaceImporter;
use App\Imports\Exceptions\ImporterNotAvailableException;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;

/**
 * Resolves the spreadsheet importer of a store account by its marketplace. Importers are checked
 * in registration order; the first one supporting the marketplace wins.
 */
class ImporterRegistry
{
    /**
     * @var list<MarketplaceImporter>
     */
    private array $importers = [];

    /**
     * @param  iterable<int, MarketplaceImporter>  $importers
     */
    public function __construct(iterable $importers = [])
    {
        foreach ($importers as $importer) {
            $this->register($importer);
        }
    }

    /**
     * Add an importer to the registry.
     */
    public function register(MarketplaceImporter $importer): static
    {
        $this->importers[] = $importer;

        return $this;
    }

    /**
     * Resolve the importer of the account marketplace.
     *
     * @throws ImporterNotAvailableException when no importer supports the marketplace.
     */
    public function forAccount(MarketplaceAccount $account): MarketplaceImporter
    {
        return $this->forMarketplace($account->marketplace);
    }

    /**
     * Resolve the importer of the given marketplace.
     *
     * @throws ImporterNotAvailableException when no importer supports the marketplace.
     */
    public function forMarketplace(Marketplace $marketplace): MarketplaceImporter
    {
        foreach ($this->importers as $importer) {
            if ($importer->supports($marketplace)) {
                return $importer;
            }
        }

        throw ImporterNotAvailableException::forMarketplace($marketplace);
    }
}
