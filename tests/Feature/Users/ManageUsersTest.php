<?php

use App\Livewire\Users\Index;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

test('admin creates a user with the financeiro profile', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('create')
        ->assertSet('userModal', true)
        ->set('form.name', 'Fabiana Lima')
        ->set('form.email', 'Fabiana@Example.com')
        ->set('form.password', 'senha-inicial')
        ->set('form.role', 'financeiro')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('userModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Usuário criado.');

    $user = User::query()->where('email', 'fabiana@example.com')->sole();

    expect($user->name)->toBe('Fabiana Lima')
        ->and($user->is_active)->toBeTrue()
        ->and($user->getRoleNames()->all())->toBe(['financeiro'])
        ->and(Hash::check('senha-inicial', $user->password))->toBeTrue();
});

test('duplicate e-mail fails validation', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'repetido@example.com']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('create')
        ->set('form.name', 'Outra Pessoa')
        ->set('form.email', 'repetido@example.com')
        ->set('form.password', 'senha-inicial')
        ->set('form.role', 'operacional')
        ->call('save')
        ->assertHasErrors(['form.email' => 'unique'])
        ->assertSet('userModal', true);

    expect(User::query()->where('email', 'repetido@example.com')->count())->toBe(1);
});

test('password shorter than 8 characters fails validation', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('create')
        ->set('form.name', 'Pessoa')
        ->set('form.email', 'pessoa@example.com')
        ->set('form.password', '1234567')
        ->set('form.role', 'operacional')
        ->call('save')
        ->assertHasErrors(['form.password' => 'min']);

    expect(User::query()->where('email', 'pessoa@example.com')->exists())->toBeFalse();
});

test('password and profile are required on creation', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('create')
        ->set('form.name', 'Pessoa')
        ->set('form.email', 'pessoa@example.com')
        ->call('save')
        ->assertHasErrors(['form.password' => 'required', 'form.role' => 'required']);
});

test('password is optional when editing', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->operacional()->create();
    $originalHash = $user->password;

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $user->id)
        ->assertSet('form.role', 'operacional')
        ->set('form.name', 'Nome Novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Nome Novo')
        ->and($user->fresh()->password)->toBe($originalHash);
});

test('admin cannot deactivate themselves', function () {
    $admin = User::factory()->admin()->create();

    $component = Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $admin->id)
        ->set('form.is_active', false)
        ->call('save')
        ->assertHasErrors('form.is_active')
        ->assertNotDispatched('ts-ui:toast');

    expect($component->errors()->first('form.is_active'))->toBe('Você não pode desativar a si mesmo.');

    expect($admin->fresh()->is_active)->toBeTrue();
});

test('admin cannot remove their own admin profile', function () {
    $admin = User::factory()->admin()->create();

    $component = Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $admin->id)
        ->set('form.role', 'financeiro')
        ->call('save')
        ->assertHasErrors('form.role');

    expect($component->errors()->first('form.role'))->toBe('Você não pode remover o seu próprio perfil Admin.');

    expect($admin->fresh()->getRoleNames()->all())->toBe(['admin']);
});

test('admin can deactivate another user and change their profile with syncRoles', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->operacional()->create();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $user->id)
        ->set('form.role', 'financeiro')
        ->set('form.is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    $user = $user->fresh();

    expect($user->is_active)->toBeFalse()
        ->and($user->getRoleNames()->all())->toBe(['financeiro']);
});

test('financeiro calling the Livewire actions gets 403', function (string $action) {
    $admin = User::factory()->admin()->create();
    $financeiro = User::factory()->financeiro()->create();
    $target = User::factory()->operacional()->create();

    $component = Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $target->id)
        ->set('form.role', 'financeiro');

    $this->actingAs($financeiro);

    $arguments = $action === 'edit' ? [$target->id] : [];

    $component->call($action, ...$arguments)->assertForbidden();

    expect($target->fresh()->getRoleNames()->all())->toBe(['operacional']);
})->with(['create', 'edit', 'save']);

test('financeiro cannot use the users component', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->assertForbidden();
});

test('editing a user records the changes in the activity log', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->operacional()->create(['name' => 'Nome Antigo']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('edit', $user->id)
        ->set('form.name', 'Nome Novo')
        ->set('form.role', 'financeiro')
        ->call('save')
        ->assertHasNoErrors();

    $activities = Activity::query()->forSubject($user)->forEvent('updated')->get();

    expect($activities->pluck('attribute_changes')->map->toArray()->all())->toContain(
        ['attributes' => ['name' => 'Nome Novo'], 'old' => ['name' => 'Nome Antigo']],
        ['attributes' => ['role' => 'financeiro'], 'old' => ['role' => 'operacional']],
    )->and($activities->every(fn (Activity $activity): bool => $activity->causer?->is($admin) ?? false))->toBeTrue();
});
