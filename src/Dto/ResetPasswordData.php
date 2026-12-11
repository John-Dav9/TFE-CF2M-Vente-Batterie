<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nouveau mot de passe : mêmes contraintes que l'inscription (modifiable : le formulaire l'hydrate).
 */
final class ResetPasswordData
{
    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(
        min: 12,
        max: 4096,
        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le mot de passe est trop long.',
    )]
    #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop faible : mélangez majuscules, minuscules, chiffres et symboles.')]
    public ?string $plainPassword = null;
}
