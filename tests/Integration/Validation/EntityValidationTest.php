<?php

declare(strict_types=1);

namespace App\Tests\Integration\Validation;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class EntityValidationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testProduitRattacheAUneCategorieRacineEstInvalide(): void
    {
        $racine = new Category('Cymbales');
        $produit = new Product('Ride', $racine, 45000);

        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($produit);

        self::assertGreaterThan(0, \count($violations), 'Un produit sur une racine doit produire une violation.');
        self::assertSame('category', $violations[0]->getPropertyPath());
    }

    public function testEmailEnDoubleViolationUniqueEntity(): void
    {
        UserFactory::createOne(['email' => 'jeanne@example.com']);

        $doublon = new User('Jeanne@Example.com', 'Autre', 'Personne');
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($doublon);

        self::assertGreaterThan(0, \count($violations), 'Un email déjà utilisé doit être refusé.');
        self::assertSame('Un compte existe déjà avec cette adresse email.', $violations[0]->getMessage());
    }

    public function testSlugDeCategorieGenereParLeListenerEnMinuscules(): void
    {
        $categorie = new Category('Percussions À Main');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($categorie);
        $em->flush();

        self::assertSame('percussions-a-main', $categorie->getSlug());
        self::assertSame(mb_strtolower($categorie->getSlug()), $categorie->getSlug());
    }
}
