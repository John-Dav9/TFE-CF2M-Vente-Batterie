<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page de présentation de la démonstration publique, active seulement si APP_DEMO_MODE=1.
 */
final class DemoController extends AbstractController
{
    public function __construct(
        #[Autowire('%env(bool:APP_DEMO_MODE)%')]
        private readonly bool $demoMode,
        #[Autowire('%env(DEMO_MAILBOX_URL)%')]
        private readonly string $mailboxUrl,
        #[Autowire('%app.demo_password%')]
        private readonly string $demoPassword,
    ) {
    }

    #[Route('/demo', name: 'app_demo', methods: ['GET'])]
    public function index(): Response
    {
        if (!$this->demoMode) {
            throw new NotFoundHttpException();
        }

        return $this->render('demo/index.html.twig', [
            'password' => $this->demoPassword,
            'mailboxUrl' => $this->mailboxUrl,
            'resetTime' => '04:00',
            'accounts' => [
                ['email' => 'admin@demo.test', 'role' => 'Administrateur (accès complet au back-office)'],
                ['email' => 'claire@demo.test', 'role' => 'Cliente'],
                ['email' => 'thomas@demo.test', 'role' => 'Client'],
                ['email' => 'amina@demo.test', 'role' => 'Cliente'],
            ],
        ]);
    }
}
