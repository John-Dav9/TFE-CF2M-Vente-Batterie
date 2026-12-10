<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Zenstruck\Foundry\Story;

/**
 * Commandes de démonstration (à charger après CatalogStory et UserStory), créées par OrderFactory,
 * donc par les transitions du workflow « order_process » : stock décrémenté par « pay », dates
 * posées par les subscribers, emails envoyés (environ 6 dans Mailpit : 4 paiements, 1 expédition,
 * 1 remboursement — comportement attendu au chargement).
 *
 * Jeu déterministe : 2 en attente de paiement, 2 payées, 1 expédiée, 1 annulée, 1 remboursée.
 * Les produits ont un stock largement supérieur aux quantités commandées. Toutes les dates valent
 * l'heure du chargement (pas d'antidatage).
 */
final class OrderStory extends Story
{
    /**
     * @var list<array{client: string, status: OrderStatus, country: string, postalCode: string, city: string, lines: list<array{string, int}>}>
     */
    private const ORDERS = [
        ['client' => 'claire@demo.test', 'status' => OrderStatus::PendingPayment, 'country' => 'BE', 'postalCode' => '1000', 'city' => 'Bruxelles', 'lines' => [['Baguettes Vic Firth 5A en hickory (paire)', 2]]],
        ['client' => 'thomas@demo.test', 'status' => OrderStatus::PendingPayment, 'country' => 'FR', 'postalCode' => '75011', 'city' => 'Paris', 'lines' => [['Peau Remo Ambassador Coated 14"', 1], ['Baguettes Vic Firth 7A à embout nylon (paire)', 2]]],
        ['client' => 'amina@demo.test', 'status' => OrderStatus::Paid, 'country' => 'NL', 'postalCode' => '1012 AB', 'city' => 'Amsterdam', 'lines' => [['Bongos Meinl Headliner 6,75" et 8"', 1], ['Œufs shakers Meinl, lot de 3', 2], ['Triangle Schlagwerk Studio 49 6"', 1]]],
        ['client' => 'claire@demo.test', 'status' => OrderStatus::Paid, 'country' => 'ES', 'postalCode' => '28013', 'city' => 'Madrid', 'lines' => [['Kit électronique Alesis Nitro Max', 1]]],
        ['client' => 'thomas@demo.test', 'status' => OrderStatus::Shipped, 'country' => 'BE', 'postalCode' => '4000', 'city' => 'Liège', 'lines' => [['Crash Sabian AAX Thin 16"', 1], ['Baguettes Vic Firth 2B en hickory (paire)', 2]]],
        ['client' => 'amina@demo.test', 'status' => OrderStatus::Cancelled, 'country' => 'FR', 'postalCode' => '69002', 'city' => 'Lyon', 'lines' => [['Tambourin Meinl 10"', 1]]],
        ['client' => 'claire@demo.test', 'status' => OrderStatus::Refunded, 'country' => 'NL', 'postalCode' => '3511 LX', 'city' => 'Utrecht', 'lines' => [['Cajón Meinl Headliner Série', 1]]],
    ];

    public function build(): void
    {
        foreach (self::ORDERS as $definition) {
            $customer = UserFactory::repository()->findOneBy(['email' => $definition['client']]);
            \assert($customer instanceof User);

            OrderFactory::createOne([
                'customer' => $customer,
                'status' => $definition['status'],
                'country' => $definition['country'],
                'postalCode' => $definition['postalCode'],
                'city' => $definition['city'],
                'lines' => array_map(
                    static fn (array $line): array => [ProductFactory::find(['name' => $line[0]]), $line[1]],
                    $definition['lines'],
                ),
            ]);
        }
    }
}
