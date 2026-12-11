<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages légales (ADR 0005, lot L6) : accessibles sans connexion et liées dans le pied de page.
 */
final class LegalPagesTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'conditions générales' => ['/conditions-generales'];
        yield 'confidentialité' => ['/confidentialite'];
        yield 'mentions légales' => ['/mentions-legales'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function testLaPageRepond200SansConnexion(string $url): void
    {
        $client = static::createClient();

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('h1');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function testLaPageEstLieeDansLePiedDePage(string $url): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        self::assertSelectorExists('.site-footer a[href="'.$url.'"]', \sprintf('Le pied de page doit lier %s.', $url));
    }

    public function testLeLienDesConditionsFigureDansLInscription(): void
    {
        $client = static::createClient();

        $client->request('GET', '/inscription');

        self::assertSelectorExists('form a[href="/conditions-generales"]');
    }

    public function testLesPagesLegalesNeContiennentPasDEmoji(): void
    {
        $client = static::createClient();
        foreach (['/conditions-generales', '/confidentialite', '/mentions-legales'] as $url) {
            $client->request('GET', $url);
            self::assertSame(0, preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', (string) $client->getResponse()->getContent()), $url.' ne doit pas contenir d\'emoji.');
        }
    }
}
