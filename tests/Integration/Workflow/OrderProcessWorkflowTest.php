<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\EventSubscriber\OrderCheckoutGuardSubscriber;
use App\ValueObject\ShippingAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

final class OrderProcessWorkflowTest extends KernelTestCase
{
    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get('state_machine.order_process');
    }

    private function commandeComplete(): Order
    {
        $commande = new Order(new User('c@test.local', 'Claire', 'Martin'));
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));
        $commande->addProduct((new Product('Ride', $categorie, 1999))->initializeStock(5), 2);
        $commande->setShippingAddress(new ShippingAddress('Claire Martin', 'Rue 1', null, '1000', 'Bruxelles', 'BE'));

        return $commande;
    }

    private function commandeA(OrderStatus $statut): Order
    {
        $commande = $this->commandeComplete();
        // Les tests peuvent positionner un état directement (interdit seulement dans src/).
        $commande->setMarking($statut);

        return $commande;
    }

    /**
     * @return list<string>
     */
    private function transitionsActivees(Order $commande): array
    {
        $noms = array_map(static fn ($t): string => $t->getName(), $this->workflow()->getEnabledTransitions($commande));
        sort($noms);

        return $noms;
    }

    public function testLesPlacesCorrespondentExactementAuxCasDeOrderStatus(): void
    {
        self::bootKernel();

        $places = array_keys($this->workflow()->getDefinition()->getPlaces());
        $attendues = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        self::assertEqualsCanonicalizing($attendues, $places, 'Les places du workflow doivent être exactement les cas de OrderStatus.');
        self::assertSame(['cart'], $this->workflow()->getDefinition()->getInitialPlaces());
    }

    /**
     * @return iterable<string, array{OrderStatus, list<string>}>
     */
    public static function transitionsParPlace(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, ['checkout']];
        yield 'pending_payment' => [OrderStatus::PendingPayment, ['cancel', 'pay']];
        yield 'paid' => [OrderStatus::Paid, ['refund', 'ship']];
        yield 'shipped' => [OrderStatus::Shipped, ['refund']];
        yield 'cancelled' => [OrderStatus::Cancelled, []];
        yield 'refunded' => [OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $attendues
     */
    #[DataProvider('transitionsParPlace')]
    public function testTransitionsActiveesDepuisChaquePlace(OrderStatus $statut, array $attendues): void
    {
        self::bootKernel();

        self::assertSame($attendues, $this->transitionsActivees($this->commandeA($statut)), \sprintf('Transitions autorisées depuis « %s ».', $statut->value));
    }

    public function testParcoursNominalJusquALExpedition(): void
    {
        self::bootKernel();
        $commande = $this->commandeComplete();
        self::assertSame(OrderStatus::Cart, $commande->getStatus());

        foreach ([['checkout', OrderStatus::PendingPayment], ['pay', OrderStatus::Paid], ['ship', OrderStatus::Shipped], ['refund', OrderStatus::Refunded]] as [$transition, $statut]) {
            $this->workflow()->apply($commande, $transition);
            self::assertSame($statut, $commande->getStatus(), \sprintf('Après « %s ».', $transition));
        }
    }

    public function testAnnulationDepuisEnAttenteDePaiement(): void
    {
        self::bootKernel();
        $commande = $this->commandeA(OrderStatus::PendingPayment);

        $this->workflow()->apply($commande, 'cancel');

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
    }

    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function transitionsRefusees(): iterable
    {
        yield 'payer un panier' => [OrderStatus::Cart, 'pay'];
        yield 'annuler un panier' => [OrderStatus::Cart, 'cancel'];
        yield 'expédier avant paiement' => [OrderStatus::PendingPayment, 'ship'];
        yield 'rembourser avant paiement' => [OrderStatus::PendingPayment, 'refund'];
        yield 'annuler une commande payée' => [OrderStatus::Paid, 'cancel'];
        yield 'payer deux fois' => [OrderStatus::Paid, 'pay'];
        yield 'annuler une commande expédiée' => [OrderStatus::Shipped, 'cancel'];
        yield 'réexpédier' => [OrderStatus::Shipped, 'ship'];
        yield 'payer une commande annulée' => [OrderStatus::Cancelled, 'pay'];
        yield 'annuler deux fois' => [OrderStatus::Cancelled, 'cancel'];
        yield 'rembourser deux fois' => [OrderStatus::Refunded, 'refund'];
        yield 'expédier une commande remboursée' => [OrderStatus::Refunded, 'ship'];
    }

    #[DataProvider('transitionsRefusees')]
    public function testTransitionsRefusees(OrderStatus $depart, string $transition): void
    {
        self::bootKernel();
        $commande = $this->commandeA($depart);

        self::assertFalse($this->workflow()->can($commande, $transition));

        try {
            $this->workflow()->apply($commande, $transition);
            self::fail('NotEnabledTransitionException attendue.');
        } catch (NotEnabledTransitionException) {
            self::assertSame($depart, $commande->getStatus(), 'Une transition refusée ne doit pas changer le statut.');
        }
    }

    public function testTransitionInconnueEstRefusee(): void
    {
        self::bootKernel();

        $commande = $this->commandeComplete();
        self::assertFalse($this->workflow()->can($commande, 'teleporter'));

        $this->expectException(\Symfony\Component\Workflow\Exception\UndefinedTransitionException::class);
        $this->workflow()->apply($commande, 'teleporter');
    }

    public function testGardeCheckoutBloqueUnePanierSansLigne(): void
    {
        self::bootKernel();
        $commande = new Order(new User('c@test.local', 'C', 'C'));
        $commande->setShippingAddress(new ShippingAddress('C C', 'Rue 1', null, '1000', 'Bruxelles', 'BE'));

        $blockers = $this->workflow()->buildTransitionBlockerList($commande, 'checkout');

        self::assertFalse($this->workflow()->can($commande, 'checkout'));
        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($blockers));
        self::assertContains(OrderCheckoutGuardSubscriber::CODE_NO_ITEMS, $codes);
    }

    public function testGardeCheckoutBloqueSansAdresse(): void
    {
        self::bootKernel();
        $commande = new Order(new User('c@test.local', 'C', 'C'));
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));
        $commande->addProduct((new Product('Ride', $categorie, 1000))->initializeStock(5), 1);

        self::assertFalse($this->workflow()->can($commande, 'checkout'));
        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($this->workflow()->buildTransitionBlockerList($commande, 'checkout')));
        self::assertSame([OrderCheckoutGuardSubscriber::CODE_NO_ADDRESS], $codes);
    }

    public function testGardeCheckoutBloqueUnPaysNonLivre(): void
    {
        self::bootKernel();
        $commande = $this->commandeComplete();
        // Nouvelle commande avec un pays hors liste
        $horsListe = new Order(new User('d@test.local', 'D', 'D'));
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));
        $horsListe->addProduct((new Product('Ride', $categorie, 1000))->initializeStock(5), 1);
        $horsListe->setShippingAddress(new ShippingAddress('D D', 'Rue 1', null, '10115', 'Berlin', 'DE'));

        self::assertTrue($this->workflow()->can($commande, 'checkout'));
        self::assertFalse($this->workflow()->can($horsListe, 'checkout'));
    }

    public function testEchecDeLaGardeLaisseLeStatutInchange(): void
    {
        self::bootKernel();
        $commande = new Order(new User('c@test.local', 'C', 'C'));

        try {
            $this->workflow()->apply($commande, 'checkout');
            self::fail('NotEnabledTransitionException attendue.');
        } catch (NotEnabledTransitionException $e) {
            self::assertSame(OrderStatus::Cart, $commande->getStatus());
            self::assertNotEmpty($e->getTransitionBlockerList(), 'Les blockers de la garde sont exposés.');
        }
    }
}
