<?php

test('guest layout renders a centered card with the app name and no sidebar', function () {
    config(['app.name' => 'Markup App']);

    $this->blade('<x-layouts.guest title="Entrar">Formulário de login</x-layouts.guest>')
        ->assertSee('Markup App')
        ->assertSee('Entrar')
        ->assertSee('Formulário de login')
        ->assertDontSee('aria-label="Sidebar"', false);
});
