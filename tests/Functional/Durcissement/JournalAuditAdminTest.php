<?php

declare(strict_types=1);

namespace App\Tests\Functional\Durcissement;

use App\Entity\Category;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Journal « audit » des actions du back-office et des transitions de commande (ADR 0005, décisions 4 et 7).
 * Un TestHandler Monolog est branché sur le canal ; le noyau n'est pas redémarré entre les requêtes
 * (sinon le logger du test et celui de la requête seraient deux instances distinctes).
 */
final class JournalAuditAdminTest extends AdminWebTestCase
{
    private TestHandler $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->audit = new TestHandler();
        $logger = self::getContainer()->get('monolog.logger.audit');
        $logger->pushHandler($this->audit);
    }

    /**
     * @return list<array<string, mixed>> contextes des enregistrements portant ce message
     */
    private function contextes(string $message): array
    {
        $contextes = [];
        foreach ($this->audit->getRecords() as $enregistrement) {
            if ($enregistrement->message === $message) {
                $contextes[] = $enregistrement->context;
            }
        }

        return $contextes;
    }

    /**
     * @return array<string, string>
     */
    private function champsSuppression(Crawler $crawler): array
    {
        return ['token' => (string) $crawler->filter('#action-confirmation-form input[name="token"]')->attr('value')];
    }

    public function testCreationDUneCategorieEstJournaliseeAvecAuteurEtIdentifiant(): void
    {
        $admin = $this->connecterAdmin();
        $racine = CategoryFactory::createOne(['name' => 'Cymbales']);
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $form = $crawler->filter('form[name="Category"]')->form();
        $form->setValues(['Category[name]' => 'Rides', 'Category[parent]' => (string) $racine->getId(), 'Category[slug]' => 'rides', 'Category[position]' => '1']);
        $this->client->submit($form);

        $creee = $this->entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Rides']);
        self::assertNotNull($creee);
        $contextes = $this->contextes('Action d\'administration.');
        self::assertCount(1, $contextes, 'Une seule écriture journalisée.');
        self::assertSame('create', $contextes[0]['action']);
        self::assertSame('Category', $contextes[0]['entity']);
        self::assertSame((string) $creee->getId(), $contextes[0]['id']);
        self::assertSame($admin->getId()->toRfc4122(), $contextes[0]['author'], 'L\'auteur est l\'UUID, jamais l\'email.');
        self::assertFalse($contextes[0]['demo_account']);
        self::assertSame('127.0.0.1', $contextes[0]['ip']);
        self::assertStringNotContainsString($admin->getEmail(), json_encode($contextes, \JSON_THROW_ON_ERROR), 'Aucun email dans le journal.');
    }

    public function testModificationDUneCategorieEstJournalisee(): void
    {
        $admin = $this->connecterAdmin();
        $categorie = CategoryFactory::createOne(['name' => 'Peaux']);
        $crawler = $this->client->request('GET', '/admin/categories/'.$categorie->getId().'/edit');
        $form = $crawler->filter('form[name="Category"]')->form();
        $form->setValues(['Category[name]' => 'Peaux renommées']);
        $this->client->submit($form);

        $contextes = $this->contextes('Action d\'administration.');
        self::assertCount(1, $contextes);
        self::assertSame('update', $contextes[0]['action']);
        self::assertSame('Category', $contextes[0]['entity']);
        self::assertSame((string) $categorie->getId(), $contextes[0]['id']);
        self::assertSame($admin->getId()->toRfc4122(), $contextes[0]['author']);
    }

    public function testSuppressionDUneCategorieEstJournalisee(): void
    {
        $admin = $this->connecterAdmin();
        $vide = CategoryFactory::createOne(['name' => 'Vide']);
        $id = (string) $vide->getId();
        $crawler = $this->client->request('GET', '/admin/categories');
        $this->client->request('POST', '/admin/categories/'.$id.'/delete', $this->champsSuppression($crawler));

        $contextes = $this->contextes('Action d\'administration.');
        self::assertCount(1, $contextes);
        self::assertSame('delete', $contextes[0]['action']);
        self::assertSame($id, $contextes[0]['id']);
        self::assertSame($admin->getId()->toRfc4122(), $contextes[0]['author']);
    }

    public function testSuppressionBloqueeNEstPasJournaliseeCommeUneSuppression(): void
    {
        $this->connecterAdmin();
        $avecProduit = CategoryFactory::createOne(['name' => 'Parent produit']);
        $feuille = CategoryFactory::createOne(['name' => 'Feuille', 'parent' => $avecProduit]);
        ProductFactory::createOne(['category' => $feuille]);
        $crawler = $this->client->request('GET', '/admin/categories');
        $this->client->request('POST', '/admin/categories/'.$feuille->getId().'/delete', $this->champsSuppression($crawler));

        self::assertNotNull($this->relire(Category::class, $feuille->getId()), 'La catégorie n\'est pas supprimée.');
        self::assertSame([], $this->contextes('Action d\'administration.'), 'Une suppression refusée par la garde ne doit pas être journalisée comme faite.');
    }

    public function testCompteDeDemonstrationEstMarqueDansLeJournal(): void
    {
        $this->connecterAdmin(['roles' => ['ROLE_ADMIN', 'ROLE_DEMO']]);
        $vide = CategoryFactory::createOne(['name' => 'Vide demo']);
        $crawler = $this->client->request('GET', '/admin/categories');
        $this->client->request('POST', '/admin/categories/'.$vide->getId().'/delete', $this->champsSuppression($crawler));

        $contextes = $this->contextes('Action d\'administration.');
        self::assertCount(1, $contextes);
        self::assertTrue($contextes[0]['demo_account']);
    }

    public function testTransitionDeCommandeJournaliseLUuidDeLAdministrateur(): void
    {
        $admin = $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $crawler = $this->client->request('GET', '/admin/commandes/'.$commande->getId());
        $form = $crawler->filter('form[action$="/expedier"]');
        self::assertCount(1, $form);
        $this->client->submit($form->form());

        $transitions = array_values(array_filter(
            $this->contextes('Transition de commande.'),
            static fn (array $c): bool => 'ship' === $c['transition'],
        ));
        self::assertCount(1, $transitions);
        self::assertSame($commande->getReference(), $transitions[0]['order']);
        self::assertSame(['paid'], $transitions[0]['from']);
        self::assertSame(['shipped'], $transitions[0]['to']);
        self::assertSame($admin->getId()->toRfc4122(), $transitions[0]['author']);
        self::assertStringNotContainsString($admin->getEmail(), json_encode($transitions, \JSON_THROW_ON_ERROR));
    }
}
