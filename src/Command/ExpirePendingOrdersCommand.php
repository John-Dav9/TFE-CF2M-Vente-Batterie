<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\PendingOrderExpirer;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:orders:expire-pending', description: 'Annule les commandes en attente de paiement abandonnées (au-delà de la durée configurée).')]
final class ExpirePendingOrdersCommand
{
    public function __construct(
        private readonly PendingOrderExpirer $expirer,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->expirer->expire(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $io->success(\sprintf('%d commande(s) expirée(s) annulée(s).', $count));

        return Command::SUCCESS;
    }
}
