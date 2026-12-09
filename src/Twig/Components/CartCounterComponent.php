<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Lien « Panier » de l'en-tête avec le nombre d'articles (lu en session, sans requête SQL).
 */
#[AsLiveComponent]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->countItems();
    }

    /** Ne fait rien : l'écoute de l'événement suffit à provoquer un nouveau rendu. */
    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
    }
}
