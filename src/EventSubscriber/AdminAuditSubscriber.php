<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\AuditAuthor;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityDeletedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityUpdatedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityDeletedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Journalise (canal « audit ») les créations, modifications et suppressions faites dans le back-office :
 * entité, identifiant, auteur (UUID), IP et marqueur de compte de démonstration (ADR 0005, décision 7).
 * Aucune valeur de champ n'est journalisée (pas de donnée personnelle).
 */
final class AdminAuditSubscriber implements EventSubscriberInterface
{
    /** @var \WeakMap<object, string|null> identifiants relevés avant suppression (Doctrine remet à null les identifiants générés) */
    private \WeakMap $idsAvantSuppression;

    public function __construct(
        private readonly LoggerInterface $auditLogger,
        private readonly AuditAuthor $author,
        private readonly RequestStack $requestStack,
        private readonly EntityManagerInterface $entityManager,
    ) {
        $this->idsAvantSuppression = new \WeakMap();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AfterEntityPersistedEvent::class => 'onPersisted',
            AfterEntityUpdatedEvent::class => 'onUpdated',
            BeforeEntityDeletedEvent::class => 'onBeforeDeleted',
            AfterEntityDeletedEvent::class => 'onDeleted',
        ];
    }

    /**
     * @param AfterEntityPersistedEvent<object> $event
     */
    public function onPersisted(AfterEntityPersistedEvent $event): void
    {
        $this->log('create', $event->getEntityInstance());
    }

    /**
     * @param AfterEntityUpdatedEvent<object> $event
     */
    public function onUpdated(AfterEntityUpdatedEvent $event): void
    {
        $this->log('update', $event->getEntityInstance());
    }

    /**
     * @param BeforeEntityDeletedEvent<object> $event
     */
    public function onBeforeDeleted(BeforeEntityDeletedEvent $event): void
    {
        $entity = $event->getEntityInstance();
        $this->idsAvantSuppression[$entity] = $this->identifier($entity);
    }

    /**
     * @param AfterEntityDeletedEvent<object> $event
     */
    public function onDeleted(AfterEntityDeletedEvent $event): void
    {
        $entity = $event->getEntityInstance();

        // Suppression refusée par une garde du CRUD (l'événement est émis quand même) : rien n'a été supprimé.
        if ($this->entityManager->contains($entity)) {
            return;
        }

        $this->log('delete', $entity, $this->idsAvantSuppression[$entity] ?? null);
    }

    private function identifier(object $entity): ?string
    {
        $id = method_exists($entity, 'getId') ? $entity->getId() : null;

        return $id instanceof \Stringable || \is_scalar($id) ? (string) $id : null;
    }

    private function log(string $action, object $entity, ?string $id = null): void
    {
        $this->auditLogger->info('Action d\'administration.', [
            'action' => $action,
            'entity' => (new \ReflectionClass($entity))->getShortName(),
            'id' => $id ?? $this->identifier($entity),
            'author' => $this->author->current(),
            'demo_account' => $this->author->isDemoAccount(),
            'ip' => $this->requestStack->getCurrentRequest()?->getClientIp(),
        ]);
    }
}
