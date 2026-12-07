<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\ShippingAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ShippingAddressTest extends TestCase
{
    private function validateur(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testPaysMisEnMajusculesEtChampsNormalises(): void
    {
        $adresse = new ShippingAddress('  Jeanne Dupont ', ' 12 rue des Tambours ', '   ', ' 1000 ', ' Bruxelles ', ' be ', '');

        self::assertSame('BE', $adresse->country);
        self::assertNull($adresse->line2, 'Une chaîne vide (après trim) devient null.');
        self::assertNull($adresse->phone);
        self::assertSame('Jeanne Dupont', $adresse->recipient);
        self::assertSame('1000', $adresse->postalCode);
        self::assertSame('Bruxelles', $adresse->city);
    }

    public function testAdresseValideSansViolation(): void
    {
        $adresse = new ShippingAddress('Jeanne Dupont', '12 rue des Tambours', null, '1000', 'Bruxelles', 'BE', '+32 2 123 45 67');

        self::assertCount(0, $this->validateur()->validate($adresse), 'Une adresse valide ne doit produire aucune violation.');
    }

    public function testPaysInvalide(): void
    {
        $adresse = new ShippingAddress('Jeanne Dupont', '12 rue des Tambours', null, '1000', 'Bruxelles', 'XX');

        self::assertGreaterThan(0, \count($this->validateur()->validate($adresse)), 'Le pays « XX » doit être refusé.');
    }

    public function testCodePostalVideInvalide(): void
    {
        $adresse = new ShippingAddress('Jeanne Dupont', '12 rue des Tambours', null, '', 'Bruxelles', 'BE');

        self::assertGreaterThan(0, \count($this->validateur()->validate($adresse)), 'Un code postal vide doit être refusé.');
    }
}
