<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Exception\CartException;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » de la fiche produit.
 */
#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public Product $product;

    /** Seule donnée modifiable côté client : toujours revalidée et plafonnée par CartService. */
    #[LiveProp(writable: true)]
    public int $quantity = 1;

    /** Message de la dernière action (recalculé à chaque requête, non transmis au client). */
    public ?string $message = null;

    public bool $error = false;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getMaxQuantity(): int
    {
        return $this->cart->maxFor($this->product);
    }

    #[LiveAction]
    public function add(): void
    {
        try {
            $before = $this->cart->quantityOf($this->product->getId());
            $requested = max(1, $this->quantity);
            $effective = $this->cart->add($this->product->getId(), $requested);

            $this->message = $effective < $before + $requested
                ? \sprintf('Quantité limitée à %d.', $effective)
                : 'Produit ajouté au panier.';
            $this->emit('cart:updated');
        } catch (CartException $e) {
            $this->message = $e->getMessage();
            $this->error = true;
        }

        $this->quantity = 1;
    }
}
