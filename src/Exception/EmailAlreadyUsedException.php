<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'un compte existe déjà avec l'adresse email demandée (course sur l'unicité).
 */
final class EmailAlreadyUsedException extends \DomainException
{
    public function __construct(string $email, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('Un compte existe déjà avec l\'adresse « %s ».', $email), 0, $previous);
    }
}
