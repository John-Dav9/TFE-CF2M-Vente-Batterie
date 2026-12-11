<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\StockAdjustmentData;
use App\Entity\Category;
use App\Entity\Product;
use App\Exception\StockAdjustmentException;
use App\Form\StockAdjustmentType;
use App\Service\ProductStockService;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * Produits (ADR 0004, décision 3) : jamais supprimés (désactivation), stock ajusté par variation relative.
 *
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/produits', name: 'product')]
final class ProductCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ProductStockService $productStockService,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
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
            ->setEntityLabelInSingular('Produit')
            ->setEntityLabelInPlural('Produits')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'brand'])
            // Constructeur à arguments : le formulaire de création construit l'entité par empty_data (création seulement).
            ->setFormOptions([
                'empty_data' => static function (FormInterface $form): ?Product {
                    $category = $form->get('category')->getData();
                    if (!$category instanceof Category) {
                        // Le champ porte NotNull : le formulaire est invalide, aucune entité n'est exigée.
                        return null;
                    }

                    $price = $form->get('priceInCents')->getData();
                    $product = new Product((string) $form->get('name')->getData(), $category, \is_int($price) ? $price : 0);

                    $stock = $form->has('stock') ? $form->get('stock')->getData() : null;
                    if (\is_int($stock) && $stock >= 0) {
                        $product->initializeStock($stock);
                    }

                    return $product;
                },
            ], []);
    }

    public function configureActions(Actions $actions): Actions
    {
        $adjustStock = Action::new('adjustStock', 'Ajuster le stock')
            ->linkToCrudAction('adjustStock');

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $adjustStock)
            ->add(Crud::PAGE_DETAIL, $adjustStock)
            // Désactivation (isActive) plutôt que suppression : historique et snapshots (ADR 0001).
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(BooleanFilter::new('isActive', 'Actif'))
            ->add(TextFilter::new('brand', 'Marque'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield Field::new('imageFilename', 'Image')
            ->setTemplatePath('admin/field/product_thumb.html.twig')
            ->onlyOnIndex();
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('category', 'Catégorie')
            ->setQueryBuilder(static fn (QueryBuilder $queryBuilder): QueryBuilder => $queryBuilder
                ->andWhere('entity.parent IS NOT NULL')
                ->orderBy('entity.position', 'ASC')
                ->addOrderBy('entity.name', 'ASC'))
            ->setFormTypeOptions(['group_by' => 'parent.name', 'constraints' => [new NotNull(message: 'Choisissez une sous-catégorie.')]]);
        yield TextField::new('brand', 'Marque')->setRequired(false);
        yield TextareaField::new('description', 'Description')->setRequired(false)->hideOnIndex();
        // Saisie « 19,99 », valeur du modèle en centimes (int) : aucun float n'atteint l'entité.
        yield MoneyField::new('priceInCents', 'Prix')
            ->setCurrency('EUR')
            ->setStoredAsCents()
            ->setFormTypeOption('input', 'integer');

        if (Crud::PAGE_NEW === $pageName) {
            // Stock initial lu par empty_data (pas de setter sur l'entité).
            yield IntegerField::new('stock', 'Stock initial')
                ->setFormTypeOptions(['mapped' => false, 'required' => true, 'data' => 0, 'constraints' => [new NotNull(), new PositiveOrZero(), new LessThanOrEqual(100_000)]]);
        } elseif (Crud::PAGE_EDIT !== $pageName) {
            // Sur un produit existant : affiché seulement, modifié par « Ajuster le stock ».
            yield IntegerField::new('stock', 'Stock');
        }

        if (Crud::PAGE_NEW === $pageName || Crud::PAGE_EDIT === $pageName) {
            yield Field::new('imageFile', 'Image')
                ->setFormType(VichImageType::class)
                ->setFormTypeOptions(['allow_delete' => false, 'download_uri' => false])
                ->setRequired(false);
        }

        yield BooleanField::new('isActive', 'Actif');
    }

    /**
     * Variation relative du stock (ADR 0004) : sous le verrou du paiement, jamais d'écrasement.
     */
    /**
     * @param AdminContext<Product> $context
     */
    #[AdminRoute('/{entityId}/stock', name: 'stock', options: ['methods' => ['GET', 'POST']])]
    public function adjustStock(AdminContext $context, Request $request): Response
    {
        $product = $context->getEntity()->getInstance();
        if (!$product instanceof Product) {
            throw $this->createNotFoundException();
        }

        $data = new StockAdjustmentData();
        $form = $this->createForm(StockAdjustmentType::class, $data);
        $form->handleRequest($request);

        $detailUrl = $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($product->getId())
            ->generateUrl();

        if ($form->isSubmitted() && $form->isValid() && null !== $data->delta) {
            try {
                $this->productStockService->adjust($product, $data->delta);
                $this->addFlash('success', \sprintf('Stock de « %s » ajusté de %+d (nouveau stock : %d).', self::escape($product->getName()), $data->delta, $product->getStock()));

                return new RedirectResponse($detailUrl, Response::HTTP_SEE_OTHER);
            } catch (StockAdjustmentException $exception) {
                $this->addFlash('danger', self::escape($exception->getMessage()));
            }
        }

        return $this->render('admin/product/stock.html.twig', [
            'product' => $product,
            'form' => $form,
            'backUrl' => $detailUrl,
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * EasyAdmin affiche les messages flash avec |raw : toute donnée insérée est échappée.
     */
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
