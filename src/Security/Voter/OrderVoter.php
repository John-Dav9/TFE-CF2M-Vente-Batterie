<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Accès aux commandes : seul le client de la commande la consulte, l'annule ou la paie.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const CANCEL = 'ORDER_CANCEL';
    public const PAY = 'ORDER_PAY';

    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::CANCEL, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject instanceof Order) {
            return false;
        }

        $isOwner = $subject->getCustomer()->getId()->equals($user->getId());

        return match ($attribute) {
            self::VIEW => $isOwner,
            self::CANCEL => $isOwner && $this->orderProcess->can($subject, 'cancel'),
            self::PAY => $isOwner && $this->orderProcess->can($subject, 'pay'),
            default => false,
        };
    }
}
