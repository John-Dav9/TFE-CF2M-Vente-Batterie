<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\DemoRecipientTransportSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Routage des emails de démonstration (ADR 0005, lot L6) : en-tête X-Transport: demo
 * seulement si TOUS les destinataires sont en @demo.test.
 */
final class DemoRecipientTransportSubscriberTest extends TestCase
{
    /**
     * @param list<string> $destinataires
     */
    private function evenement(array $destinataires, ?Email $email = null): MessageEvent
    {
        $email ??= (new Email())->from('boutique@exemple.test')->to(...$destinataires)->subject('Test')->text('Corps');

        return new MessageEvent(
            $email,
            new Envelope(new Address('boutique@exemple.test'), array_map(static fn (string $a): Address => new Address($a), $destinataires)),
            'main',
        );
    }

    private function entete(MessageEvent $evenement): ?string
    {
        $message = $evenement->getMessage();
        \assert($message instanceof Email);
        $header = $message->getHeaders()->get(DemoRecipientTransportSubscriber::HEADER);

        return $header?->getBodyAsString();
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function destinatairesDeDemo(): iterable
    {
        yield 'un seul' => [['claire@demo.test']];
        yield 'plusieurs' => [['claire@demo.test', 'thomas@demo.test']];
        yield 'casse mixte' => [['Claire@DEMO.TEST']];
    }

    /**
     * @param list<string> $destinataires
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('destinatairesDeDemo')]
    public function testTousLesDestinatairesDeDemoPosentLEnteteDemo(array $destinataires): void
    {
        $evenement = $this->evenement($destinataires);

        (new DemoRecipientTransportSubscriber())->onMessage($evenement);

        self::assertSame('demo', $this->entete($evenement), 'Les emails de démo doivent être aiguillés vers le transport demo.');
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function destinatairesNonExclusivementDeDemo(): iterable
    {
        yield 'adresse réelle' => [['client@exemple.test']];
        yield 'mixte' => [['claire@demo.test', 'client@exemple.test']];
        yield 'domaine voisin' => [['x@notdemo.test']];
        yield 'sous-domaine' => [['x@sub.demo.test']];
        yield 'demo.test en préfixe' => [['x@demo.test.exemple.org']];
    }

    /**
     * @param list<string> $destinataires
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('destinatairesNonExclusivementDeDemo')]
    public function testUnDestinataireReelEmpecheLEnteteDemo(array $destinataires): void
    {
        $evenement = $this->evenement($destinataires);

        (new DemoRecipientTransportSubscriber())->onMessage($evenement);

        self::assertNull($this->entete($evenement), 'Un email avec un destinataire réel doit suivre le transport principal.');
    }

    public function testUnEnteteDejaPresentEstConserve(): void
    {
        $email = (new Email())->from('boutique@exemple.test')->to('claire@demo.test')->subject('Test')->text('Corps');
        $email->getHeaders()->addTextHeader('X-Transport', 'main');
        $evenement = $this->evenement(['claire@demo.test'], $email);

        (new DemoRecipientTransportSubscriber())->onMessage($evenement);

        self::assertSame('main', $this->entete($evenement), 'L\'en-tête explicite de l\'appelant ne doit pas être écrasé.');
    }

    public function testIsDemoAddressIgnoreCasseEtEspacesMaisPasLesDomainesVoisins(): void
    {
        self::assertTrue(DemoRecipientTransportSubscriber::isDemoAddress(' A@Demo.Test '));
        self::assertFalse(DemoRecipientTransportSubscriber::isDemoAddress('a@demo.tests'));
    }
}
