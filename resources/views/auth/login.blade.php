<x-layouts.guest title="Entrar">
    <form method="POST" action="{{ route('login') }}" class="space-y-4" data-test="login-form">
        @csrf

        @if ($errors->any())
            <x-alert :text="$errors->first()" color="red" light data-test="login-error" />
        @endif

        <x-input
            label="E-mail"
            name="email"
            type="email"
            :value="old('email')"
            autocomplete="username"
            required
            autofocus
        />

        <x-password
            simple
            label="Senha"
            name="password"
            autocomplete="current-password"
            required
        />

        <x-checkbox label="Manter conectado" name="remember" value="1" />

        <x-button type="submit" text="Entrar" class="w-full" />
    </form>
</x-layouts.guest>
