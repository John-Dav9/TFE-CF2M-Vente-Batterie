<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Cart\Cart;
use App\Exception\CartException;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Panier : lignes, quantités et sous-total. L'état vit en session, rien n'est transmis par le client.
 */
#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public ?string $message = null;

    private ?Cart $cartCache = null;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCart(): Cart
    {
        return $this->cartCache ??= $this->cart->getCart();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $this->change($productId, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $this->change($productId, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $this->cart->remove($productId);
        $this->done();
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->done();
    }

    private function change(string $productId, int $delta): void
    {
        try {
            $current = $this->cart->quantityOf($productId);
            $effective = $this->cart->setQuantity($productId, max(0, $current + $delta));

            if ($delta > 0 && $effective <= $current) {
                $this->message = \sprintf('Quantité limitée à %d.', $effective);
            }
        } catch (CartException $e) {
            $this->message = $e->getMessage();
        }

        $this->done();
    }

    private function done(): void
    {
        $this->cartCache = null;
        $this->emit('cart:updated');
    }
}
