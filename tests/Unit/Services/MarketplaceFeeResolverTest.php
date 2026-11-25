<?php

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Services\Pricing\MarketplaceFeeResolver;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->account = MarketplaceAccount::factory()->create();

    $this->januaryFee = MarketplaceFee::factory()->for($this->account)->create(['effective_from' => '2026-01-01']);
    $this->juneFee = MarketplaceFee::factory()->for($this->account)->create(['effective_from' => '2026-06-01']);

    MarketplaceFee::factory()->create(['effective_from' => '2026-03-01']);
});

test('returns the fee effective on the most recent date before the given one', function () {
    $fee = app(MarketplaceFeeResolver::class)->forAccount($this->account, CarbonImmutable::parse('2026-03-15'));

    expect($fee?->id)->toBe($this->januaryFee->id);
});

test('returns the fee that starts exactly on the given date', function () {
    $fee = app(MarketplaceFeeResolver::class)->forAccount($this->account, CarbonImmutable::parse('2026-06-01 10:30:00'));

    expect($fee?->id)->toBe($this->juneFee->id);
});

test('returns null when the date is before every fee', function () {
    $fee = app(MarketplaceFeeResolver::class)->forAccount($this->account, CarbonImmutable::parse('2025-12-31'));

    expect($fee)->toBeNull();
});
