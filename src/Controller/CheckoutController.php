<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutAddressData;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Form\CheckoutAddressType;
use App\Payment\PaymentGatewayInterface;
use App\Security\Attribute\RequireVerifiedEmail;
use App\Service\CheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[RequireVerifiedEmail]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly PaymentGatewayInterface $paymentGateway,
        #[Autowire(service: 'limiter.checkout')]
        private readonly RateLimiterFactoryInterface $checkoutLimiter,
    ) {
    }

    // Défense en profondeur : access_control (^/commande) et #[IsGranted] sur la classe.
    #[Route('/commande', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        // Paiement fermé (passerelle factice désactivée) : aucun panier lu, aucune commande créée.
        if (!$this->paymentGateway->isAvailable()) {
            return $this->render('checkout/closed.html.twig');
        }

        $cart = $this->checkout->currentCart();

        if ($cart->isEmpty()) {
            if ($request->isMethod('POST') && null !== ($order = $this->checkout->findJustPlacedOrder($user))) {
                $this->addFlash('success', \sprintf('Votre commande %s est déjà enregistrée.', $order->getReference()));

                // Double soumission : même destination que la première (la commande, encore en attente, est à payer).
                return $this->redirect($this->paymentGateway->startPayment($order), Response::HTTP_SEE_OTHER);
            }

            $this->addFlash('error', 'Votre panier est vide : ajoutez des articles avant de commander.');

            return $this->redirectToRoute('app_cart', status: Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(CheckoutAddressType::class, CheckoutAddressData::forCustomer($user, $cart->fingerprint()));
        $form->handleRequest($request);

        // Un jeton par soumission valide et par client ; refus : la commande n'est pas créée.
        if ($form->isSubmitted() && $form->isValid() && !$this->checkoutLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            return $this->render('checkout/index.html.twig', [
                'cart' => $cart,
                'form' => $form,
                'rate_limit_message' => 'Trop de validations de commande, réessayez dans quelques minutes.',
            ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var CheckoutAddressData $data */
            $data = $form->getData();

            try {
                $order = $this->checkout->placeOrder($user, $data->toShippingAddress(), (string) $data->cartFingerprint);
            } catch (CheckoutException $exception) {
                $this->addFlash('error', $exception->getMessage());

                // Récapitulatif réaffiché avec le panier à jour (ou panier vide : redirection au prochain appel).
                return $this->redirectToRoute('app_checkout', status: Response::HTTP_SEE_OTHER);
            }

            $this->addFlash('success', \sprintf('Commande %s enregistrée, en attente de paiement.', $order->getReference()));

            return $this->redirect($this->paymentGateway->startPayment($order), Response::HTTP_SEE_OTHER);
        }

        return $this->render('checkout/index.html.twig', [
            'cart' => $cart,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
