<?php

use App\Jobs\ProcessOrderImport;
use App\Livewire\Imports\Index;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\MarketplaceAccount;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Fixtures\Imports\FixtureSpreadsheet;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
});

function validOrdersUpload(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('pedidos-marco.xlsx', file_get_contents(FixtureSpreadsheet::path('pedidos-validos.xlsx')));
}

test('financeiro uploads an xlsx and a pending import is queued', function () {
    $user = User::factory()->financeiro()->create();
    $account = MarketplaceAccount::factory()->create(['store_name' => 'Loja Azul']);

    Livewire::actingAs($user)
        ->test(Index::class)
        ->call('create')
        ->assertSet('importModal', true)
        ->set('form.marketplace_account_id', $account->id)
        ->set('form.file', validOrdersUpload())
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('importModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Importação enfileirada')
        ->assertSee('pedidos-marco.xlsx')
        ->assertSee('Loja Azul')
        ->assertSeeHtml('data-test="import-status-'.ImportStatus::PENDING.'"');

    $import = Import::query()->sole();
    expect($import)
        ->user_id->toBe($user->id)
        ->marketplace_account_id->toBe($account->id)
        ->original_filename->toBe('pedidos-marco.xlsx')
        ->importStatus->slug->toBe(ImportStatus::PENDING);
    Queue::assertPushed(ProcessOrderImport::class);
});

test('a csv file is rejected', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('form.marketplace_account_id', MarketplaceAccount::factory()->create()->id)
        ->set('form.file', UploadedFile::fake()->createWithContent('pedidos.csv', "pedido;valor\nPED-1;10,00\n"))
        ->call('save')
        ->assertHasErrors(['form.file' => 'mimes'])
        ->assertSee('Envie uma planilha no formato .xlsx.');

    expect(Import::query()->count())->toBe(0);
});

test('files larger than 20 MB are rejected', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('form.marketplace_account_id', MarketplaceAccount::factory()->create()->id)
        ->set('form.file', UploadedFile::fake()->create('pedidos.xlsx', 20481))
        ->call('save')
        ->assertHasErrors('form.file');

    expect(Import::query()->count())->toBe(0);
});

test('the account is required and must be active', function () {
    $inactiveAccount = MarketplaceAccount::factory()->inactive()->create(['store_name' => 'Loja Inativa']);

    $component = Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('form.file', validOrdersUpload())
        ->call('save')
        ->assertHasErrors(['form.marketplace_account_id' => 'required'])
        ->set('form.marketplace_account_id', $inactiveAccount->id)
        ->call('save')
        ->assertHasErrors(['form.marketplace_account_id' => 'exists']);

    expect(array_column($component->instance()->accountOptions, 'value'))->not->toContain($inactiveAccount->id)
        ->and(Import::query()->count())->toBe(0);
});

test('operacional cannot open the imports page', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('imports.index'))
        ->assertForbidden();
});

test('the page polls only while some import is pending or processing', function (string $state, bool $polls) {
    Import::factory()->completed()->create();
    Import::factory()->{$state}()->create();

    $response = $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('imports.index'))
        ->assertOk();

    $polls
        ? $response->assertSee('wire:poll.5s', false)
        : $response->assertDontSee('wire:poll.5s', false);
})->with([
    'pendente' => ['pending', true],
    'processando' => ['processing', true],
    'concluida' => ['completed', false],
    'falhou' => ['failed', false],
]);
