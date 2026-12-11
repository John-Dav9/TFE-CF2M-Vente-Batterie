<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\OrderTransitionException;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use App\Service\OrderService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderService $orderService,
    ) {
    }

    #[Route('/compte/commandes', name: 'app_account_orders', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('order/index.html.twig', [
            'orders' => $this->orders->findForCustomer($user),
        ]);
    }

    // La commande d'un autre client répond 404 : on ne révèle pas son existence.
    #[Route('/compte/commandes/{id}', name: 'app_account_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        return $this->render('order/show.html.twig', ['order' => $order]);
    }

    #[Route('/compte/commandes/{id}/annuler', name: 'app_account_order_cancel', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]
    public function cancel(Request $request, #[MapEntity(id: 'id')] Order $order): Response
    {
        // Contrôle manuel : #[IsCsrfTokenValid] redirigerait vers la connexion au lieu de répondre 403.
        if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        try {
            $this->orderService->cancel($order);
            $this->addFlash('success', \sprintf('La commande %s a été annulée.', $order->getReference()));
        } catch (OrderTransitionException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }
}
