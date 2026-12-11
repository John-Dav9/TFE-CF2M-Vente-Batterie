<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Message;

/**
 * Aiguille les emails dont tous les destinataires sont en @demo.test vers le transport « demo »
 * (Mailpit), afin qu'aucun email de démonstration ne parte vers le relais réel (Resend).
 * Le reste utilise le transport principal.
 */
final class DemoRecipientTransportSubscriber
{
    public const HEADER = 'X-Transport';
    public const TRANSPORT = 'demo';
    public const DOMAIN = '@demo.test';

    #[AsEventListener(event: MessageEvent::class)]
    public function onMessage(MessageEvent $event): void
    {
        $message = $event->getMessage();
        if (!$message instanceof Message || $message->getHeaders()->has(self::HEADER)) {
            return;
        }

        $recipients = $event->getEnvelope()->getRecipients();
        if ([] === $recipients) {
            return;
        }

        foreach ($recipients as $recipient) {
            if (!self::isDemoAddress($recipient->getAddress())) {
                return;
            }
        }

        $message->getHeaders()->addTextHeader(self::HEADER, self::TRANSPORT);
    }

    public static function isDemoAddress(string $address): bool
    {
        return str_ends_with(mb_strtolower(trim($address)), self::DOMAIN);
    }
}
