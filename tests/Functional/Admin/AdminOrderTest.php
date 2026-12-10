<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\OrderService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class AdminOrderTest extends AdminWebTestCase
{
    private function statut(Order $commande): OrderStatus
    {
        return $this->relire(Order::class, $commande->getId())->getStatus();
    }

    /**
     * Soumet le formulaire de transition affiché sur le détail (jeton CSRF réel de la session).
     */
    private function transition(Order $commande, string $action): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/commandes/'.$commande->getId());
        $form = $crawler->filter(\sprintf('form[action$="/%s"]', $action));
        self::assertCount(1, $form, \sprintf('Le bouton « %s » doit être affiché.', $action));

        return $this->client->submit($form->form());
    }

    public function testIndexEtDetailAfficheLeSnapshotMemeSiLeProduitChange(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['name' => 'Caisse claire d\'origine', 'priceInCents' => 12345, 'stock' => 10]);
        $commande = OrderFactory::createOne(['lines' => [[$produit, 2]], 'status' => OrderStatus::Paid]);

        $em = $this->entityManager();
        $reel = $em->find(Product::class, $produit->getId());
        $reel->setName('Produit renommé')->setPriceInCents(99900);
        $em->flush();
        $em->clear();

        $this->client->request('GET', '/admin/commandes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorTextContains('body', '246,90', 'Le total de l\'index doit rester celui du snapshot (2 x 123,45).');

        $this->client->request('GET', '/admin/commandes/'.$commande->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Caisse claire d\'origine', 'Le nom du snapshot doit être affiché.');
        self::assertSelectorTextContains('body', '123,45', 'Le prix unitaire du snapshot doit être affiché.');
        self::assertSelectorTextNotContains('body', 'Produit renommé', 'Le nom courant du produit ne doit pas apparaître.');
        self::assertSelectorTextNotContains('body', '999,00', 'Le prix courant du produit ne doit pas apparaître.');
    }

    /**
     * @return iterable<string, array{OrderStatus, list<string>}>
     */
    public static function actionsParEtat(): iterable
    {
        yield 'en attente de paiement' => [OrderStatus::PendingPayment, ['annuler']];
        yield 'payée' => [OrderStatus::Paid, ['expedier', 'rembourser']];
        yield 'expédiée' => [OrderStatus::Shipped, ['rembourser']];
        yield 'annulée' => [OrderStatus::Cancelled, []];
        yield 'remboursée' => [OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $attendues
     */
    #[DataProvider('actionsParEtat')]
    public function testActionsAfficheesSelonLEtat(OrderStatus $etat, array $attendues): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => $etat]);

        $crawler = $this->client->request('GET', '/admin/commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        foreach (['expedier', 'annuler', 'rembourser'] as $action) {
            self::assertCount(
                \in_array($action, $attendues, true) ? 1 : 0,
                $crawler->filter(\sprintf('form[action$="/%s"]', $action)),
                \sprintf('Action « %s » pour une commande « %s ».', $action, $etat->label()),
            );
        }
    }

    public function testExpedierPasseEnExpedieeAvecDateEtEmail(): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $this->transition($commande, 'expedier');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/admin/commandes/'.$commande->getId());
        self::assertEmailCount(1);
        self::assertEmailSubjectContains(self::getMailerMessage(), $commande->getReference());
        $relue = $this->relire(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Shipped, $relue->getStatus());
        self::assertNotNull($relue->getShippedAt(), 'La date d\'expédition doit être posée.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'marquée comme expédiée', 'Le flash de succès doit être affiché.');
    }

    public function testRembourserNeRemetPasLeStock(): void
    {
        $this->connecterAdmin();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = OrderFactory::createOne(['lines' => [[$produit, 3]], 'status' => OrderStatus::Paid]);
        self::assertSame(7, $this->relire(Product::class, $produit->getId())->getStock(), 'Précondition : le paiement a décrémenté le stock.');

        $this->transition($commande, 'rembourser');

        self::assertResponseStatusCodeSame(303);
        $relue = $this->relire(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Refunded, $relue->getStatus());
        self::assertNotNull($relue->getRefundedAt());
        self::assertSame(7, $this->relire(Product::class, $produit->getId())->getStock(), 'Le remboursement ne remet pas le stock.');
    }

    public function testAnnulerUneCommandeEnAttente(): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);

        $this->transition($commande, 'annuler');

        self::assertResponseStatusCodeSame(303);
        self::assertSame(OrderStatus::Cancelled, $this->statut($commande));
    }

    /**
     * @return iterable<string, array{string, OrderStatus}>
     */
    public static function transitionsPostables(): iterable
    {
        yield 'expédier' => ['expedier', OrderStatus::Paid];
        yield 'annuler' => ['annuler', OrderStatus::PendingPayment];
        yield 'rembourser' => ['rembourser', OrderStatus::Paid];
    }

    #[DataProvider('transitionsPostables')]
    public function testJetonCsrfInvalideOuAbsentRefuseEn403(string $action, OrderStatus $etat): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => $etat]);
        $url = '/admin/commandes/'.$commande->getId().'/'.$action;

        $this->client->request('POST', $url, ['_token' => 'jeton-falsifie']);
        self::assertResponseStatusCodeSame(403, 'Un jeton invalide doit être refusé.');
        self::assertSame($etat, $this->statut($commande), 'Le statut doit rester inchangé (jeton invalide).');

        $this->client->request('POST', $url);
        self::assertResponseStatusCodeSame(403, 'Un jeton absent doit être refusé.');
        self::assertSame($etat, $this->statut($commande), 'Le statut doit rester inchangé (jeton absent).');
    }

    public function testTransitionDevenueImpossibleAfficheUnFlashEtLeStatutResteInchange(): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $crawler = $this->client->request('GET', '/admin/commandes/'.$commande->getId());
        $formulaire = $crawler->filter('form[action$="/expedier"]')->form();

        // Entre l'affichage et le clic, la commande est remboursée : « ship » n'est plus possible.
        $em = $this->entityManager();
        self::getContainer()->get(OrderService::class)->refund($em->find(Order::class, $commande->getId()));

        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger, .alert', 'Un message Flash doit être affiché.');
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSame(OrderStatus::Refunded, $this->statut($commande), 'Le statut doit rester « remboursée ».');
        self::assertNull($this->relire(Order::class, $commande->getId())->getShippedAt());
    }

    #[DataProvider('transitionsPostables')]
    public function testTransitionEnGetRefusee405(string $action, OrderStatus $etat): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => $etat]);

        $this->client->request('GET', '/admin/commandes/'.$commande->getId().'/'.$action);

        self::assertResponseStatusCodeSame(405, 'Une transition ne doit jamais passer par GET.');
        self::assertSame($etat, $this->statut($commande));
    }

    public function testCreationEditionEtSuppressionInterditesEn403(): void
    {
        $this->connecterAdmin();
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $this->client->request('GET', '/admin/commandes/new');
        self::assertResponseStatusCodeSame(403, 'Création interdite.');

        $this->client->request('GET', '/admin/commandes/'.$commande->getId().'/edit');
        self::assertResponseStatusCodeSame(403, 'Édition interdite.');

        $this->client->request('POST', '/admin/commandes/'.$commande->getId().'/delete', ['token' => 'x']);
        self::assertResponseStatusCodeSame(403, 'Suppression interdite.');
        self::assertNotNull($this->relire(Order::class, $commande->getId()));
    }

    public function testTransitionInterditeAUnSimpleClient(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $commande = OrderFactory::createOne(['status' => OrderStatus::Paid]);

        $this->client->request('POST', '/admin/commandes/'.$commande->getId().'/expedier', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    /**
     * Valeur réellement soumise par le filtre « Statut » (lue dans le formulaire de filtres rendu).
     */
    private function valeurDuFiltre(string $libelle): string
    {
        $crawler = $this->client->request('GET', '/admin/commandes/render-filters');
        $option = $crawler->filter('select[name="filters[status][value]"] option')->reduce(
            static fn (Crawler $o): bool => $libelle === trim($o->text()),
        );
        self::assertCount(1, $option, \sprintf('L\'option « %s » doit exister dans le filtre.', $libelle));

        return (string) $option->attr('value');
    }

    public function testFiltreParStatut(): void
    {
        $this->connecterAdmin();
        $payee = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $enAttente = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);
        $valeur = $this->valeurDuFiltre('Payée');

        $this->client->request('GET', '/admin/commandes', ['filters' => ['status' => ['comparison' => '=', 'value' => $valeur]]]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $payee->getReference());
        self::assertSelectorTextNotContains('body', $enAttente->getReference(), 'Le filtre doit exclure les autres statuts.');
    }

    public function testLiensDuTableauDeBordFiltrentLesCommandes(): void
    {
        $this->connecterAdmin();
        $payee = OrderFactory::createOne(['status' => OrderStatus::Paid]);
        $enAttente = OrderFactory::createOne(['status' => OrderStatus::PendingPayment]);

        $crawler = $this->client->request('GET', '/admin');
        $lien = $crawler->selectLink('Voir les commandes payées')->link();
        $this->client->click($lien);

        self::assertSelectorTextContains('body', $payee->getReference());
        self::assertSelectorTextNotContains('body', $enAttente->getReference(), 'Le lien « à expédier » ne doit lister que les commandes payées.');
    }
}
