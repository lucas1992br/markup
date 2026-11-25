<div>
    <x-page-header title="Despesas fixas" subtitle="Despesas fixas por competência. Elas compõem o DF% dos parâmetros de precificação e não entram na margem de contribuição.">
        <x-button
            icon="document-duplicate"
            color="secondary"
            outline
            text="Copiar recorrentes para o próximo mês"
            wire:click="confirmCopyRecurring"
            data-test="copy-recurring"
        />
        <x-button icon="plus" text="Nova despesa" wire:click="create" data-test="create-expense" />
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2">
            <div class="mb-4 max-w-xs">
                <x-filters.competence wire:model.live="competence" data-test="filter-competence" />
            </div>

            <x-table :headers="$this->headers" :rows="$this->expenses" loading>
                @interact('column_category', $row)
                    {{ $row->expenseCategory->name }}
                @endinteract

                @interact('column_description', $row)
                    {{ $row->description }}
                @endinteract

                @interact('column_amount', $row)
                    <x-money :value="$row->amount" />
                @endinteract

                @interact('column_is_recurring', $row)
                    @if ($row->is_recurring)
                        <x-badge text="Recorrente" color="blue" light />
                    @endif
                    @if ($row->copied_from_id !== null)
                        <x-badge text="Copiada" color="gray" light />
                    @endif
                @endinteract

                @interact('column_action', $row)
                    <div class="flex justify-end gap-1">
                        <x-button.circle
                            icon="pencil"
                            color="secondary"
                            flat
                            sm
                            wire:click="edit({{ $row->id }})"
                            title="Editar"
                            data-test="edit-expense-{{ $row->id }}"
                        />
                        <x-button.circle
                            icon="trash"
                            color="red"
                            flat
                            sm
                            wire:click="confirmDelete({{ $row->id }})"
                            title="Excluir"
                            data-test="delete-expense-{{ $row->id }}"
                        />
                    </div>
                @endinteract
            </x-table>
        </x-card>

        <x-card header="Resumo de {{ \App\Support\Format::competence($this->competenceMonth()) }}">
            <dl class="space-y-2 text-sm">
                @forelse ($this->subtotals as $subtotal)
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-600 dark:text-dark-300">{{ $subtotal['category'] }}</dt>
                        <dd><x-money :value="$subtotal['total']" /></dd>
                    </div>
                @empty
                    <p class="text-gray-500 dark:text-dark-300">Nenhuma despesa lançada nesta competência.</p>
                @endforelse

                <div class="flex justify-between gap-4 border-t border-gray-200 pt-2 font-semibold dark:border-dark-600">
                    <dt>Total do mês</dt>
                    <dd data-test="expenses-total"><x-money :value="$this->total" /></dd>
                </div>
            </dl>
        </x-card>
    </div>

    <x-modal wire="expenseModal" :title="$form->isEditing() ? 'Editar despesa' : 'Nova despesa'" size="lg">
        <form id="expense-form" wire:submit="save" class="space-y-4">
            <x-select.styled
                label="Categoria *"
                wire:model="form.expense_category_id"
                :options="$this->categoryOptions"
                placeholder="Selecione a categoria"
                required
            />

            <x-input label="Descrição *" wire:model="form.description" autocomplete="off" />

            <x-input label="Valor *" wire:model="form.amount" prefix="R$" inputmode="decimal" hint="Maior que zero, ex.: 1.234,56." autocomplete="off" />

            <x-toggle label="Recorrente (repete todo mês)" wire:model="form.is_recurring" />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('expenseModal', false)" />
            <x-button type="submit" form="expense-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
