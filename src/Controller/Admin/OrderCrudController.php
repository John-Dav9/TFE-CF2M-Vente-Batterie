<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Service\OrderService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Commandes en lecture seule (ADR 0004, décision 5) ; seules ship, cancel et refund sont proposées,
 * par des POST protégés par un jeton CSRF. La transition pay reste réservée au paiement.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/commandes', name: 'order')]
final class OrderCrudController extends AbstractCrudController
{
    public const TRANSITION_CSRF_ID = 'admin_order_transition';

    public function __construct(
        private readonly OrderService $orderService,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['reference', 'customer.email', 'customer.firstName', 'customer.lastName', 'shippingRecipient']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $transition = static fn (string $name, string $label, string $message): Action => Action::new($name, $label)
            ->linkToCrudAction($name)
            ->setTemplatePath('admin/order/_transition_action.html.twig')
            ->askConfirmation($message);

        $ship = $transition('ship', 'Expédier', 'Marquer cette commande comme expédiée ? Le client sera prévenu par email.')
            ->asSuccessAction()
            ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, 'ship'));
        $cancel = $transition('cancel', 'Annuler', 'Annuler cette commande en attente de paiement ?')
            ->asWarningAction()
            ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, 'cancel'));
        $refund = $transition('refund', 'Rembourser', 'Rembourser cette commande ? Le stock n\'est pas remis automatiquement ; le client sera prévenu par email.')
            ->asDangerAction()
            ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, 'refund'));

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $ship)
            ->add(Crud::PAGE_DETAIL, $cancel)
            ->add(Crud::PAGE_DETAIL, $refund)
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(self::statusFilterChoices()))
            ->add(DateTimeFilter::new('createdAt', 'Date de commande'))
            ->add(DateTimeFilter::new('paidAt', 'Date de paiement'))
            ->add(DateTimeFilter::new('shippedAt', 'Date d\'expédition'))
            ->add(EntityFilter::new('customer', 'Client'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        yield AssociationField::new('customer', 'Client')->setCrudController(UserCrudController::class);
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(self::statusChoices())
            ->renderAsBadges([
                OrderStatus::PendingPayment->value => 'warning',
                OrderStatus::Paid->value => 'info',
                OrderStatus::Shipped->value => 'success',
                OrderStatus::Cancelled->value => 'secondary',
                OrderStatus::Refunded->value => 'danger',
            ]);
        yield MoneyField::new('totalInCents', 'Total')->setCurrency('EUR')->setStoredAsCents();
        yield DateTimeField::new('createdAt', 'Date de commande');
        yield DateTimeField::new('paidAt', 'Payée le');
        yield DateTimeField::new('shippedAt', 'Expédiée le')->onlyOnDetail();
        yield DateTimeField::new('refundedAt', 'Remboursée le')->onlyOnDetail();
        yield Field::new('shippingAddress', 'Adresse de livraison')
            ->setTemplatePath('admin/field/shipping_address.html.twig')
            ->onlyOnDetail();
        yield Field::new('items', 'Lignes de la commande')
            ->setTemplatePath('admin/field/order_items.html.twig')
            ->onlyOnDetail();
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/expedier', name: 'ship', options: ['methods' => ['POST']])]
    public function ship(AdminContext $context, Request $request): Response
    {
        return $this->transition($context, $request, fn (Order $order) => $this->orderService->ship($order), 'La commande %s a été marquée comme expédiée.');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/annuler', name: 'cancel', options: ['methods' => ['POST']])]
    public function cancel(AdminContext $context, Request $request): Response
    {
        return $this->transition($context, $request, fn (Order $order) => $this->orderService->cancel($order), 'La commande %s a été annulée.');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/rembourser', name: 'refund', options: ['methods' => ['POST']])]
    public function refund(AdminContext $context, Request $request): Response
    {
        return $this->transition($context, $request, fn (Order $order) => $this->orderService->refund($order), 'La commande %s a été remboursée.');
    }

    /**
     * @param AdminContext<Order>   $context
     * @param \Closure(Order): void $apply
     */
    private function transition(AdminContext $context, Request $request, \Closure $apply, string $successMessage): Response
    {
        // Contrôle manuel : l'action est un formulaire POST d'EasyAdmin sans jeton natif.
        if (!$this->isCsrfTokenValid(self::TRANSITION_CSRF_ID, $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        $order = $context->getEntity()->getInstance();
        if (!$order instanceof Order) {
            throw $this->createNotFoundException();
        }

        try {
            $apply($order);
            $this->addFlash('success', \sprintf($successMessage, htmlspecialchars($order->getReference(), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8')));
        } catch (OrderTransitionException $exception) {
            $this->addFlash('danger', htmlspecialchars($exception->getMessage(), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'));
        }

        return new RedirectResponse(
            $this->adminUrlGenerator->unsetAll()->setController(self::class)->setAction(Action::DETAIL)->setEntityId($order->getId())->generateUrl(),
            Response::HTTP_SEE_OTHER,
        );
    }

    /**
     * Le filtre n'applique pas son traitement enum aux listes « libellé => cas » : on lui passe
     * les valeurs scalaires de l'enum (celles des liens du tableau de bord).
     *
     * @return array<string, string>
     */
    private static function statusFilterChoices(): array
    {
        return array_map(static fn (OrderStatus $status): string => $status->value, self::statusChoices());
    }

    /**
     * @return array<string, OrderStatus>
     */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (OrderStatus::cases() as $status) {
            if (OrderStatus::Cart !== $status) {
                $choices[$status->label()] = $status;
            }
        }

        return $choices;
    }
}
