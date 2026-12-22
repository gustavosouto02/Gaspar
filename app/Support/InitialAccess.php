<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\Rules\Password;

/**
 * Senha provisória e mensagem de primeiro acesso de um usuário.
 */
class InitialAccess
{
    /** Sem caracteres ambíguos (0/O, 1/l/I) para facilitar a digitação. */
    private const LETTERS = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    private const DIGITS = '23456789';

    /**
     * Critério único de senha do sistema: mínimo de 8 caracteres, com letras e números.
     */
    public static function rule(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    /**
     * Senha aleatória simples (10 caracteres, letras e números) que atende ao critério.
     */
    public static function generatePassword(): string
    {
        $chars = [];

        for ($i = 0; $i < 7; $i++) {
            $chars[] = self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        for ($i = 0; $i < 3; $i++) {
            $chars[] = self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)];
        }

        // Embaralhamento com random_int (shuffle() não é criptograficamente seguro)
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Gera uma nova senha provisória, grava no usuário e exige a troca no próximo acesso.
     */
    public static function reset(User $user): string
    {
        $password = self::generatePassword();

        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        return $password;
    }

    public static function loginUrl(): string
    {
        return url('admin/login');
    }

    /**
     * Mensagem pronta para enviar ao usuário por e-mail ou qualquer mensageiro.
     */
    public static function message(User $user, string $password): string
    {
        $nome = explode(' ', trim($user->name))[0];

        return implode("\n", [
            "Olá, {$nome}!",
            '',
            'Seu acesso ao '.config('app.name').' foi criado.',
            '',
            'Acesse: '.self::loginUrl(),
            "E-mail: {$user->email}",
            "Senha provisória: {$password}",
            '',
            'No primeiro acesso você precisará definir a sua própria senha.',
        ]);
    }
}
