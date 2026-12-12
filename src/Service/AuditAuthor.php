<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Auteur d'une action pour le journal « audit » : UUID de l'utilisateur connecté (jamais son email,
 * donnée personnelle), ou « système » hors requête authentifiée (CLI, Scheduler, worker).
 */
final class AuditAuthor
{
    public const SYSTEM = 'système';

    public function __construct(private readonly Security $security)
    {
    }

    public function current(): string
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->getId()->toRfc4122() : self::SYSTEM;
    }

    /**
     * Compte de démonstration (marqueur ROLE_DEMO) : permet de le distinguer dans le journal.
     */
    public function isDemoAccount(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->isDemo();
    }
}
