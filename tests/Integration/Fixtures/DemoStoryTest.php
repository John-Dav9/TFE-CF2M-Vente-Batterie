<?php

declare(strict_types=1);

namespace App\Tests\Integration\Fixtures;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Story\AppStory;
use App\Story\UserStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class DemoStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        AppStory::load();
        $this->em->clear();
    }

    public function testLaStoryCreeCinqCategoriesRacinesEtSeizeSousCategories(): void
    {
        $categories = $this->em->getRepository(Category::class)->findAll();
        $racines = array_filter($categories, static fn (Category $c): bool => $c->isRoot());

        self::assertCount(5, $racines, 'La démo doit contenir 5 catégories racines.');
        self::assertCount(21, $categories, 'La démo doit contenir 5 racines et 16 sous-catégories.');
        foreach ($racines as $racine) {
            self::assertGreaterThanOrEqual(2, $racine->getChildren()->count(), \sprintf('La racine « %s » doit avoir au moins 2 sous-catégories.', $racine->getName()));
        }
    }

    public function testAucunProduitNEstRattacheAUneCategorieRacine(): void
    {
        $produits = $this->em->getRepository(Product::class)->findAll();

        self::assertGreaterThanOrEqual(40, \count($produits), 'Le catalogue de démo doit compter au moins 40 produits.');
        foreach ($produits as $produit) {
            self::assertTrue($produit->getCategory()->isSubCategory(), \sprintf('Le produit « %s » doit être dans une sous-catégorie.', $produit->getName()));
        }
    }

    public function testTousLesPrixSontDesEntiersPositifsEnCentimes(): void
    {
        foreach ($this->em->getRepository(Product::class)->findAll() as $produit) {
            self::assertIsInt($produit->getPriceInCents(), \sprintf('Le prix de « %s » doit être un entier.', $produit->getName()));
            self::assertGreaterThan(0, $produit->getPriceInCents(), \sprintf('Le prix de « %s » doit être strictement positif.', $produit->getName()));
            self::assertNotNull($produit->getBrand(), \sprintf('Le produit « %s » doit avoir une marque.', $produit->getName()));
        }
    }

    public function testLeCatalogueContientDesCasLimitesPourTesterLaBoutique(): void
    {
        $produits = $this->em->getRepository(Product::class)->findAll();

        self::assertNotEmpty(array_filter($produits, static fn (Product $p): bool => 0 === $p->getStock()), 'Il faut au moins un produit en rupture de stock.');
        self::assertNotEmpty(array_filter($produits, static fn (Product $p): bool => !$p->isActive()), 'Il faut au moins un produit inactif.');
        self::assertNotEmpty(array_filter($produits, static fn (Product $p): bool => $p->isAvailable()), 'Il faut au moins un produit disponible.');
    }

    public function testChaqueProduitADesImageGenereeSurLeDisque(): void
    {
        $dossier = self::getContainer()->getParameter('app.demo_images_dir');

        foreach ($this->em->getRepository(Product::class)->findAll() as $produit) {
            self::assertNotNull($produit->getImageFilename(), \sprintf('« %s » doit avoir une image.', $produit->getName()));
            self::assertFileExists($dossier.'/'.$produit->getImageFilename(), \sprintf('Le fichier image de « %s » doit exister.', $produit->getName()));
        }
    }

    public function testUnAdministrateurAvecMotDePasseHache(): void
    {
        $admin = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@demo.test']);

        self::assertInstanceOf(User::class, $admin, 'Le compte administrateur de démo doit exister.');
        self::assertContains('ROLE_ADMIN', $admin->getRoles(), 'Le compte doit avoir ROLE_ADMIN.');
        self::assertNotSame(UserStory::MOT_DE_PASSE, $admin->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');
        self::assertNotSame('unknown', password_get_info($admin->getPassword())['algoName'], 'Le mot de passe doit être haché avec un algorithme reconnu.');
        self::assertTrue(
            self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, UserStory::MOT_DE_PASSE),
            'Le mot de passe de démo doit être validé par le hasher.',
        );
    }

    public function testLesClientsDeDemoNeSontPasAdministrateurs(): void
    {
        $clients = array_filter(
            $this->em->getRepository(User::class)->findAll(),
            static fn (User $u): bool => 'admin@demo.test' !== $u->getEmail(),
        );

        self::assertCount(3, $clients, 'La démo doit contenir 3 clients.');
        foreach ($clients as $client) {
            self::assertStringEndsWith('@demo.test', $client->getEmail());
            self::assertNotContains('ROLE_ADMIN', $client->getRoles(), 'Un client ne doit pas être administrateur.');
        }
    }

    public function testTousLesComptesDeDemoPortentLeMarqueurRoleDemoEtSontVerifies(): void
    {
        $utilisateurs = $this->em->getRepository(User::class)->findAll();

        self::assertCount(4, $utilisateurs, 'La démo contient un administrateur et trois clients.');
        foreach ($utilisateurs as $utilisateur) {
            self::assertContains('ROLE_DEMO', $utilisateur->getRoles(), $utilisateur->getEmail().' doit porter ROLE_DEMO.');
            self::assertTrue($utilisateur->isDemo(), $utilisateur->getEmail().' doit être reconnu comme compte de démo.');
            self::assertTrue($utilisateur->isVerified(), $utilisateur->getEmail().' doit pouvoir commander sans vérification.');
        }
    }

    public function testLAdministrateurDeDemoConserveTousSesRoles(): void
    {
        $admin = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@demo.test']);

        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_DEMO', 'ROLE_USER'], $admin->getRoles());
        self::assertTrue($admin->isAdmin());
    }

    public function testLeMarqueurRoleDemoNAccordeAucunDroitAUnClient(): void
    {
        $claire = $this->em->getRepository(User::class)->findOneBy(['email' => 'claire@demo.test']);

        self::assertEqualsCanonicalizing(['ROLE_DEMO', 'ROLE_USER'], $claire->getRoles());
        self::assertFalse($claire->isAdmin());
    }
}
