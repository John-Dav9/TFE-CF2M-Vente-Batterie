<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Exception\InsufficientStockException;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_active_created', columns: ['is_active', 'created_at'])]
#[ORM\Index(name: 'idx_product_brand', columns: ['brand'])]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product implements \Stringable
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'products')]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Category $category;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000)]
    private ?string $description = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $brand = null;

    /** Prix unitaire en centimes d'euro. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(1_000_000)]
    private int $priceInCents;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $stock = 0;

    /** Nom du fichier seul, géré par Vich (mapping « products »). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], maxWidth: 4000, maxHeight: 4000, maxPixels: 16_000_000, detectCorrupted: true)]
    private ?File $imageFile = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    public function __construct(string $name, Category $category, int $priceInCents)
    {
        $this->id = Uuid::v7();
        $this->name = $name;
        $this->category = $category;
        $this->priceInCents = $priceInCents;
        $this->initializeTimestamps();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    /**
     * Stock initial, réservé aux produits pas encore persistés (fixtures, formulaire de création).
     * Sur un produit existant, les mouvements passent par decreaseStock() / increaseStock()
     * (ProductStockService::adjust() pour le back-office).
     */
    public function initializeStock(int $stock): static
    {
        if ($stock < 0) {
            throw new \InvalidArgumentException('Le stock ne peut pas être négatif.');
        }
        $this->stock = $stock;

        return $this;
    }

    /**
     * @throws \InvalidArgumentException  si la quantité est inférieure à 1
     * @throws InsufficientStockException si le stock disponible est insuffisant
     */
    public function decreaseStock(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à retirer doit être supérieure ou égale à 1.');
        }
        if ($quantity > $this->stock) {
            throw new InsufficientStockException(\sprintf('Stock insuffisant pour « %s » : %d demandé, %d disponible.', $this->name, $quantity, $this->stock));
        }
        $this->stock -= $quantity;
    }

    /**
     * @throws \InvalidArgumentException si la quantité est inférieure à 1
     */
    public function increaseStock(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être supérieure ou égale à 1.');
        }
        $this->stock += $quantity;
    }

    public function isAvailable(): bool
    {
        return $this->isActive && $this->stock > 0;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            // Force Doctrine à détecter une modification : sinon Vich n'enregistre pas le fichier.
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    #[Assert\Callback]
    public function validateCategory(ExecutionContextInterface $context): void
    {
        if (isset($this->category) && $this->category->isRoot()) {
            $context->buildViolation('Un produit doit être rattaché à une sous-catégorie, pas à une catégorie racine.')
                ->atPath('category')->addViolation();
        }
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
