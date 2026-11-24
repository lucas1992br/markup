<?php

use Illuminate\Support\Facades\Validator;

test('required validation message for sku is in portuguese', function () {
    $validator = Validator::make(['sku' => ''], ['sku' => 'required']);

    expect($validator->errors()->first('sku'))->toBe('O campo SKU é obrigatório.');
});

test('common attributes use portuguese names', function () {
    $validator = Validator::make(
        ['email' => 'not-an-email', 'password' => '', 'amount' => 'abc'],
        ['email' => 'email', 'password' => 'required', 'amount' => 'numeric'],
    );

    expect($validator->errors()->first('email'))->toBe('O campo e-mail deve ser um endereço de e-mail válido.')
        ->and($validator->errors()->first('password'))->toBe('O campo senha é obrigatório.')
        ->and($validator->errors()->first('amount'))->toBe('O campo valor deve ser um número.');
});

test('framework auth, pagination and password messages are translated', function () {
    expect(__('auth.failed'))->toBe('Essas credenciais não correspondem aos nossos registros.')
        ->and(__('pagination.next'))->toBe('Próximo &raquo;')
        ->and(__('passwords.reset'))->toBe('Sua senha foi redefinida.');
});
