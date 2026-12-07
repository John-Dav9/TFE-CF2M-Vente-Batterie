<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load` : délègue à la Story Foundry `AppStory`,
 * seule source de vérité des données de démo (DoctrineFixturesBundle ne détecte pas les #[AsFixture]).
 */
final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        AppStory::load();
    }
}
