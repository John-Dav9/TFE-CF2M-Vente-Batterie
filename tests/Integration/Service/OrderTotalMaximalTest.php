<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderTotalMaximalTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeTotalMaximalPossibleEstEnregistreEtRelsansPerte(): void
    {
        // 30 lignes x 10 unités x 1 000 000 centimes = 300 000 000 centimes (3 millions d'euros).
        $lignes = [];
        for ($i = 0; $i < 30; ++$i) {
            $lignes[] = [ProductFactory::createOne(['priceInCents' => 1_000_000, 'stock' => 10]), 10];
        }
        $commande = OrderFactory::createOne(['lines' => $lignes]);
        $id = $commande->getId();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $relue = $em->find(Order::class, $id);

        self::assertNotNull($relue);
        self::assertSame(300_000_000, $relue->getTotalInCents(), 'Le total maximal doit tenir dans la colonne et rester exact.');
        self::assertCount(30, $relue->getItems());
    }
}
