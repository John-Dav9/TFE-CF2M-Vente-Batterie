<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Component\DomCrawler\Crawler;

final class AdminCategoryTest extends AdminWebTestCase
{
    private function formulaire(string $url): Crawler
    {
        return $this->client->request('GET', $url);
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    private function soumettre(string $url, array $valeurs): Crawler
    {
        $crawler = $this->formulaire($url);
        $form = $crawler->filter('form[name="Category"]')->form();
        $form->setValues($valeurs);

        return $this->client->submit($form);
    }

    private function trouverParNom(string $nom): ?Category
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(Category::class)->findOneBy(['name' => $nom]);
    }

    public function testCreationDUneCategorieAvecParentRacine(): void
    {
        $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);

        $this->soumettre('/admin/categories/new', [
            'Category[name]' => 'Rides',
            'Category[parent]' => (string) $racine->getId(),
            'Category[slug]' => 'rides',
            'Category[position]' => '3',
        ]);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $creee = $this->trouverParNom('Rides');
        self::assertNotNull($creee, 'La sous-catégorie doit être enregistrée.');
        self::assertSame($racine->getId(), $creee->getParent()?->getId(), 'Le parent doit être la racine choisie.');
        self::assertSame(3, $creee->getPosition());
    }

    public function testUneSousCategorieNEstPasProposeeCommeParent(): void
    {
        $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Peaux']);
        $sous = CategoryFactory::createOne(['name' => 'Peaux claires', 'parent' => $racine]);

        $crawler = $this->formulaire('/admin/categories/new');
        $valeurs = $crawler->filter('select[name="Category[parent]"] option')->each(static fn (Crawler $o): string => $o->attr('value') ?? '');

        self::assertContains((string) $racine->getId(), $valeurs, 'La racine doit être proposée.');
        self::assertNotContains((string) $sous->getId(), $valeurs, 'Une sous-catégorie ne doit pas être proposée comme parent.');
    }

    public function testUneSousCategorieForgeeCommeParentEstRefusee(): void
    {
        $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Hardware']);
        $sous = CategoryFactory::createOne(['name' => 'Pieds', 'parent' => $racine]);

        // Le select refuse une valeur hors liste : on force la valeur dans la requête brute.
        $crawler = $this->formulaire('/admin/categories/new');
        $form = $crawler->filter('form[name="Category"]')->form();
        $values = $form->getPhpValues();
        $values['Category']['name'] = 'Niveau trois';
        $values['Category']['slug'] = 'niveau-trois';
        $values['Category']['position'] = '0';
        $values['Category']['parent'] = (string) $sous->getId();
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422, 'Un parent hors liste doit invalider le formulaire.');
        self::assertNull($this->trouverParNom('Niveau trois'), 'Aucune catégorie de niveau 3 ne doit être créée.');
    }

    public function testPositionVideNeProvoquePasD500(): void
    {
        $this->connecterAdmin();

        $this->soumettre('/admin/categories/new', [
            'Category[name]' => 'Sans position',
            'Category[slug]' => 'sans-position',
            'Category[position]' => '',
        ]);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'Une position vide ne doit pas provoquer d\'erreur 500.');
    }

    public function testSuppressionDUneCategorieVideReussit(): void
    {
        $this->connecterAdmin();
        $vide = CategoryFactory::createOne(['name' => 'Vide']);
        $id = $vide->getId();

        $crawler = $this->client->request('GET', '/admin/categories');
        self::assertCount(1, $crawler->filter('#action-confirmation-form input[name="token"]'), 'Le formulaire de suppression partagé doit porter un jeton.');
        $this->client->request('POST', '/admin/categories/'.$id.'/delete', $this->champsSuppression($crawler));

        self::assertResponseRedirects();
        self::assertNull($this->relire(Category::class, $id), 'La catégorie vide doit être supprimée.');
    }

    public function testSuppressionBloqueeSansErreurNiSuppression(): void
    {
        $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Avec enfants']);
        CategoryFactory::createOne(['name' => 'Enfant', 'parent' => $racine]);
        $avecProduit = CategoryFactory::createOne(['name' => 'Parent produit']);
        $feuille = CategoryFactory::createOne(['name' => 'Feuille', 'parent' => $avecProduit]);
        ProductFactory::createOne(['category' => $feuille]);

        $crawler = $this->client->request('GET', '/admin/categories');
        $champs = $this->champsSuppression($crawler);

        // La feuille contenant un produit : bloquée par la garde (action masquée mais URL forcée).
        $this->client->request('POST', '/admin/categories/'.$feuille->getId().'/delete', $champs);
        self::assertResponseRedirects(null, null, 'Une suppression bloquée doit rediriger, sans 409 ni 500.');
        self::assertNotNull($this->relire(Category::class, $feuille->getId()), 'La catégorie avec produit ne doit pas être supprimée.');

        $this->client->request('POST', '/admin/categories/'.$racine->getId().'/delete', $champs);
        self::assertResponseRedirects(null, null, 'Une suppression bloquée doit rediriger, sans 409 ni 500.');
        self::assertNotNull($this->relire(Category::class, $racine->getId()), 'La catégorie avec sous-catégorie ne doit pas être supprimée.');

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'ne peut pas être supprimée', 'Le message Flash doit expliquer le refus.');
    }

    /**
     * @return array<string, string>
     */
    private function champsSuppression(Crawler $crawler): array
    {
        $champs = [];
        $jeton = $crawler->filter('#action-confirmation-form input[name="token"]');
        if (\count($jeton) > 0) {
            $champs['token'] = (string) $jeton->attr('value');
        }

        return $champs;
    }
}
