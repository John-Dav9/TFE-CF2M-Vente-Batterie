<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Yaml\Yaml;

/**
 * Proxys de confiance en production (ADR 0005, décision 2) : la configuration `when@prod` de framework.yaml est lue
 * et ses en-têtes de confiance sont appliqués à `Request::setTrustedProxies()` avec un sous-réseau d'exemple,
 * pour montrer l'effet réel sur `getClientIp()`, `isSecure()` et `getHost()`.
 */
final class ProxysDeConfianceTest extends TestCase
{
    private const SOUS_RESEAU = '172.30.0.0/24';

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);
        Request::setTrustedHosts([]);
    }

    /**
     * @return array<string, mixed>
     */
    private function configurationProd(): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/config/packages/framework.yaml');
        self::assertIsArray($config);
        self::assertArrayHasKey('when@prod', $config);

        return $config['when@prod']['framework'];
    }

    private function masqueDesEnTetes(): int
    {
        $correspondance = [
            'x-forwarded-for' => Request::HEADER_X_FORWARDED_FOR,
            'x-forwarded-host' => Request::HEADER_X_FORWARDED_HOST,
            'x-forwarded-proto' => Request::HEADER_X_FORWARDED_PROTO,
            'x-forwarded-port' => Request::HEADER_X_FORWARDED_PORT,
            'x-forwarded-prefix' => Request::HEADER_X_FORWARDED_PREFIX,
        ];
        $masque = 0;
        foreach ($this->configurationProd()['trusted_headers'] as $nom) {
            self::assertArrayHasKey($nom, $correspondance, 'En-tête de confiance inconnu : '.$nom);
            $masque |= $correspondance[$nom];
        }

        return $masque;
    }

    /**
     * @param array<string, string> $serveur
     */
    private function requete(string $remoteAddr, array $serveur = []): Request
    {
        return Request::create('http://demo.exemple.be/', 'GET', [], [], [], [
            'REMOTE_ADDR' => $remoteAddr,
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_PORT' => '443',
        ] + $serveur);
    }

    public function testLaConfigurationDeProdLitLesVariablesEtExclutXForwardedHost(): void
    {
        $config = $this->configurationProd();

        self::assertSame('%env(TRUSTED_PROXIES)%', $config['trusted_proxies']);
        self::assertSame('%env(TRUSTED_HOSTS)%', $config['trusted_hosts']);
        self::assertNotContains('x-forwarded-host', $config['trusted_headers'], 'x-forwarded-host ouvrirait l\'usurpation d\'hôte.');
        self::assertEqualsCanonicalizing(['x-forwarded-for', 'x-forwarded-proto', 'x-forwarded-port'], $config['trusted_headers']);
    }

    public function testDepuisUnProxyDeConfianceLIpEtLeSchemaViennentDesEnTetes(): void
    {
        Request::setTrustedProxies([self::SOUS_RESEAU], $this->masqueDesEnTetes());

        $requete = $this->requete('172.30.0.5');

        self::assertSame('203.0.113.9', $requete->getClientIp(), 'L\'IP du visiteur est lue dans X-Forwarded-For.');
        self::assertTrue($requete->isSecure(), 'Le schéma https transmis par le proxy est cru.');
        self::assertSame(443, $requete->getPort());
    }

    public function testDepuisUneAdresseHorsDuSousReseauLesEnTetesSontIgnores(): void
    {
        Request::setTrustedProxies([self::SOUS_RESEAU], $this->masqueDesEnTetes());

        $requete = $this->requete('198.51.100.20');

        self::assertSame('198.51.100.20', $requete->getClientIp(), 'Un client direct ne peut pas usurper son IP.');
        self::assertFalse($requete->isSecure(), 'Un client direct ne peut pas déclarer https.');
    }

    public function testSansProxyDeConfianceLesEnTetesSontIgnoresMemeDepuisLeSousReseau(): void
    {
        Request::setTrustedProxies([], $this->masqueDesEnTetes());

        $requete = $this->requete('172.30.0.5');

        self::assertSame('172.30.0.5', $requete->getClientIp(), 'TRUSTED_PROXIES vide : aucun proxy de confiance.');
        self::assertFalse($requete->isSecure());
    }

    public function testXForwardedHostEstIgnoreMemeDepuisUnProxyDeConfiance(): void
    {
        Request::setTrustedProxies([self::SOUS_RESEAU], $this->masqueDesEnTetes());

        $requete = $this->requete('172.30.0.5', ['HTTP_X_FORWARDED_HOST' => 'evil.example']);

        self::assertSame('demo.exemple.be', $requete->getHost(), 'L\'hôte n\'est jamais repris de X-Forwarded-Host.');
    }

    public function testLesHotesNonListesSontRefuses(): void
    {
        Request::setTrustedHosts(['^demo\.exemple\.be$']);

        self::assertSame('demo.exemple.be', Request::create('http://demo.exemple.be/')->getHost());

        $this->expectException(SuspiciousOperationException::class);
        Request::create('http://evil.example/')->getHost();
    }
}
