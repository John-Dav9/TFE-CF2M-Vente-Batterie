<?php

declare(strict_types=1);

namespace App\Tests\Functional\Durcissement;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * CSP en Report-Only avec nonce (ADR 0005, décision 4) : l'en-tête est présent, ne bloque rien (pas d'en-tête
 * « enforce »), et le nonce annoncé figure sur la balise de l'importmap et sur la balise du module d'entrée.
 */
final class PolitiqueCspTest extends WebTestCase
{
    public function testEnTeteReportOnlyAvecNonceEtSansPolitiqueAppliquee(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $reponse = $client->getResponse();
        self::assertFalse($reponse->headers->has('Content-Security-Policy'), 'La politique n\'est pas encore appliquée (Report-Only).');
        $csp = (string) $reponse->headers->get('Content-Security-Policy-Report-Only');
        self::assertNotSame('', $csp, 'L\'en-tête Report-Only est attendu.');
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/", $csp);
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("base-uri 'self'", $csp);
        self::assertStringContainsString('report-uri /csp-report', $csp);
        self::assertStringNotContainsString("'unsafe-inline'", $this->directive($csp, 'script-src'), 'Aucun unsafe-inline pour les scripts.');
    }

    public function testLeNonceEstSurLImportmapEtSurLeModuleDEntree(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        $csp = (string) $client->getResponse()->headers->get('Content-Security-Policy-Report-Only');
        self::assertSame(1, preg_match("/'nonce-([^']+)'/", $csp, $m), 'Un nonce est annoncé dans la politique.');
        $nonce = $m[1];
        $importmap = $crawler->filter('script[type="importmap"]');
        self::assertCount(1, $importmap, 'Une balise importmap est rendue.');
        self::assertSame($nonce, $importmap->attr('nonce'), 'La balise de l\'importmap porte le nonce de l\'en-tête.');
        $module = $crawler->filter('script[type="module"]');
        self::assertGreaterThan(0, $module->count());
        self::assertSame($nonce, $module->first()->attr('nonce'), 'Le module d\'entrée porte le nonce.');
        self::assertSame($nonce, $crawler->filter('meta[name="csp-nonce"]')->attr('content'), 'Turbo lit le même nonce.');
    }

    public function testLeNonceChangeAChaqueRequete(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $nonces = [];
        for ($i = 0; $i < 2; ++$i) {
            $client->request('GET', '/');
            preg_match("/'nonce-([^']+)'/", (string) $client->getResponse()->headers->get('Content-Security-Policy-Report-Only'), $m);
            $nonces[] = $m[1] ?? '';
        }

        self::assertNotSame('', $nonces[0]);
        self::assertNotSame($nonces[0], $nonces[1], 'Un nonce par réponse.');
    }

    private function directive(string $csp, string $nom): string
    {
        foreach (explode(';', $csp) as $partie) {
            if (str_starts_with(trim($partie), $nom.' ')) {
                return trim($partie);
            }
        }

        return '';
    }
}
