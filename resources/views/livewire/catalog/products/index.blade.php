<div>
    <x-page-header title="Produtos" subtitle="Catálogo interno com custo de reposição, embalagem e kits.">
        <x-button icon="plus" text="Novo produto" wire:click="create" data-test="create-product" />
    </x-page-header>

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:max-w-xl">
            <x-select.styled
                label="Status"
                wire:model.live="status"
                :options="$this->statusOptions"
                placeholder="Todos"
                data-test="filter-status"
            />
        </div>

        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            :filter="$this->tableFilter()"
            paginate
            loading
        >
            @interact('column_replacement_cost', $row)
                @php($currentCost = $this->currentCost($row))
                @if ($currentCost === null)
                    <span class="text-gray-400" data-test="kit-without-components-{{ $row->id }}">—</span>
                @else
                    <x-money :value="$currentCost" data-test="current-cost-{{ $row->id }}" />
                @endif
            @endinteract

            @interact('column_packaging_cost', $row)
                <x-money :value="$row->packaging_cost" />
            @endinteract

            @interact('column_is_kit', $row)
                @if ($row->is_kit)
                    <x-badge text="Kit" color="blue" light />
                @endif
            @endinteract

            @interact('column_is_active', $row)
                @if ($row->is_active)
                    <x-badge text="Ativo" color="green" light />
                @else
                    <x-badge text="Inativo" color="red" light data-test="inactive-badge" />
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
                        data-test="edit-product-{{ $row->id }}"
                    />
                    <x-button.circle
                        icon="trash"
                        color="red"
                        flat
                        sm
                        wire:click="confirmDelete({{ $row->id }})"
                        title="Excluir"
                        data-test="delete-product-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-slide wire="productSlide" :title="$form->isEditing() ? 'Editar produto' : 'Novo produto'" size="2xl">
        <form id="product-form" wire:submit="save" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="SKU *" wire:model="form.sku" autocomplete="off" />
                <x-input label="Nome *" wire:model="form.name" autocomplete="off" />
            </div>

            <x-toggle label="Kit (composto por outros produtos)" wire:model.live="form.is_kit" data-test="toggle-kit" />

            @if (! $form->is_kit)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input label="Custo de reposição *" wire:model="form.replacement_cost" prefix="R$" inputmode="decimal" autocomplete="off" />
                    <x-date label="Vigente desde *" wire:model="form.cost_effective_from" format="DD/MM/YYYY" />
                </div>
            @endif

            <x-input label="Embalagem *" wire:model="form.packaging_cost" prefix="R$" inputmode="decimal" autocomplete="off" />

            <x-toggle label="Ativo" wire:model="form.is_active" />

            @if ($form->is_kit)
                <div class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-dark-600" data-test="kit-components">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-700 dark:text-dark-200">Componentes do kit</h3>
                        <x-button icon="plus" text="Adicionar componente" sm flat wire:click="addComponent" data-test="add-component" />
                    </div>

                    @error('form.components')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror

                    @foreach ($form->components as $index => $component)
                        <div class="grid grid-cols-[1fr_7rem_auto] items-start gap-2" wire:key="component-{{ $index }}">
                            <x-select.styled
                                label="Produto *"
                                wire:model.live="form.components.{{ $index }}.product_id"
                                :options="$this->componentOptions"
                                placeholder="Selecione o produto"
                                searchable
                            />
                            <x-input
                                label="Qtd. *"
                                type="number"
                                min="1"
                                step="1"
                                wire:model.live.debounce.300ms="form.components.{{ $index }}.quantity"
                            />
                            <x-button.circle
                                icon="trash"
                                color="red"
                                flat
                                sm
                                class="mt-7"
                                wire:click="removeComponent({{ $index }})"
                                title="Remover"
                            />
                        </div>
                    @endforeach

                    <div class="flex justify-between border-t border-gray-200 pt-3 text-sm font-semibold dark:border-dark-600">
                        <span>Custo do kit</span>
                        <x-money :value="$this->kitCost" data-test="kit-cost" />
                    </div>
                </div>
            @endif
        </form>

        @if ($form->isEditing() && ! $form->is_kit)
            <div class="mt-6" data-test="cost-history">
                <h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-dark-200">Histórico de custo</h3>

                @if ($this->costHistory->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-dark-300">Nenhum custo registrado.</p>
                @else
                    <ul class="divide-y divide-gray-200 text-sm dark:divide-dark-600">
                        @foreach ($this->costHistory as $cost)
                            <li class="flex justify-between py-2" wire:key="cost-{{ $cost->id }}">
                                <span>Desde {{ $cost->effective_from->format('d/m/Y') }}</span>
                                <x-money :value="$cost->cost" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('productSlide', false)" />
            <x-button type="submit" form="product-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-slide>
</div>
