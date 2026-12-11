<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord du back-office (ADR 0004) : compteurs reliés aux listes filtrées.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public function index(): Response
    {
        $orderIndex = $this->adminUrlGenerator->unsetAll()->setController(OrderCrudController::class);

        return $this->render('admin/dashboard.html.twig', [
            'toShip' => $this->orders->countByStatus(OrderStatus::Paid),
            'toShipUrl' => (clone $orderIndex)->set('filters', ['status' => ['comparison' => '=', 'value' => OrderStatus::Paid->value]])->generateUrl(),
            'pending' => $this->orders->countByStatus(OrderStatus::PendingPayment),
            'pendingUrl' => (clone $orderIndex)->set('filters', ['status' => ['comparison' => '=', 'value' => OrderStatus::PendingPayment->value]])->generateUrl(),
            'outOfStock' => $this->products->countActiveOutOfStock(),
            'outOfStockUrl' => $this->adminUrlGenerator->unsetAll()->setController(ProductCrudController::class)->generateUrl(),
            'activeProducts' => $this->products->countActive(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Rythme & Frappe — Administration');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'internal:home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes');

        yield MenuItem::section('Clients');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour au site', null, 'app_home');
    }
}
