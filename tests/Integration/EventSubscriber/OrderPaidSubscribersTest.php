<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\EventSubscriber\OrderPaidEmailSubscriber;
use App\EventSubscriber\OrderPaidStockSubscriber;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentOutcome;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPaidSubscribersTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeStockEstTraiteAvantLEmail(): void
    {
        self::bootKernel();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $classes = array_map(
            static fn (mixed $listener): string => \is_array($listener) ? (\is_object($listener[0]) ? $listener[0]::class : (\is_string($listener[0]) ? $listener[0] : '')) : '',
            $dispatcher->getListeners('workflow.order_process.completed.pay'),
        );

        $positionStock = array_search(OrderPaidStockSubscriber::class, $classes, true);
        $positionEmail = array_search(OrderPaidEmailSubscriber::class, $classes, true);
        self::assertNotFalse($positionStock, 'Le subscriber de stock écoute completed.pay.');
        self::assertNotFalse($positionEmail, 'Le subscriber d\'email écoute completed.pay.');
        self::assertLessThan($positionEmail, $positionStock, 'Le stock est décrémenté avant l\'envoi de l\'email.');
    }

    public function testPrioritesDeclarees(): void
    {
        self::assertSame(['workflow.order_process.completed.pay' => ['onPaid', 100]], OrderPaidStockSubscriber::getSubscribedEvents());
        self::assertSame(['workflow.order_process.completed.pay' => ['onPaid', -100]], OrderPaidEmailSubscriber::getSubscribedEvents());
    }

    public function testContenuDeLEmailDeConfirmation(): void
    {
        $client = UserFactory::createOne(['email' => 'claire@test.local', 'firstName' => 'Claire', 'lastName' => 'Martin']);
        $ride = ProductFactory::createOne(['name' => 'Ride Zildjian K', 'priceInCents' => 1999, 'stock' => 10]);
        $peau = ProductFactory::createOne(['name' => 'Peau Remo Ambassador', 'priceInCents' => 1050, 'stock' => 10]);
        $commande = OrderFactory::createOne(['customer' => $client, 'lines' => [[$ride, 3], [$peau, 1]]]);
        self::assertSame(7047, $commande->getTotalInCents());

        self::getContainer()->get(PaymentService::class)->handleOutcome($commande, PaymentOutcome::Succeeded);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'claire@test.local');
        self::assertEmailAddressContains($email, 'from', 'boutique@rythme-et-frappe.test');
        self::assertEmailSubjectContains($email, 'Confirmation de votre commande '.$commande->getReference());

        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString($commande->getReference(), $corps);
            self::assertStringContainsString('Ride Zildjian K', $corps);
            self::assertStringContainsString('Peau Remo Ambassador', $corps);
            self::assertStringContainsString('19,99', $corps, 'Prix unitaire formaté.');
            self::assertStringContainsString('59,97', $corps, 'Total de la ligne (3 x 19,99).');
            self::assertStringContainsString('70,47', $corps, 'Total de la commande.');
            self::assertStringContainsString('Claire', $corps);
            self::assertStringContainsString('12 rue de la Paix', $corps, 'Adresse de livraison.');
            self::assertStringContainsString('Belgique', $corps);
            self::assertSame(0, preg_match('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}]/u', $corps), 'Aucun emoji dans l\'email.');
        }
    }

    public function testLEmailReprendLeSnapshotMemeSiLeProduitChangeEnsuite(): void
    {
        $ride = ProductFactory::createOne(['name' => 'Ride Zildjian K', 'priceInCents' => 1999, 'stock' => 10]);
        $commande = OrderFactory::createOne(['lines' => [[$ride, 1]]]);
        $ride->setName('Nom modifié')->setPriceInCents(5000);

        self::getContainer()->get(PaymentService::class)->handleOutcome($commande, PaymentOutcome::Succeeded);

        $message = self::getMailerMessage();
        \assert($message instanceof Email);
        $corps = (string) $message->getHtmlBody();
        self::assertStringContainsString('Ride Zildjian K', $corps);
        self::assertStringNotContainsString('Nom modifié', $corps);
        self::assertStringContainsString('19,99', $corps);
        self::assertStringNotContainsString('50,00', $corps);
    }
}
