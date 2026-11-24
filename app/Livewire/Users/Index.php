<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\UserForm;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * User management (`users.index`, permission `manage-users`): paginated `x-table` with search
 * by name/e-mail and filters by profile and status, plus the create/edit modal (`UserForm`).
 *
 * Every action authorizes `manage-users` on the server.
 */
#[Title('Usuários')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Profile filter (role name); empty means every profile. */
    public string $role = '';

    /** Status filter: `active`, `inactive` or empty for both. */
    public string $status = '';

    /** Whether the create/edit modal is open. */
    public bool $userModal = false;

    public UserForm $form;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-users');
    }

    /**
     * Open the modal to create a user.
     */
    public function create(): void
    {
        $this->authorize('manage-users');

        $this->form->resetForCreation();
        $this->userModal = true;
    }

    /**
     * Open the modal to edit the given user.
     */
    public function edit(int $userId): void
    {
        $this->authorize('manage-users');

        $this->form->setUser(User::query()->with('roles')->findOrFail($userId));
        $this->userModal = true;
    }

    /**
     * Create or update the user from the modal.
     */
    public function save(): void
    {
        $this->authorize('manage-users');

        $isEditing = $this->form->isEditing();

        $this->form->save();

        $this->userModal = false;
        $this->form->resetForCreation();
        unset($this->rows);

        $this->toastSuccess($isEditing ? 'Usuário atualizado.' : 'Usuário criado.');
    }

    /**
     * Go back to the first page whenever a filter changes, ignoring unknown values.
     */
    public function updated(string $property): void
    {
        if ($property === 'role' && ! array_key_exists($this->role, User::ROLE_LABELS)) {
            $this->role = '';
        }

        if ($property === 'status' && ! in_array($this->status, ['active', 'inactive'], true)) {
            $this->status = '';
        }

        if (in_array($property, ['role', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['name', 'email', 'is_active'];
    }

    /**
     * Table headers.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'name', 'label' => 'Nome'],
            ['index' => 'email', 'label' => 'E-mail'],
            ['index' => 'role', 'label' => 'Perfil', 'sortable' => false],
            ['index' => 'is_active', 'label' => 'Ativo'],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * Profile filter options.
     *
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function roleOptions(): array
    {
        $options = [];

        foreach (User::ROLE_LABELS as $name => $label) {
            $options[] = ['label' => $label, 'value' => $name];
        }

        return $options;
    }

    /**
     * Status filter options.
     *
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return [
            ['label' => 'Ativos', 'value' => 'active'],
            ['label' => 'Inativos', 'value' => 'inactive'],
        ];
    }

    /**
     * Users of the current page.
     *
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = User::query()
            ->with('roles')
            ->when($this->role !== '', fn (Builder $query) => $query->role($this->role))
            ->when($this->status !== '', fn (Builder $query) => $query->where('is_active', $this->status === 'active'));

        return $this->paginateTable($query, ['name', 'email']);
    }

    public function render(): View
    {
        return view('livewire.users.index');
    }
}
