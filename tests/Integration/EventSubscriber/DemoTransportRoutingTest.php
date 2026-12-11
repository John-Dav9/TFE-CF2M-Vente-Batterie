<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Le routage vers le transport « demo » est effectivement branché sur le vrai mailer (ADR 0005, lot L6).
 */
final class DemoTransportRoutingTest extends KernelTestCase
{
    private function envoyer(string ...$destinataires): void
    {
        self::bootKernel();
        $email = (new Email())->from('boutique@exemple.test')->to(...$destinataires)->subject('Test')->text('Corps');
        self::getContainer()->get(MailerInterface::class)->send($email);
    }

    public function testUnEmailAdresseAUneAdresseDeDemoPorteLEnteteDemo(): void
    {
        $this->envoyer('claire@demo.test');

        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::getMailerMessage(), 'X-Transport', 'demo');
    }

    public function testUnEmailMixteOuReelNePorteAucunEnteteDeTransport(): void
    {
        $this->envoyer('claire@demo.test', 'client@exemple.test');
        self::assertEmailHeaderNotSame(self::getMailerMessage(), 'X-Transport', 'demo');

        $this->envoyer('client@exemple.test');
        self::assertEmailNotHasHeader(self::getMailerMessage(), 'X-Transport');
    }
}
