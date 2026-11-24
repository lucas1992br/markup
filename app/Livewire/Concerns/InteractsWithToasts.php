<?php

namespace App\Livewire\Concerns;

use TallStackUi\Traits\Interactions;

/**
 * Standard success/error feedback through the TallStackUI toast (`<x-toast />` in the layouts).
 */
trait InteractsWithToasts
{
    use Interactions;

    /**
     * Show a success toast.
     */
    protected function toastSuccess(string $title = 'Salvo com sucesso.', ?string $description = null): void
    {
        $this->toast()->success($title, $description)->send();
    }

    /**
     * Show an error toast; error toasts stay a little longer on screen.
     */
    protected function toastError(string $title = 'Não foi possível concluir a operação.', ?string $description = null): void
    {
        $this->toast()->error($title, $description)->timeout(6)->send();
    }

    /**
     * Show a success toast on the next page, after a redirect.
     */
    protected function toastSuccessAfterRedirect(string $title = 'Salvo com sucesso.', ?string $description = null): void
    {
        $this->toast()->success($title, $description)->flash()->send();
    }
}
