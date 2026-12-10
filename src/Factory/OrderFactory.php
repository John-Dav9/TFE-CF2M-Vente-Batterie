<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\ValueObject\ShippingAddress;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Commandes de test et de démonstration, amenées à l'état voulu par les transitions du workflow
 * « order_process » (jamais par setMarking) : les gardes et écouteurs s'exécutent donc comme en production.
 *
 * Attributs : « customer » (User, créé à la volée), « lines » (liste de [Product, quantité] ;
 * un produit par défaut sinon), « country » (code ISO, « BE » par défaut), « postalCode » et « city » (1000 / Bruxelles par défaut ;
 * à fournir ensemble avec un autre pays pour obtenir un code postal valide), « status » (OrderStatus,
 * « pending_payment » par défaut). Montants en centimes (int).
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    /** Transitions à appliquer, dans l'ordre, pour atteindre chaque état. */
    private const PATHS = [
        'cart' => [],
        'pending_payment' => ['checkout'],
        'paid' => ['checkout', 'pay'],
        'shipped' => ['checkout', 'pay', 'ship'],
        'cancelled' => ['checkout', 'cancel'],
        'refunded' => ['checkout', 'pay', 'refund'],
    ];

    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'customer' => UserFactory::new(),
            'lines' => [],
            'country' => 'BE',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'status' => OrderStatus::PendingPayment,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): Order {
            /** @var User $customer */
            $customer = $attributes['customer'];
            $lines = [] === $attributes['lines']
                ? [[ProductFactory::createOne(['priceInCents' => 1000, 'stock' => 10]), 1]]
                : $attributes['lines'];

            $order = new Order($customer);
            foreach ($lines as [$product, $quantity]) {
                /** @var Product $product */
                $order->addProduct($product, $quantity);
            }
            $order->setShippingAddress(new ShippingAddress($customer->getFirstName().' '.$customer->getLastName(), '12 rue de la Paix', null, (string) $attributes['postalCode'], (string) $attributes['city'], (string) $attributes['country']));

            /** @var OrderStatus $status */
            $status = $attributes['status'];
            foreach (self::PATHS[$status->value] as $transition) {
                $this->orderProcess->apply($order, $transition);
            }

            return $order;
        });
    }
}
