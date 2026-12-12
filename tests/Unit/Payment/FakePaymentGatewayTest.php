<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FakePaymentGatewayTest extends TestCase
{
    public function testLaPasserelleFactriceImplementeLInterface(): void
    {
        $passerelle = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), true);

        self::assertInstanceOf(PaymentGatewayInterface::class, $passerelle);
    }

    public function testStartPaymentGenereLUrlDeLaPageDeSimulation(): void
    {
        $commande = new Order(new User('a@test.local', 'A', 'A'));
        $generateur = $this->createMock(UrlGeneratorInterface::class);
        $generateur->expects(self::once())
            ->method('generate')
            ->with('app_fake_payment', ['id' => $commande->getId()])
            ->willReturn('/paiement/simulation/'.$commande->getId());

        $url = (new FakePaymentGateway($generateur, true))->startPayment($commande);

        self::assertSame('/paiement/simulation/'.$commande->getId(), $url);
    }

    public function testIsAvailableReflèteLIndicateur(): void
    {
        self::assertTrue((new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), true))->isAvailable());
        self::assertFalse((new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), false))->isAvailable());
    }
}
