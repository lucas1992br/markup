<?php

use App\Models\User;

test('login page renders the TallStackUI form in pt_BR', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Entrar')
        ->assertSee('E-mail')
        ->assertSee('Senha');
});

test('valid credentials authenticate the user', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('wrong password does not authenticate and shows the generic message', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->from(route('login'))
        ->post(route('login'), ['email' => 'ana@example.com', 'password' => 'wrong-password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Credenciais inválidas.']);

    $this->assertGuest();

    $this->from(route('login'))
        ->followingRedirects()
        ->post(route('login'), ['email' => 'ana@example.com', 'password' => 'wrong-password'])
        ->assertOk()
        ->assertSee('Credenciais inválidas.');
});

test('unknown e-mail shows the same generic message', function () {
    $this->from(route('login'))
        ->post(route('login'), ['email' => 'ghost@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Credenciais inválidas.']);

    $this->assertGuest();
});

test('inactive user is not authenticated and gets the same generic message', function () {
    User::factory()->inactive()->create(['email' => 'ana@example.com']);

    $this->from(route('login'))
        ->post(route('login'), ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Credenciais inválidas.']);

    $this->assertGuest();
});

test('self-registration is not available', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

test('password reset is not available', function () {
    $this->get('/forgot-password')->assertNotFound();
});

test('the 6th login attempt within a minute is blocked', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertTooManyRequests();

    $this->assertGuest();
});
