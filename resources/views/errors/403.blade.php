<x-layouts.app title="Acesso negado">
    <div class="mx-auto flex max-w-lg flex-col items-center py-16 text-center" data-test="forbidden-page">
        <x-icon icon="lock-closed" class="h-12 w-12 text-red-500" />

        <h1 class="mt-4 text-2xl font-semibold text-gray-900 dark:text-dark-50">Acesso negado</h1>

        <p class="mt-2 text-sm text-gray-500 dark:text-dark-300">
            Você não tem permissão para acessar esta página. Se acredita que isso é um engano, fale com o administrador.
        </p>

        <x-button :href="route('home')" icon="home" text="Ir para a tela inicial" class="mt-6" />
    </div>
</x-layouts.app>
