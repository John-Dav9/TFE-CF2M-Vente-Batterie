<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CheckoutAddressData;
use App\Entity\User;
use App\Enum\ShippingCountry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class CheckoutAddressDataTest extends TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function valide(): CheckoutAddressData
    {
        $d = new CheckoutAddressData();
        $d->recipient = 'Claire Martin';
        $d->line1 = '12 rue de la Paix';
        $d->postalCode = '75002';
        $d->city = 'Paris';
        $d->country = ShippingCountry::France;
        $d->cartFingerprint = 'abc';

        return $d;
    }

    /**
     * @return list<string> chemins des violations
     */
    private function chemins(CheckoutAddressData $d): array
    {
        return array_map(static fn ($v): string => $v->getPropertyPath(), array_values(iterator_to_array($this->validator->validate($d))));
    }

    public function testAdresseValide(): void
    {
        self::assertSame([], $this->chemins($this->valide()));
    }

    public function testChampsObligatoires(): void
    {
        $chemins = $this->chemins(new CheckoutAddressData());

        foreach (['recipient', 'line1', 'postalCode', 'city', 'country', 'cartFingerprint'] as $champ) {
            self::assertContains($champ, $chemins, "Le champ $champ est obligatoire.");
        }
        self::assertNotContains('line2', $chemins);
        self::assertNotContains('phone', $chemins);
    }

    public function testCodePostalIncoherentAvecLePaysEstRefuse(): void
    {
        $d = $this->valide();
        $d->country = ShippingCountry::Belgium; // BE = 4 chiffres, 75002 en a 5

        self::assertSame(['postalCode'], $this->chemins($d));
    }

    public function testCodePostalNeerlandaisAccepte(): void
    {
        $d = $this->valide();
        $d->country = ShippingCountry::Netherlands;
        $d->postalCode = '1011 ab';

        self::assertSame([], $this->chemins($d));
    }

    public function testTelephoneInvalideRefuse(): void
    {
        $d = $this->valide();
        $d->phone = 'abc';

        self::assertContains('phone', $this->chemins($d));
    }

    public function testLongueursMaximales(): void
    {
        $d = $this->valide();
        $d->recipient = str_repeat('a', 151);
        $d->city = str_repeat('a', 101);

        $chemins = $this->chemins($d);
        self::assertContains('recipient', $chemins);
        self::assertContains('city', $chemins);
    }

    public function testConversionEnShippingAddressMetLeCodePostalEnMajuscules(): void
    {
        $d = $this->valide();
        $d->country = ShippingCountry::Netherlands;
        $d->postalCode = '1011 ab';
        $d->line2 = 'Bât. B';
        $d->phone = '+32 2 123 45 67';

        $adresse = $d->toShippingAddress();

        self::assertSame('1011 AB', $adresse->postalCode);
        self::assertSame('NL', $adresse->country);
        self::assertSame('Bât. B', $adresse->line2);
        self::assertSame('+32 2 123 45 67', $adresse->phone);
        self::assertSame('Claire Martin', $adresse->recipient);
    }

    public function testForCustomerPrerempliLeDestinataireEtLEmpreinte(): void
    {
        $d = CheckoutAddressData::forCustomer(new User('c@test.local', 'Claire', 'Martin'), 'empreinte');

        self::assertSame('Claire Martin', $d->recipient);
        self::assertSame('empreinte', $d->cartFingerprint);
        self::assertNull($d->country, 'Aucun pays présélectionné.');
    }
}
