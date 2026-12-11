<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CheckoutAddressData;
use App\Enum\ShippingCountry;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CheckoutAddressData>
 */
final class CheckoutAddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('recipient', TextType::class, [
                'label' => 'Destinataire',
                'attr' => ['autocomplete' => 'name', 'maxlength' => 150],
            ])
            ->add('line1', TextType::class, [
                'label' => 'Adresse',
                'attr' => ['autocomplete' => 'address-line1', 'maxlength' => 255],
            ])
            ->add('line2', TextType::class, [
                'label' => 'Complément d\'adresse',
                'required' => false,
                'attr' => ['autocomplete' => 'address-line2', 'maxlength' => 255],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'attr' => ['autocomplete' => 'postal-code', 'maxlength' => 20],
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'attr' => ['autocomplete' => 'address-level2', 'maxlength' => 100],
            ])
            ->add('country', EnumType::class, [
                'class' => ShippingCountry::class,
                'label' => 'Pays',
                'placeholder' => 'Choisir un pays',
                'choice_label' => static fn (ShippingCountry $country): string => $country->label(),
                'attr' => ['autocomplete' => 'country'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'help' => 'Facultatif, pour le transporteur.',
                'attr' => ['autocomplete' => 'tel', 'maxlength' => 30],
            ])
            ->add('cartFingerprint', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CheckoutAddressData::class,
            // Jeton stateless (identifiant « submit », cf. config/packages/csrf.yaml)
            'csrf_token_id' => 'submit',
        ]);
    }
}
