<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Soumission de formulaires protégés par le CSRF *stateless* (cf. config/packages/csrf.yaml)
 * dans les tests fonctionnels.
 *
 * Fonctionnement (SameOriginCsrfTokenManager) : le champ `_csrf_token` rendu par Twig vaut littéralement
 * « csrf-token » (le nom du cookie), et la validité est établie par la vérification d'origine :
 *  - soit un en-tête `Origin` (ou `Referer`) identique à l'hôte de la requête (`http://localhost` en test) ;
 *  - soit le double envoi (cookie `csrf-token_<jeton>` + champ de 24 caractères minimum), fait en production
 *    par assets/controllers/csrf_protection_controller.js.
 * Sans aucun des deux (pas d'Origin/Referer, pas de cookie), ou avec un champ invalide, le jeton est refusé.
 *
 * Les tests utilisent donc l'en-tête Origin same-origin : `submitWithCsrf()` pour une soumission valide,
 * `submitWithoutCsrf()` pour prouver le rejet.
 */
trait CsrfAwareTrait
{
    /** Valeur du champ `_csrf_token` rendu par Twig pour un jeton stateless. */
    private const CSRF_FIELD_VALUE = 'csrf-token';

    /**
     * POST avec jeton valide : champ `_csrf_token` + en-tête Origin same-origin.
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $server
     */
    private function postWithCsrf(KernelBrowser $client, string $uri, array $parameters = [], array $server = []): Crawler
    {
        return $client->request('POST', $uri, $parameters + ['_csrf_token' => self::CSRF_FIELD_VALUE], [], $server + ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /**
     * POST sans jeton valide : ni en-tête Origin/Referer, ni double envoi, champ falsifié.
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $server
     */
    private function postWithoutValidCsrf(KernelBrowser $client, string $uri, array $parameters = [], array $server = []): Crawler
    {
        return $client->request('POST', $uri, $parameters + ['_csrf_token' => 'jeton-falsifie'], [], $server);
    }

    /**
     * POST avec champ valide mais origine étrangère (attaque inter-sites).
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $server
     */
    private function postFromForeignOrigin(KernelBrowser $client, string $uri, array $parameters = [], array $server = []): Crawler
    {
        return $client->request('POST', $uri, $parameters + ['_csrf_token' => self::CSRF_FIELD_VALUE], [], $server + ['HTTP_ORIGIN' => 'http://evil.example']);
    }
}
