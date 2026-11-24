<?php

namespace Tests\Concerns;

use Database\Seeders\LookupSeeder;
use Database\Seeders\RolePermissionSeeder;

/**
 * Seeds the reference data that models and factories resolve at runtime:
 * the lookup tables (via `fromSlug`) and the roles/permissions matrix.
 */
trait SeedsLookups
{
    /**
     * Seed the lookups and roles before each test (called by Laravel's `setUpTraits`).
     */
    protected function setUpSeedsLookups(): void
    {
        $this->seed([LookupSeeder::class, RolePermissionSeeder::class]);
    }
}
