<?php

use App\Models\User;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\TableControlsFixture;

test('sorting by a column outside the allowlist is ignored', function () {
    User::factory()->create(['name' => 'Bruno', 'email' => 'a@example.com']);
    User::factory()->create(['name' => 'Ana', 'email' => 'b@example.com']);

    Livewire::test(TableControlsFixture::class)
        ->assertSet('sort', ['column' => 'name', 'direction' => 'asc'])
        ->call('sortBy', 'password')
        ->assertSet('sort', ['column' => 'name', 'direction' => 'asc'])
        ->set('sort', ['column' => 'password', 'direction' => 'desc'])
        ->assertSet('sort', ['column' => 'name', 'direction' => 'asc'])
        ->set('sort', ['column' => 'name; drop table users', 'direction' => 'asc'])
        ->assertSet('sort', ['column' => 'name', 'direction' => 'asc'])
        ->assertSeeInOrder(['Ana', 'Bruno']);
});

test('sorting by an allowed column orders the rows and toggles direction', function () {
    User::factory()->create(['name' => 'Ana', 'email' => 'z@example.com']);
    User::factory()->create(['name' => 'Bruno', 'email' => 'a@example.com']);

    Livewire::test(TableControlsFixture::class)
        ->set('sort', ['column' => 'email', 'direction' => 'asc'])
        ->assertSeeInOrder(['Bruno', 'Ana'])
        ->call('sortBy', 'name')
        ->assertSet('sort', ['column' => 'name', 'direction' => 'asc'])
        ->call('sortBy', 'name')
        ->assertSet('sort', ['column' => 'name', 'direction' => 'desc'])
        ->assertSeeInOrder(['Bruno', 'Ana']);
});

test('search filters the rows by any searchable column', function () {
    User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@example.com']);
    User::factory()->create(['name' => 'Bruno Lima', 'email' => 'bruno@loja.com']);

    Livewire::test(TableControlsFixture::class)
        ->set('search', 'souza')
        ->assertSee('Ana Souza')
        ->assertDontSee('Bruno Lima')
        ->set('search', 'LOJA.COM')
        ->assertSee('Bruno Lima')
        ->assertDontSee('Ana Souza')
        ->set('search', '%')
        ->assertDontSee('Ana Souza')
        ->assertDontSee('Bruno Lima');
});

test('pagination defaults to 15 rows and searching goes back to the first page', function () {
    User::factory()->count(16)->create();

    $component = Livewire::test(TableControlsFixture::class)
        ->assertSet('quantity', 15);

    expect($component->instance()->rows->perPage())->toBe(15)
        ->and($component->instance()->rows->count())->toBe(15);

    $component->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->set('search', 'a')
        ->assertSet('paginators.page', 1)
        ->set('quantity', 7)
        ->assertSet('quantity', 15);
});

test('toasts are dispatched with the standard success and error types', function () {
    Livewire::test(TableControlsFixture::class)
        ->call('saved')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Salvo com sucesso.')
        ->call('failed')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'error' && $params['title'] === 'Falha ao salvar.');
});
