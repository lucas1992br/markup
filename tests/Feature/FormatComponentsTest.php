<?php

test('money component renders pt_BR currency', function () {
    $this->blade('<x-money :value="$value" />', ['value' => '1234.5'])
        ->assertSee('R$ 1.234,50')
        ->assertDontSee('text-red-600', false);
});

test('money component renders negative values with sign in red', function () {
    $this->blade('<x-money :value="$value" />', ['value' => -10])
        ->assertSee('-R$ 10,00')
        ->assertSee('text-red-600', false);
});

test('percent component renders pt_BR percentage', function () {
    $this->blade('<x-percent :value="$value" />', ['value' => '0.1500'])
        ->assertSee('15,00%')
        ->assertDontSee('text-red-600', false);
});

test('percent component renders negative values in red', function () {
    $this->blade('<x-percent :value="$value" />', ['value' => '-0.0525'])
        ->assertSee('-5,25%')
        ->assertSee('text-red-600', false);
});

test('components render dash for null', function () {
    $this->blade('<x-money :value="null" /> <x-percent :value="null" />')
        ->assertSee('—');
});
