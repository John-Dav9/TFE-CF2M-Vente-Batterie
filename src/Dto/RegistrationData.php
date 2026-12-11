<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données saisies dans le formulaire d'inscription (modifiables : le formulaire les hydrate).
 */
#[UniqueEntity(fields: ['email'], message: 'Un compte existe déjà avec cette adresse email.', entityClass: User::class)]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse email.')]
    #[Assert\Email(message: 'Cette adresse email n\'est pas valide.')]
    #[Assert\Regex(pattern: '/@demo\.test$/i', match: false, message: 'Les adresses en @demo.test sont réservées aux comptes de démonstration.')]
    #[Assert\Length(max: 180, maxMessage: 'L\'adresse email ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: '/^[\p{L}\p{M}\' .-]+$/u', message: 'Le prénom ne peut contenir que des lettres, espaces, apostrophes, points et tirets.')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: '/^[\p{L}\p{M}\' .-]+$/u', message: 'Le nom ne peut contenir que des lettres, espaces, apostrophes, points et tirets.')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(
        min: 12,
        max: 4096,
        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le mot de passe est trop long.',
    )]
    #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop faible : mélangez majuscules, minuscules, chiffres et symboles.')]
    public ?string $plainPassword = null;

    #[Assert\IsTrue(message: 'Vous devez accepter les conditions générales.')]
    public bool $agreeTerms = false;
}
