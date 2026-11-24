<?php

use App\Livewire\Users\Index;
use App\Models\User;
use Livewire\Livewire;

test('admin sees the users page with name, e-mail, profile and status columns', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
    User::factory()->operacional()->inactive()->create(['name' => 'Otto Operacional', 'email' => 'otto@example.com']);

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee(['Nome', 'E-mail', 'Perfil', 'Ativo'])
        ->assertSee('Otto Operacional')
        ->assertSee('otto@example.com')
        ->assertSee('Operacional')
        ->assertSee('Inativo');
});

test('search filters users by name or e-mail', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
    User::factory()->financeiro()->create(['name' => 'Fabio Financeiro', 'email' => 'fabio@example.com']);
    User::factory()->operacional()->create(['name' => 'Otto Operacional', 'email' => 'otto@loja.com']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('search', 'fabio')
        ->assertSee('Fabio Financeiro')
        ->assertDontSee('Otto Operacional')
        ->set('search', 'loja.com')
        ->assertSee('Otto Operacional')
        ->assertDontSee('Fabio Financeiro');
});

test('profile and status filters narrow the list', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
    User::factory()->financeiro()->create(['name' => 'Fabio Financeiro']);
    User::factory()->operacional()->inactive()->create(['name' => 'Otto Operacional']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('role', 'financeiro')
        ->assertSee('Fabio Financeiro')
        ->assertDontSee('Otto Operacional')
        ->set('role', '')
        ->set('status', 'inactive')
        ->assertSee('Otto Operacional')
        ->assertDontSee('Fabio Financeiro');
});

test('users without manage-users cannot mount the component', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->assertForbidden();
});
