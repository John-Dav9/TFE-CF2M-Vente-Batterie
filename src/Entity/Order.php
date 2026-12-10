<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\ValueObject\ShippingAddress;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_customer_created', columns: ['customer_id', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    use TimestampableTrait;

    private const CROCKFORD_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false, onDelete: 'RESTRICT')]
    private User $customer;

    /** Référence lisible : CMD-AAAAMMJJ-XXXXXX. */
    #[ORM\Column(length: 20)]
    private string $reference;

    /** Modifié uniquement par le workflow « order_process » (via setMarking). */
    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $totalInCents = 0;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $shippingRecipient = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shippingLine1 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shippingLine2 = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $shippingPostalCode = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shippingCity = null;

    #[ORM\Column(type: Types::STRING, length: 2, nullable: true, options: ['fixed' => true])]
    private ?string $shippingCountry = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $shippingPhone = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    public function __construct(User $customer)
    {
        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->reference = self::generateReference();
        $this->items = new ArrayCollection();
        $this->initializeTimestamps();
    }

    private static function generateReference(): string
    {
        $bytes = random_bytes(6);
        $suffix = '';
        for ($i = 0; $i < 6; ++$i) {
            $suffix .= self::CROCKFORD_ALPHABET[\ord($bytes[$i]) & 31];
        }

        return 'CMD-'.(new \DateTimeImmutable())->format('Ymd').'-'.$suffix;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process ».
     */
    public function getMarking(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process » : ne jamais l'appeler
     *           depuis le code métier (le statut ne change que par une transition).
     *
     * @param array<string, mixed> $context
     */
    public function setMarking(OrderStatus $marking, array $context = []): void
    {
        $this->status = $marking;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Ajoute une ligne figée (snapshot du produit) et recalcule le total.
     *
     * @throws \LogicException           si la commande n'est plus à l'état « cart »
     * @throws \InvalidArgumentException si la quantité est inférieure à 1
     */
    public function addProduct(Product $product, int $quantity): OrderItem
    {
        $this->assertIsCart('modifier les lignes');

        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);
        $this->recalculateTotal();

        return $item;
    }

    private function recalculateTotal(): void
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalInCents();
        }
        $this->totalInCents = $total;
    }

    /**
     * @throws \LogicException si la commande n'est plus à l'état « cart »
     */
    public function setShippingAddress(ShippingAddress $address): void
    {
        $this->assertIsCart("modifier l'adresse de livraison");

        $this->shippingRecipient = $address->recipient;
        $this->shippingLine1 = $address->line1;
        $this->shippingLine2 = $address->line2;
        $this->shippingPostalCode = $address->postalCode;
        $this->shippingCity = $address->city;
        $this->shippingCountry = $address->country;
        $this->shippingPhone = $address->phone;
    }

    public function hasShippingAddress(): bool
    {
        return null !== $this->shippingRecipient
            && null !== $this->shippingLine1
            && null !== $this->shippingPostalCode
            && null !== $this->shippingCity
            && null !== $this->shippingCountry;
    }

    public function getShippingAddress(): ?ShippingAddress
    {
        if (!$this->hasShippingAddress()) {
            return null;
        }

        return new ShippingAddress(
            (string) $this->shippingRecipient,
            (string) $this->shippingLine1,
            $this->shippingLine2,
            (string) $this->shippingPostalCode,
            (string) $this->shippingCity,
            (string) $this->shippingCountry,
            $this->shippingPhone,
        );
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function markPaidAt(\DateTimeImmutable $paidAt): void
    {
        if (OrderStatus::Paid !== $this->status) {
            throw new \LogicException(\sprintf('Impossible de dater le paiement : la commande %s n\'est pas payée (statut « %s »).', $this->reference, $this->status->value));
        }

        $this->paidAt = $paidAt;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function markShippedAt(\DateTimeImmutable $shippedAt): void
    {
        if (OrderStatus::Shipped !== $this->status) {
            throw new \LogicException(\sprintf('Impossible de dater l\'expédition : la commande %s n\'est pas expédiée (statut « %s »).', $this->reference, $this->status->value));
        }

        $this->shippedAt = $shippedAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function markRefundedAt(\DateTimeImmutable $refundedAt): void
    {
        if (OrderStatus::Refunded !== $this->status) {
            throw new \LogicException(\sprintf('Impossible de dater le remboursement : la commande %s n\'est pas remboursée (statut « %s »).', $this->reference, $this->status->value));
        }

        $this->refundedAt = $refundedAt;
    }

    private function assertIsCart(string $action): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException(\sprintf('Impossible de %s : la commande %s n\'est plus un panier (statut « %s »).', $action, $this->reference, $this->status->value));
        }
    }
}
