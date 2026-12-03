<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            // TODO étape 5 : hacher avec UserPasswordHasherInterface. Valeur factice non hachée pour l'instant.
            'password' => 'mot-de-passe-factice',
            'roles' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): User {
            return (new User($attributes['email'], $attributes['firstName'], $attributes['lastName']))
                ->setPassword($attributes['password'])
                ->setRoles($attributes['roles']);
        });
    }
}
