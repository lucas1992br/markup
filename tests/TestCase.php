<?php

namespace Tests;

use App\Models\LookupModel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Forget cached lookups: ids change between tests because sequences survive the rolled-back transaction.
     */
    protected function setUp(): void
    {
        LookupModel::flushSlugCache();

        parent::setUp();
    }
}
