<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catégories et sous-catégories (ADR 0004, décision 2).
 *
 * @extends AbstractCrudController<Category>
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/categories', name: 'category')]
final class CategoryCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    /**
     * Constructeur à arguments : l'entité est construite par l'option de formulaire empty_data.
     */
    public function createEntity(string $entityFqcn): ?object
    {
        return null;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug'])
            // Le constructeur exige le nom : le formulaire de création construit l'entité par empty_data.
            ->setFormOptions([
                'empty_data' => static fn (FormInterface $form): Category => new Category((string) $form->get('name')->getData()),
            ], []);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::BATCH_DELETE)
            // Suppression seulement si aucune sous-catégorie ni aucun produit (sinon contrainte RESTRICT).
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf(static fn (Category $category): bool => self::isDeletable($category)))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf(static fn (Category $category): bool => self::isDeletable($category)));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('parent', 'Catégorie parente')
            ->setRequired(false)
            ->setHelp('Laisser vide pour une catégorie racine ; seules les catégories racines sont proposées.')
            ->setQueryBuilder(function (QueryBuilder $queryBuilder): QueryBuilder {
                $queryBuilder->andWhere('entity.parent IS NULL')->orderBy('entity.position', 'ASC')->addOrderBy('entity.name', 'ASC');

                $current = $this->getContext()?->getEntity()->getInstance();
                if ($current instanceof Category && null !== $current->getId()) {
                    $queryBuilder->andWhere('entity.id != :current')->setParameter('current', $current->getId());
                }

                return $queryBuilder;
            });
        yield SlugField::new('slug', 'Slug')
            ->setTargetFieldName('name')
            ->setRequired(true);
        yield TextField::new('description', 'Description')->setRequired(false)->hideOnIndex();
        yield IntegerField::new('position', 'Position')
            ->setFormTypeOption('empty_data', '0')
            ->setHelp('Ordre d\'affichage ; 0 par défaut.');
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof Category || !self::isDeletable($entityInstance)) {
            $this->addFlash('danger', 'Cette catégorie contient des sous-catégories ou des produits : elle ne peut pas être supprimée.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    private static function isDeletable(Category $category): bool
    {
        return $category->getChildren()->isEmpty() && $category->getProducts()->isEmpty();
    }
}
