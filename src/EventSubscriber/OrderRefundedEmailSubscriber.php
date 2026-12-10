<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * À la fin de la transition « refund » : email de remboursement au client.
 * Priorité basse : après l'horodatage, que l'email affiche. Envoyé dans la transaction de la transition.
 */
final class OrderRefundedEmailSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire('%app.mailer_from%')]
        private readonly string $from,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.refund' => ['onRefunded', -100]];
    }

    public function onRefunded(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $customer = $order->getCustomer();

        $email = (new TemplatedEmail())
            ->from(new Address($this->from, 'Rythme & Frappe'))
            ->to(new Address($customer->getEmail(), \trim($customer->getFirstName().' '.$customer->getLastName())))
            ->subject(\sprintf('Remboursement de votre commande %s', $order->getReference()))
            ->htmlTemplate('emails/order_refunded.html.twig')
            ->textTemplate('emails/order_refunded.txt.twig')
            ->context(['order' => $order]);

        $this->mailer->send($email);
    }
}
