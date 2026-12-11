<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\EventSubscriber\OrderCheckoutGuardSubscriber;
use App\ValueObject\ShippingAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderCheckoutGuardSubscriberTest extends TestCase
{
    private function commande(bool $avecLigne = true, ?string $pays = 'BE', int $prix = 1000): Order
    {
        $commande = new Order(new User('c@test.local', 'C', 'C'));
        if ($avecLigne) {
            $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));
            $commande->addProduct((new Product('Ride', $categorie, $prix))->initializeStock(5), 1);
        }
        if (null !== $pays) {
            $commande->setShippingAddress(new ShippingAddress('Claire Martin', 'Rue 1', null, '1000', 'Bruxelles', $pays));
        }

        return $commande;
    }

    /**
     * @return list<string> codes des blockers
     */
    private function codes(Order $commande): array
    {
        $event = new GuardEvent($commande, new Marking(['cart' => 1]), new Transition('checkout', 'cart', 'pending_payment'));
        (new OrderCheckoutGuardSubscriber())->onGuardCheckout($event);

        return array_map(static fn ($b): string => $b->getCode(), array_values(iterator_to_array($event->getTransitionBlockerList())));
    }

    public function testEcouteLaGardeDeCheckout(): void
    {
        self::assertArrayHasKey('workflow.order_process.guard.checkout', OrderCheckoutGuardSubscriber::getSubscribedEvents());
    }

    public function testCommandeCompleteNEstPasBloquee(): void
    {
        self::assertSame([], $this->codes($this->commande()));
    }

    public function testCommandeSansLigneBloquee(): void
    {
        $codes = $this->codes($this->commande(avecLigne: false));

        self::assertContains(OrderCheckoutGuardSubscriber::CODE_NO_ITEMS, $codes);
        self::assertContains(OrderCheckoutGuardSubscriber::CODE_ZERO_TOTAL, $codes);
    }

    public function testCommandeSansAdresseBloquee(): void
    {
        self::assertSame([OrderCheckoutGuardSubscriber::CODE_NO_ADDRESS], $this->codes($this->commande(pays: null)));
    }

    public function testPaysNonLivreBloque(): void
    {
        self::assertSame([OrderCheckoutGuardSubscriber::CODE_COUNTRY_NOT_SERVED], $this->codes($this->commande(pays: 'DE')));
    }

    public function testTotalNulBloque(): void
    {
        self::assertSame([OrderCheckoutGuardSubscriber::CODE_ZERO_TOTAL], $this->codes($this->commande(prix: 0)));
    }

    public function testLesMessagesSontEnFrancais(): void
    {
        $event = new GuardEvent($this->commande(avecLigne: false, pays: null), new Marking(['cart' => 1]), new Transition('checkout', 'cart', 'pending_payment'));
        (new OrderCheckoutGuardSubscriber())->onGuardCheckout($event);

        $messages = array_map(static fn ($b): string => $b->getMessage(), array_values(iterator_to_array($event->getTransitionBlockerList())));
        self::assertContains('La commande ne contient aucun article.', $messages);
        self::assertContains('L\'adresse de livraison est manquante.', $messages);
    }

    public function testUnSujetQuiNEstPasUneCommandeEstIgnore(): void
    {
        $event = new GuardEvent(new \stdClass(), new Marking(['cart' => 1]), new Transition('checkout', 'cart', 'pending_payment'));
        (new OrderCheckoutGuardSubscriber())->onGuardCheckout($event);

        self::assertFalse($event->isBlocked());
    }
}
