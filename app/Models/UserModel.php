<?php
namespace App\Models;

/** Utilisateurs en dur (démo uniquement). */
class UserModel
{
    private const USERS = [
        'admin' => 'admin123',
    ];

    public function authenticate(string $login, string $password): bool
    {
        return isset(self::USERS[$login])
            && hash_equals(self::USERS[$login], $password);
    }
}
