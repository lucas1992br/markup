<?php

test('tallstackui button component renders', function () {
    $view = $this->blade('<x-button text="Salvar" />');

    $view->assertSee('Salvar')
        ->assertSee('<button', false);
});

test('central customization is applied to tallstackui button', function () {
    $view = $this->blade('<x-button text="Salvar" />');

    $view->assertSee('font-medium transition-all duration-200', false);
});

test('base layout includes tallstackui script and style assets', function () {
    $view = $this->blade('<x-layouts.app title="Teste"><x-button text="Confirmar" /></x-layouts.app>');

    $view->assertSee('Confirmar')
        ->assertSee('<html lang="pt-BR">', false)
        ->assertSee('tallstackui', false);
});
