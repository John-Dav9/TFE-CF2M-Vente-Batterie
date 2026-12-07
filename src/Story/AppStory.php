<?php

declare(strict_types=1);

namespace App\Story;

use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo complètes (`doctrine:fixtures:load -n`) : catalogue puis utilisateurs.
 * Pas de commandes à ce stade (le workflow `order_process` arrive à l'étape 9).
 * Identifiants de démo : voir UserStory (admin@demo.test / demo1234).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function build(): void
    {
        CatalogStory::load();
        UserStory::load();
    }
}
