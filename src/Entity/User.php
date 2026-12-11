<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'Un compte existe déjà avec cette adresse email.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    /** Mot de passe haché uniquement (jamais le mot de passe en clair). */
    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[\p{L}\p{M}\' .-]+$/u', message: 'Le prénom ne peut contenir que des lettres, espaces, apostrophes, points et tirets.')]
    private string $firstName;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[\p{L}\p{M}\' .-]+$/u', message: 'Le nom ne peut contenir que des lettres, espaces, apostrophes, points et tirets.')]
    private string $lastName;

    /** Adresse email prouvée (lien signé ou réinitialisation de mot de passe) : jamais modifiable librement. */
    #[ORM\Column(options: ['default' => false])]
    private bool $isVerified = false;

    /** @var Collection<int, Order> */
    #[ORM\OneToMany(targetEntity: Order::class, mappedBy: 'customer')]
    private Collection $orders;

    public function __construct(string $email, string $firstName, string $lastName)
    {
        $this->id = Uuid::v7();
        $this->setEmail($email);
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->orders = new ArrayCollection();
        $this->initializeTimestamps();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        /** @var non-empty-string $identifiant */
        $identifiant = $this->email;

        return $identifiant;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    /**
     * Ajoute ou retire ROLE_ADMIN sans toucher aux autres rôles.
     */
    public function setAdmin(bool $admin): static
    {
        $roles = array_values(array_filter($this->roles, static fn (string $role): bool => 'ROLE_ADMIN' !== $role));
        if ($admin) {
            $roles[] = 'ROLE_ADMIN';
        }
        $this->roles = $roles;

        return $this;
    }

    /**
     * Compte de démonstration (marqueur ROLE_DEMO, sans effet sur les droits) : exclu de la réinitialisation du mot de passe.
     */
    public function isDemo(): bool
    {
        return \in_array('ROLE_DEMO', $this->roles, true);
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    /**
     * Seule voie d'écriture : l'appelant a établi la preuve de possession de la boîte email.
     */
    public function markEmailVerified(): static
    {
        $this->isVerified = true;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * @return Collection<int, Order>
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    /**
     * Aucune donnée sensible temporaire n'est conservée sur l'entité (dépréciée depuis Symfony 7.3).
     */
    #[\Deprecated('Aucune donnée temporaire à effacer.', since: 'symfony/security-core 7.3')]
    public function eraseCredentials(): void
    {
    }

    /**
     * Le mot de passe haché n'est jamais écrit tel quel en session : seule son empreinte crc32c l'est
     * (la session reste invalidée après un changement de mot de passe).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    public function __toString(): string
    {
        return $this->firstName.' '.$this->lastName;
    }
}
