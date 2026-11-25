<?php

namespace App\Observers;

use App\Models\Listing;
use App\Services\Catalog\PendingItemLinker;

/**
 * Links the already imported pending items whenever a listing starts matching them: on creation
 * and when its account, `listing_code` or `variation` change (US-2.4, US-4.1).
 */
class ListingObserver
{
    public function __construct(private readonly PendingItemLinker $linker) {}

    /**
     * Handle the Listing "created" event.
     */
    public function created(Listing $listing): void
    {
        $this->linker->linkListing($listing);
    }

    /**
     * Handle the Listing "updated" event.
     */
    public function updated(Listing $listing): void
    {
        if ($listing->wasChanged(['marketplace_account_id', 'listing_code', 'variation'])) {
            $this->linker->linkListing($listing);
        }
    }
}
