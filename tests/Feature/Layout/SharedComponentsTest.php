<?php

test('page header renders title, subtitle and actions', function () {
    $this->blade('<x-page-header title="Produtos" subtitle="Cadastro de SKUs"><x-button text="Novo produto" /></x-page-header>')
        ->assertSeeInOrder(['Produtos', 'Cadastro de SKUs', 'Novo produto']);
});

test('page header omits subtitle and actions when not given', function () {
    $this->blade('<x-page-header title="Pedidos" />')
        ->assertSee('Pedidos')
        ->assertDontSee('flex flex-wrap items-center gap-2', false);
});

test('empty state renders an icon and the message', function () {
    $this->blade('<x-empty-state message="Nenhuma importação encontrada." />')
        ->assertSee('Nenhuma importação encontrada.')
        ->assertSee('<svg', false);
});
