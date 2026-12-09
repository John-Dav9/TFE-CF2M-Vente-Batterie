<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Category;
use App\Entity\Product;
use App\Exception\CartException;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class CartServiceTest extends TestCase
{
    /** @var array<string, Product> */
    private array $catalogue = [];

    private Session $session;
    private Request $request;
    private RequestStack $stack;
    private CartService $service;
    private ProductRepository&Stub $repository;
    private int $appelsRepository = 0;

    protected function setUp(): void
    {
        $this->catalogue = [];
        $this->appelsRepository = 0;
        $this->session = new Session(new MockArraySessionStorage());
        $this->session->start();
        $this->request = new Request();
        $this->request->setSession($this->session);
        $this->stack = new RequestStack();
        $this->stack->push($this->request);

        $this->repository = $this->createStub(ProductRepository::class);
        $this->repository->method('find')->willReturnCallback(function (mixed $id): ?Product {
            ++$this->appelsRepository;

            return $this->catalogue[$id instanceof Uuid ? $id->toRfc4122() : (string) $id] ?? null;
        });
        $this->repository->method('findActiveByIds')->willReturnCallback(function (array $ids): array {
            ++$this->appelsRepository;
            $trouves = [];
            foreach ($ids as $id) {
                $produit = $this->catalogue[$id instanceof Uuid ? $id->toRfc4122() : (string) $id] ?? null;
                if ($produit instanceof Product && $produit->isActive()) {
                    $trouves[] = $produit;
                }
            }

            return $trouves;
        });

        $this->service = new CartService($this->stack, $this->repository);
    }

    private function produit(int $stock = 20, int $prix = 1999, bool $actif = true, string $nom = 'Ride Zildjian'): Product
    {
        $categorie = (new Category('Rides'))->setParent(new Category('Cymbales'));
        $produit = (new Product($nom, $categorie, $prix))->initializeStock($stock)->setIsActive($actif);
        $this->catalogue[$produit->getId()->toRfc4122()] = $produit;

        return $produit;
    }

    /** @return array<string, int> */
    private function contenuSession(): array
    {
        return $this->session->get(CartService::SESSION_KEY, []);
    }

    public function testAjoutSimple(): void
    {
        $produit = $this->produit();

        self::assertSame(1, $this->service->add($produit->getId()));
        self::assertSame([$produit->getId()->toRfc4122() => 1], $this->contenuSession());
    }

    public function testAjoutCumule(): void
    {
        $produit = $this->produit();

        $this->service->add($produit->getId(), 2);
        $effective = $this->service->add($produit->getId()->toRfc4122(), 3);

        self::assertSame(5, $effective, 'Les ajouts successifs doivent se cumuler.');
        self::assertSame(5, $this->service->countItems());
    }

    public function testPlafondParLigneDeDix(): void
    {
        $produit = $this->produit(50);

        $this->service->add($produit->getId(), 8);

        self::assertSame(10, $this->service->add($produit->getId(), 8), 'La ligne est plafonnée à 10.');
        self::assertSame(10, $this->service->add($produit->getId(), 100), 'Une grosse quantité demandée reste plafonnée à 10.');
        self::assertSame(10, $this->service->countItems());
    }

    public function testPlafondParLeStock(): void
    {
        $produit = $this->produit(3);

        self::assertSame(3, $this->service->add($produit->getId(), 5), 'Le plafond est le stock quand il est inférieur à 10.');
        self::assertSame(3, $this->service->add($produit->getId(), 1));
    }

    public function testUuidInvalideRefuse(): void
    {
        $this->expectException(CartException::class);

        $this->service->add('pas-un-uuid');
    }

    public function testProduitInconnuRefuse(): void
    {
        $this->expectException(CartException::class);

        $this->service->add(Uuid::v7());
    }

    public function testProduitInactifRefuse(): void
    {
        $produit = $this->produit(5, 1999, false);

        $this->expectException(CartException::class);

        $this->service->add($produit->getId());
    }

    public function testProduitEnRuptureRefuse(): void
    {
        $produit = $this->produit(0);

        try {
            $this->service->add($produit->getId());
            self::fail('Un produit en rupture doit être refusé.');
        } catch (CartException $e) {
            self::assertStringContainsString('rupture', $e->getMessage());
        }
        self::assertSame([], $this->contenuSession(), 'Rien ne doit être écrit en session.');
    }

    #[DataProvider('quantitesInvalides')]
    public function testAjoutQuantiteInferieureAUnRefuse(int $quantite): void
    {
        $produit = $this->produit();

        $this->expectException(CartException::class);

        $this->service->add($produit->getId(), $quantite);
    }

    /** @return iterable<string, array{int}> */
    public static function quantitesInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'négative' => [-3];
    }

    public function testTrenteEtUniemeLigneRefusee(): void
    {
        for ($i = 0; $i < CartService::MAX_LINES; ++$i) {
            $this->service->add($this->produit()->getId());
        }
        $trente_et_unieme = $this->produit();

        try {
            $this->service->add($trente_et_unieme->getId());
            self::fail('La 31e ligne doit être refusée.');
        } catch (CartException $e) {
            self::assertStringContainsString('plein', $e->getMessage());
        }
        self::assertCount(30, $this->contenuSession());
    }

    public function testLigneExistanteModifiableQuandPanierPlein(): void
    {
        $premier = $this->produit();
        $this->service->add($premier->getId());
        for ($i = 1; $i < CartService::MAX_LINES; ++$i) {
            $this->service->add($this->produit()->getId());
        }

        self::assertSame(2, $this->service->add($premier->getId()), 'Un produit déjà présent reste modifiable panier plein.');
    }

    public function testSetQuantityFixeLaQuantite(): void
    {
        $produit = $this->produit();
        $this->service->add($produit->getId(), 2);

        self::assertSame(7, $this->service->setQuantity($produit->getId(), 7));
        self::assertSame(10, $this->service->setQuantity($produit->getId(), 99), 'Plafonnée à 10.');
    }

    public function testSetQuantityZeroSupprimeLaLigne(): void
    {
        $produit = $this->produit();
        $this->service->add($produit->getId(), 2);

        self::assertSame(0, $this->service->setQuantity($produit->getId(), 0));
        self::assertSame([], $this->contenuSession());
        self::assertFalse($this->session->has(CartService::SESSION_KEY), 'La clé de session est supprimée quand le panier est vide.');
    }

    public function testSetQuantityNegativeRefusee(): void
    {
        $produit = $this->produit();

        $this->expectException(CartException::class);

        $this->service->setQuantity($produit->getId(), -1);
    }

    public function testRemoveSupprimeLaLigneEtEstIdempotent(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->service->add($a->getId());
        $this->service->add($b->getId(), 2);

        $this->service->remove($a->getId());
        $this->service->remove($a->getId());

        self::assertSame([$b->getId()->toRfc4122() => 2], $this->contenuSession());
    }

    public function testRemoveAvecIdInvalideSansEffetNiException(): void
    {
        $produit = $this->produit();
        $this->service->add($produit->getId());

        $this->service->remove('n-importe-quoi');

        self::assertSame(1, $this->service->countItems());
    }

    public function testClearVideLePanier(): void
    {
        $this->service->add($this->produit()->getId(), 3);

        $this->service->clear();

        self::assertSame(0, $this->service->countItems());
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testCountItemsSansRequete(): void
    {
        $produit = $this->produit();
        $this->service->add($produit->getId(), 4);
        $avant = $this->appelsRepository;

        self::assertSame(4, $this->service->countItems());
        self::assertSame($avant, $this->appelsRepository, 'countItems() ne doit interroger ni le dépôt ni la base.');
    }

    public function testSessionNonDemarreeSansCookieRenvoieZeroSansLaDemarrer(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $pile = new RequestStack();
        $pile->push($request);
        $service = new CartService($pile, $this->repository);

        self::assertSame(0, $service->countItems());
        self::assertTrue($service->getCart()->isEmpty());
        self::assertSame(0, $service->quantityOf(Uuid::v7()));
        $service->clear();
        self::assertFalse($session->isStarted(), 'Les lectures ne doivent pas démarrer de session.');
    }

    public function testSansRequeteCouranteLecturesVides(): void
    {
        $service = new CartService(new RequestStack(), $this->repository);

        self::assertSame(0, $service->countItems());
        self::assertTrue($service->getCart()->isEmpty());
    }

    public function testNormalisationUuidMajuscules(): void
    {
        $produit = $this->produit();
        $majuscules = strtoupper($produit->getId()->toRfc4122());

        $this->service->add($majuscules);
        $this->service->add($produit->getId(), 2);

        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->contenuSession(), 'Une seule ligne, clé en minuscules.');
        self::assertSame(3, $this->service->quantityOf($majuscules));
    }

    public function testDonneesDeSessionCorrompuesIgnorees(): void
    {
        $bon = $this->produit();
        $this->session->set(CartService::SESSION_KEY, [
            $bon->getId()->toRfc4122() => 2,
            'pas-un-uuid' => 3,
            Uuid::v7()->toRfc4122() => 'abc',
            Uuid::v7()->toRfc4122() => 0,
            Uuid::v7()->toRfc4122() => 11,
            Uuid::v7()->toRfc4122() => 1.5,
            42 => 1,
        ]);

        self::assertSame(2, $this->service->countItems(), 'Seule l\'entrée valide est retenue.');

        $this->session->set(CartService::SESSION_KEY, 'corrompu');
        self::assertSame(0, $this->service->countItems(), 'Une valeur non tableau est ignorée.');
    }

    public function testGetCartPrixCourantEtTotaux(): void
    {
        $a = $this->produit(20, 1999, true, 'A');
        $b = $this->produit(20, 10, true, 'B');
        $this->service->add($a->getId(), 3);
        $this->service->add($b->getId(), 2);

        $a->setPriceInCents(2500);
        $panier = $this->service->getCart();

        self::assertCount(2, $panier->lines);
        self::assertSame('A', $panier->lines[0]->product->getName(), 'L\'ordre d\'insertion est conservé.');
        self::assertSame(2500, $panier->lines[0]->unitPriceInCents, 'Le prix courant du catalogue est utilisé.');
        self::assertSame(7500, $panier->lines[0]->lineTotalInCents);
        self::assertSame(7500 + 20, $panier->getSubtotalInCents());
        self::assertSame(5, $panier->getTotalQuantity());
        self::assertSame([], $panier->notices);
        self::assertSame(10, $panier->lines[0]->maxQuantity);
    }

    public function testGetCartProduitDisparuGenereUneNotice(): void
    {
        $garde = $this->produit(20, 1000, true, 'Garde');
        $disparu = $this->produit();
        $this->service->add($garde->getId());
        $this->service->add($disparu->getId(), 2);

        unset($this->catalogue[$disparu->getId()->toRfc4122()]);
        $panier = $this->service->getCart();

        self::assertCount(1, $panier->lines);
        self::assertCount(1, $panier->notices);
        self::assertStringContainsString("n'est plus disponible", $panier->notices[0]);
        self::assertSame([$garde->getId()->toRfc4122() => 1], $this->contenuSession(), 'La session est réécrite sans la ligne.');
    }

    public function testGetCartProduitDesactiveOuEnRuptureRetire(): void
    {
        $desactive = $this->produit(20, 1000, true, 'Désactivé');
        $rupture = $this->produit(20, 1000, true, 'Rupture');
        $this->service->add($desactive->getId());
        $this->service->add($rupture->getId());

        $desactive->setIsActive(false);
        $rupture->initializeStock(0);
        $panier = $this->service->getCart();

        self::assertTrue($panier->isEmpty());
        self::assertCount(2, $panier->notices);
        self::assertStringContainsString('Rupture', implode(' ', $panier->notices), 'Le nom du produit connu figure dans la notice.');
        self::assertFalse($this->session->has(CartService::SESSION_KEY), 'Session réécrite : panier vidé.');
    }

    public function testGetCartQuantiteRamenieeAuStock(): void
    {
        $produit = $this->produit(10, 1000, true, 'Peau');
        $this->service->add($produit->getId(), 8);

        $produit->initializeStock(3);
        $panier = $this->service->getCart();

        self::assertSame(3, $panier->lines[0]->quantity);
        self::assertSame(3000, $panier->getSubtotalInCents());
        self::assertCount(1, $panier->notices);
        self::assertStringContainsString('limitée à 3', $panier->notices[0]);
        self::assertSame([$produit->getId()->toRfc4122() => 3], $this->contenuSession(), 'La session est réécrite avec la quantité corrigée.');
    }

    public function testGetCartPanierVideNeRequeteriePas(): void
    {
        $avant = $this->appelsRepository;

        self::assertTrue($this->service->getCart()->isEmpty());
        self::assertSame($avant, $this->appelsRepository);
    }

    public function testQuantityOf(): void
    {
        $produit = $this->produit();
        $this->service->add($produit->getId(), 4);

        self::assertSame(4, $this->service->quantityOf($produit->getId()));
        self::assertSame(0, $this->service->quantityOf(Uuid::v7()));
        self::assertSame(0, $this->service->quantityOf('invalide'), 'Un ID invalide donne 0 sans exception.');
    }

    public function testMaxFor(): void
    {
        self::assertSame(10, $this->service->maxFor($this->produit(50)));
        self::assertSame(10, $this->service->maxFor($this->produit(10)));
        self::assertSame(4, $this->service->maxFor($this->produit(4)));
        self::assertSame(0, $this->service->maxFor($this->produit(0)));
    }
}
