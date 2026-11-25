<?php

use App\Jobs\ProcessOrderImport;
use App\Livewire\Imports\Show;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\ImportStatus;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
});

test('shows the import summary, failure message and its errors', function () {
    $import = Import::factory()->failed()->create(['original_filename' => 'vendas-abril.xlsx']);
    ImportError::factory()->for($import)->create(['row_number' => 7, 'message' => 'Valor bruto ausente.', 'row_data' => ['pedido' => 'PED-77']]);
    ImportError::factory()->create(['message' => 'Erro de outra importação']);

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('imports.show', $import))
        ->assertOk()
        ->assertSeeLivewire(Show::class)
        ->assertSee('vendas-abril.xlsx')
        ->assertSee('Planilha em formato não reconhecido.')
        ->assertSee('Valor bruto ausente.')
        ->assertSee('PED-77')
        ->assertDontSee('Erro de outra importação');
});

test('errors are paginated 25 per page', function () {
    $import = Import::factory()->completed()->create();
    ImportError::factory()->for($import)->count(30)->sequence(fn ($sequence) => ['row_number' => $sequence->index + 2])->create();

    $component = Livewire::actingAs(User::factory()->financeiro()->create())->test(Show::class, ['import' => $import]);

    $errors = $component->instance()->importErrors;
    expect($errors->perPage())->toBe(25)
        ->and($errors->count())->toBe(25)
        ->and($errors->total())->toBe(30);
});

function reprocessButtonHtml(string $html): string
{
    preg_match('/<button[^>]*data-test="reprocess-import"[^>]*>/', $html, $matches);

    return $matches[0] ?? '';
}

test('reprocessing calls ReprocessImport, clears the errors and queues the import again', function () {
    $import = Import::factory()->completed()->create(['error_rows' => 2]);
    Storage::disk('local')->put($import->file_path, 'xlsx');
    ImportError::factory()->for($import)->count(2)->create();

    $component = Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Show::class, ['import' => $import]);

    expect(reprocessButtonHtml($component->html()))->not->toBe('')->not->toMatch('/\sdisabled[\s=>]/');

    $component->call('confirmReprocess')
        ->assertDispatched('ts-ui:dialog')
        ->call('reprocess')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success');

    expect($import->fresh())
        ->importStatus->slug->toBe(ImportStatus::PENDING)
        ->error_rows->toBe(0)
        ->and($import->errors()->count())->toBe(0);
    Queue::assertPushed(ProcessOrderImport::class, fn (ProcessOrderImport $job): bool => $job->import->is($import));
});

test('reprocessing is disabled while the import is pending or processing', function (string $state) {
    $import = Import::factory()->{$state}()->create();
    Storage::disk('local')->put($import->file_path, 'xlsx');
    ImportError::factory()->for($import)->create();

    $component = Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Show::class, ['import' => $import]);

    expect($component->instance()->canReprocess)->toBeFalse()
        ->and(reprocessButtonHtml($component->html()))->toMatch('/\sdisabled[\s=>]/');

    $component->call('reprocess')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'error')
        ->assertNotDispatched('ts-ui:dialog');

    expect($import->errors()->count())->toBe(1);
    Queue::assertNothingPushed();
})->with(['pending', 'processing']);

test('operacional cannot open the import detail', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('imports.show', Import::factory()->create()))
        ->assertForbidden();
});
