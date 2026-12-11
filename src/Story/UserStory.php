<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\UserFactory;
use Zenstruck\Foundry\Story;

/**
 * Comptes de démonstration (mots de passe hachés par UserFactory).
 *
 * Tous portent le marqueur ROLE_DEMO (aucun effet sur les droits).
 *
 * Identifiants (mot de passe commun : « demo1234 ») :
 *  - admin@demo.test     (ROLE_ADMIN)
 *  - claire@demo.test    (client)
 *  - thomas@demo.test    (client)
 *  - amina@demo.test     (client)
 */
final class UserStory extends Story
{
    public const MOT_DE_PASSE = 'demo1234';

    public function build(): void
    {
        UserFactory::createOne([
            'email' => 'admin@demo.test', 'firstName' => 'Alex', 'lastName' => 'Administrateur',
            'roles' => ['ROLE_ADMIN', 'ROLE_DEMO'], 'password' => self::MOT_DE_PASSE,
        ]);
        UserFactory::createOne(['email' => 'claire@demo.test', 'firstName' => 'Claire', 'lastName' => 'Dupont', 'roles' => ['ROLE_DEMO'], 'password' => self::MOT_DE_PASSE]);
        UserFactory::createOne(['email' => 'thomas@demo.test', 'firstName' => 'Thomas', 'lastName' => 'Janssens', 'roles' => ['ROLE_DEMO'], 'password' => self::MOT_DE_PASSE]);
        UserFactory::createOne(['email' => 'amina@demo.test', 'firstName' => 'Amina', 'lastName' => 'El Idrissi', 'roles' => ['ROLE_DEMO'], 'password' => self::MOT_DE_PASSE]);
    }
}
