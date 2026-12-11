<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\CategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Catégorie (racine) ou sous-catégorie : hiérarchie à deux niveaux exactement.
 * Les produits ne se rattachent qu'à une sous-catégorie.
 */
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'category')]
#[ORM\Index(name: 'idx_category_parent_position', columns: ['parent_id', 'position'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['slug'], message: 'Ce slug est déjà utilisé par une autre catégorie.')]
class Category implements \Stringable
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'RESTRICT')]
    private ?self $parent = null;

    /** @var Collection<int, self> */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent')]
    #[ORM\OrderBy(['position' => 'ASC', 'name' => 'ASC'])]
    private Collection $children;

    /** @var Collection<int, Product> */
    #[ORM\OneToMany(targetEntity: Product::class, mappedBy: 'category', fetch: 'EXTRA_LAZY')]
    private Collection $products;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    /** Calculé depuis le nom s'il est vide (voir CategorySlugListener). */
    #[ORM\Column(length: 120, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.')]
    private string $slug = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 32767)]
    private int $position = 0;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->children = new ArrayCollection();
        $this->products = new ArrayCollection();
        $this->initializeTimestamps();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    /**
     * @throws \InvalidArgumentException si le parent est la catégorie elle-même ou n'est pas une racine
     */
    public function setParent(?self $parent): static
    {
        if (null !== $parent) {
            if ($parent === $this) {
                throw new \InvalidArgumentException('Une catégorie ne peut pas être son propre parent.');
            }
            if (null !== $parent->getParent()) {
                throw new \InvalidArgumentException('Le parent doit être une catégorie racine (2 niveaux maximum).');
            }
        }
        $this->parent = $parent;

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    /**
     * @return Collection<int, Product>
     */
    public function getProducts(): Collection
    {
        return $this->products;
    }

    public function isRoot(): bool
    {
        return null === $this->parent;
    }

    public function isSubCategory(): bool
    {
        return null !== $this->parent;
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    #[Assert\Callback]
    public function validateHierarchy(ExecutionContextInterface $context): void
    {
        if (null !== $this->parent) {
            if ($this->parent === $this) {
                $context->buildViolation('Une catégorie ne peut pas être son propre parent.')
                    ->atPath('parent')->addViolation();

                return;
            }
            if (null !== $this->parent->getParent()) {
                $context->buildViolation('Le parent doit être une catégorie racine (2 niveaux maximum).')
                    ->atPath('parent')->addViolation();
            }
            if (null !== $this->id && !$this->children->isEmpty()) {
                $context->buildViolation('Une catégorie qui a des sous-catégories ne peut pas devenir sous-catégorie.')
                    ->atPath('parent')->addViolation();
            }

            return;
        }

        // Racine : ne peut pas contenir de produits directement.
        if (null !== $this->id && !$this->products->isEmpty()) {
            $context->buildViolation('Une sous-catégorie qui contient des produits ne peut pas devenir racine.')
                ->atPath('parent')->addViolation();
        }
    }

    public function __toString(): string
    {
        return null !== $this->parent ? $this->parent->getName().' > '.$this->name : $this->name;
    }
}
