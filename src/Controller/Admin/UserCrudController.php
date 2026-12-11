<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Utilisateurs (ADR 0004, décision 4) : édition limitée, ni création ni suppression.
 *
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/utilisateurs', name: 'user')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        // L'email est l'identifiant de connexion ; le mot de passe n'est jamais affiché.
        yield EmailField::new('email', 'Email')->setFormTypeOption('disabled', true);
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield BooleanField::new('admin', 'Administrateur')
            ->renderAsSwitch(false)
            // Un administrateur ne peut pas se retirer ROLE_ADMIN (au moins un administrateur subsiste).
            ->setFormTypeOption('disabled', $this->isEditingSelf());
        yield DateTimeField::new('createdAt', 'Inscription')->hideOnForm();
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof User && !$entityInstance->isAdmin() && $this->isSelf($entityInstance)) {
            $entityInstance->setAdmin(true);
            $this->addFlash('danger', 'Vous ne pouvez pas vous retirer le rôle d\'administrateur.');
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    private function isEditingSelf(): bool
    {
        $edited = $this->getContext()?->getEntity()->getInstance();

        return $edited instanceof User && $this->isSelf($edited);
    }

    private function isSelf(User $user): bool
    {
        $current = $this->security->getUser();

        return $current instanceof User && $current->getId()->equals($user->getId());
    }
}
