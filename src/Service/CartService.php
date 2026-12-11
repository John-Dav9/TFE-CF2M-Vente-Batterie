<?php

declare(strict_types=1);

namespace App\Service;

use App\Cart\Cart;
use App\Cart\CartLine;
use App\Entity\Product;
use App\Exception\CartException;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Panier en session : uniquement des paires [UUID du produit => quantité].
 * Les prix, noms et stocks sont toujours relus dans le catalogue.
 */
final class CartService
{
    public const SESSION_KEY = 'app_cart';
    public const MAX_QUANTITY_PER_LINE = 10;
    public const MAX_LINES = 30;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Ajoute (cumule) une quantité ; renvoie la quantité effective de la ligne après plafonnement.
     *
     * @throws CartException
     */
    public function add(string|Uuid $productId, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw CartException::invalidQuantity();
        }

        $id = $this->normalizeId($productId);
        $content = $this->readContent();

        return $this->store($id, ($content[$id] ?? 0) + min($quantity, self::MAX_QUANTITY_PER_LINE), $content);
    }

    /**
     * Fixe la quantité d'une ligne (0 la supprime) ; renvoie la quantité effective.
     *
     * @throws CartException
     */
    public function setQuantity(string|Uuid $productId, int $quantity): int
    {
        if ($quantity < 0) {
            throw CartException::invalidQuantity();
        }

        $id = $this->normalizeId($productId);

        if (0 === $quantity) {
            $this->remove($id);

            return 0;
        }

        return $this->store($id, min($quantity, self::MAX_QUANTITY_PER_LINE), $this->readContent());
    }

    public function remove(string|Uuid $productId): void
    {
        $id = $this->tryNormalizeId($productId);
        $content = $this->readContent();

        if (null === $id || !isset($content[$id])) {
            return;
        }

        unset($content[$id]);
        $this->write($content);
    }

    public function clear(): void
    {
        $session = $this->readSession();
        $session?->remove(self::SESSION_KEY);
    }

    /**
     * Quantité actuelle d'une ligne, lue en session seule.
     */
    public function quantityOf(string|Uuid $productId): int
    {
        $id = $this->tryNormalizeId($productId);

        return null === $id ? 0 : ($this->readContent()[$id] ?? 0);
    }

    /**
     * Somme des quantités, sans requête SQL (compteur d'en-tête).
     */
    public function countItems(): int
    {
        return array_sum($this->readContent());
    }

    /**
     * Panier rapproché du catalogue (une seule requête) ; les corrections sont réécrites en session.
     */
    public function getCart(): Cart
    {
        $content = $this->readContent();

        if ([] === $content) {
            return new Cart();
        }

        $byId = [];
        foreach ($this->products->findActiveByIds(array_keys($content)) as $product) {
            $byId[$product->getId()->toRfc4122()] = $product;
        }

        $lines = [];
        $notices = [];
        $corrected = [];

        foreach ($content as $id => $quantity) {
            $product = $byId[$id] ?? null;

            if (null === $product || !$product->isAvailable()) {
                $notices[] = null === $product
                    ? "Un produit n'est plus disponible et a été retiré de votre panier."
                    : \sprintf('« %s » n\'est plus disponible et a été retiré de votre panier.', $product->getName());

                continue;
            }

            $max = $this->maxFor($product);
            if ($quantity > $max) {
                $notices[] = \sprintf('La quantité de « %s » a été limitée à %d.', $product->getName(), $max);
                $quantity = $max;
            }

            $corrected[$id] = $quantity;
            $lines[] = new CartLine($product, $quantity, $max, $product->getPriceInCents());
        }

        if ($corrected !== $content) {
            $this->write($corrected);
        }

        return new Cart($lines, $notices);
    }

    /**
     * Plafond d'une ligne : minimum entre le plafond fixe et le stock.
     */
    public function maxFor(Product $product): int
    {
        return min(self::MAX_QUANTITY_PER_LINE, $product->getStock());
    }

    /**
     * @param array<string, int> $content
     */
    private function store(string $id, int $quantity, array $content): int
    {
        $product = $this->products->find(Uuid::fromString($id));

        if (!$product instanceof Product || !$product->isActive()) {
            throw CartException::productNotFound();
        }

        if ($product->getStock() < 1) {
            throw CartException::outOfStock($product->getName());
        }

        if (!isset($content[$id]) && \count($content) >= self::MAX_LINES) {
            throw CartException::cartFull(self::MAX_LINES);
        }

        $effective = min($quantity, $this->maxFor($product));
        $content[$id] = $effective;
        $this->write($content);

        return $effective;
    }

    /**
     * @throws CartException
     */
    private function normalizeId(string|Uuid $productId): string
    {
        return $this->tryNormalizeId($productId) ?? throw CartException::invalidProductId();
    }

    private function tryNormalizeId(string|Uuid $productId): ?string
    {
        if ($productId instanceof Uuid) {
            return $productId->toRfc4122();
        }

        return Uuid::isValid($productId) ? Uuid::fromString($productId)->toRfc4122() : null;
    }

    /**
     * Session existante sans la démarrer : null si le visiteur n'en a pas encore.
     */
    private function readSession(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        return $session->isStarted() || $request->hasPreviousSession() ? $session : null;
    }

    /**
     * Contenu de la session revalidé : structure, UUID, quantités entières dans les bornes.
     *
     * @return array<string, int>
     */
    private function readContent(): array
    {
        $raw = $this->readSession()?->get(self::SESSION_KEY);

        if (!\is_array($raw)) {
            return [];
        }

        $content = [];
        foreach ($raw as $id => $quantity) {
            $normalized = \is_string($id) ? $this->tryNormalizeId($id) : null;

            if (null === $normalized || !\is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY_PER_LINE) {
                continue;
            }

            $content[$normalized] = $quantity;
            if (\count($content) >= self::MAX_LINES) {
                break;
            }
        }

        return $content;
    }

    /**
     * @param array<string, int> $content
     */
    private function write(array $content): void
    {
        $session = $this->requestStack->getSession();

        if ([] === $content) {
            $session->remove(self::SESSION_KEY);

            return;
        }

        $session->set(self::SESSION_KEY, $content);
    }
}
