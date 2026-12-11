<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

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
            // Mot de passe en clair factice : haché à l'instanciation.
            'password' => 'mot-de-passe-factice',
            'roles' => [],
            // Comptes vérifiés par défaut (les comptes de démo et la plupart des tests commandent) ; voir unverified().
            'isVerified' => true,
        ];
    }

    /**
     * Compte dont l'adresse email n'est pas encore vérifiée.
     */
    public function unverified(): static
    {
        return $this->with(['isVerified' => false]);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): User {
            $user = (new User($attributes['email'], $attributes['firstName'], $attributes['lastName']))
                ->setRoles($attributes['roles']);

            if ($attributes['isVerified']) {
                $user->markEmailVerified();
            }

            return $user->setPassword($this->passwordHasher->hashPassword($user, $attributes['password']));
        });
    }
}
