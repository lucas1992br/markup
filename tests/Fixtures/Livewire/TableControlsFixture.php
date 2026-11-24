<?php

namespace Tests\Fixtures\Livewire;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Minimal listing over users exercising WithTableControls and InteractsWithToasts.
 */
class TableControlsFixture extends Component
{
    use InteractsWithToasts, WithTableControls;

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['name', 'email'];
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        return $this->paginateTable(User::query(), ['name', 'email']);
    }

    public function saved(): void
    {
        $this->toastSuccess();
    }

    public function failed(): void
    {
        $this->toastError('Falha ao salvar.');
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @foreach ($this->rows as $row)
                    <span wire:key="row-{{ $row->id }}">{{ $row->name }}</span>
                @endforeach
            </div>
            BLADE;
    }
}
