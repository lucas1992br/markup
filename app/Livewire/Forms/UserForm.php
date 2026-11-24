<?php

namespace App\Livewire\Forms;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of a user: name, unique e-mail, initial password (required only on
 * creation), exactly one profile (spatie role) and active flag.
 *
 * The signed-in Admin can neither deactivate themselves nor drop their own `admin` profile.
 */
class UserForm extends Form
{
    /** User being edited; null while creating. */
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = '';

    public bool $is_active = true;

    /**
     * Fill the form with an existing user for editing.
     */
    public function setUser(User $user): void
    {
        $this->resetErrorBag();

        $this->user = $user;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = $user->roleName() ?? '';
        $this->is_active = $user->is_active;
    }

    /**
     * Clear the form for a new user.
     */
    public function resetForCreation(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    /**
     * Whether the form edits an existing user.
     */
    public function isEditing(): bool
    {
        return $this->user !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($this->user?->id),
            ],
            'password' => $this->isEditing()
                ? ['nullable', 'string', 'min:8']
                : ['required', 'string', 'min:8'],
            'role' => [
                'required',
                Rule::in(array_keys(User::ROLE_LABELS)),
                $this->keepsOwnAdminProfile(...),
            ],
            'is_active' => ['boolean', $this->keepsSelfActive(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nome',
            'email' => 'e-mail',
            'password' => 'senha',
            'role' => 'perfil',
            'is_active' => 'ativo',
        ];
    }

    /**
     * Validate and persist the user (create or update), applying the profile with `syncRoles`.
     */
    public function save(): User
    {
        $this->email = Str::lower(trim($this->email));

        $this->validate();

        $user = DB::transaction(function (): User {
            $user = $this->user ?? new User;

            $user->fill([
                'name' => $this->name,
                'email' => $this->email,
                'is_active' => $this->is_active,
            ]);

            if ($this->password !== '') {
                $user->password = $this->password;
            }

            $user->save();

            $this->syncProfile($user);

            return $user;
        });

        $this->setUser($user);

        return $user;
    }

    /**
     * Apply the selected profile, auditing the change of role (roles are not model attributes).
     */
    protected function syncProfile(User $user): void
    {
        $previousRole = $user->roleName();

        if ($previousRole === $this->role) {
            return;
        }

        $user->syncRoles([$this->role]);
        $user->unsetRelation('roles');

        activity()
            ->performedOn($user)
            ->causedBy(Auth::user())
            ->event('updated')
            ->withChanges([
                'attributes' => ['role' => $this->role],
                'old' => ['role' => $previousRole],
            ])
            ->log('updated');
    }

    /**
     * The signed-in user cannot switch their own profile away from `admin`.
     */
    protected function keepsOwnAdminProfile(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isEditingSelf() && $this->user->hasRole('admin') && $value !== 'admin') {
            $fail('Você não pode remover o seu próprio perfil Admin.');
        }
    }

    /**
     * The signed-in user cannot deactivate themselves.
     */
    protected function keepsSelfActive(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isEditingSelf() && ! $value) {
            $fail('Você não pode desativar a si mesmo.');
        }
    }

    /**
     * Whether the edited user is the signed-in user.
     */
    protected function isEditingSelf(): bool
    {
        return $this->user !== null && $this->user->is(Auth::user());
    }
}
