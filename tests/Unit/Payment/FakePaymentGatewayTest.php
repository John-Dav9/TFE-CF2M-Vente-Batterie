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
        $passerelle = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class));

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

        $url = (new FakePaymentGateway($generateur))->startPayment($commande);

        self::assertSame('/paiement/simulation/'.$commande->getId(), $url);
    }
}
