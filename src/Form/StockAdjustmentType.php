<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\StockAdjustmentData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<StockAdjustmentData>
 */
final class StockAdjustmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('delta', IntegerType::class, [
                'label' => 'Variation de stock',
                'help' => 'Positive pour une réception (ex. 5), négative pour une casse ou une perte (ex. -2).',
                'attr' => ['autofocus' => true],
            ])
            ->add('submit', SubmitType::class, ['label' => 'Appliquer']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => StockAdjustmentData::class]);
    }
}
