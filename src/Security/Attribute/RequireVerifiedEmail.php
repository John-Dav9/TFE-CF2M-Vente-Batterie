<?php

declare(strict_types=1);

namespace App\Security\Attribute;

/**
 * Réserve un contrôleur (ou une action) aux comptes dont l'adresse email est vérifiée ;
 * appliqué par App\EventListener\RequireVerifiedEmailListener (redirection vers la page de vérification).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class RequireVerifiedEmail
{
}
