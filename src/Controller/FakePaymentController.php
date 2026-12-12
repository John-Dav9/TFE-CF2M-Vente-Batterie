<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Security\Attribute\RequireVerifiedEmail;
use App\Security\Voter\OrderVoter;
use App\Service\PaymentService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passerelle bancaire simulée : trois boutons déclenchent l'issue du paiement (sandbox).
 */
#[IsGranted('ROLE_USER')]
#[RequireVerifiedEmail]
final class FakePaymentController extends AbstractController
{
    /** Segment d'URL -> issue du paiement. */
    private const OUTCOMES = [
        'succes' => PaymentOutcome::Succeeded,
        'echec' => PaymentOutcome::Failed,
        'abandon' => PaymentOutcome::Abandoned,
    ];

    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentGatewayInterface $paymentGateway,
        #[Autowire(service: 'limiter.payment')]
        private readonly RateLimiterFactoryInterface $paymentLimiter,
    ) {
    }

    // Commande d'autrui ou non payable (déjà payée, annulée) : 404, la page de paiement n'existe pas pour elle.
    #[Route('/paiement/simulation/{id}', name: 'app_fake_payment', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        $this->assertGatewayAvailable();

        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    // Seule la propriété est exigée ici : un double clic (commande déjà payée) reçoit un message
    // et revient au détail plutôt qu'une 404 ; PaymentService revérifie l'état sous verrou.
    #[Route('/paiement/simulation/{id}/{issue}', name: 'app_fake_payment_submit', requirements: ['id' => Requirement::UUID, 'issue' => 'succes|echec|abandon'], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]
    public function submit(Request $request, #[MapEntity(id: 'id')] Order $order, string $issue, #[CurrentUser] User $user): Response
    {
        $this->assertGatewayAvailable();

        // Contrôle manuel : #[IsCsrfTokenValid] redirigerait vers la connexion au lieu de répondre 403.
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        // Un jeton par simulation et par client ; refus : l'issue n'est pas traitée.
        if (!$this->paymentLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            return $this->render('payment/fake.html.twig', [
                'order' => $order,
                'rate_limit_message' => 'Trop de simulations de paiement, réessayez dans quelques minutes.',
            ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $result = $this->payments->handleOutcome($order, self::OUTCOMES[$issue]);
        $this->addFlash($result->flashType, $result->message);

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }

    // Passerelle factice désactivée (hors démonstration) : la page de simulation n'existe pas.
    private function assertGatewayAvailable(): void
    {
        if (!$this->paymentGateway->isAvailable()) {
            throw new NotFoundHttpException();
        }
    }
}
