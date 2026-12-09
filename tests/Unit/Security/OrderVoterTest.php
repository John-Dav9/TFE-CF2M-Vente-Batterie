<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Security\Voter\OrderVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Workflow\WorkflowInterface;

final class OrderVoterTest extends TestCase
{
    private function voter(bool $peutAnnuler): OrderVoter
    {
        $workflow = $this->createStub(WorkflowInterface::class);
        $workflow->method('can')->willReturn($peutAnnuler);

        return new OrderVoter($workflow);
    }

    private function jeton(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    public function testLeProprietairePeutVoirSaCommande(): void
    {
        $user = new User('a@test.local', 'A', 'A');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter(true)->vote($this->jeton($user), new Order($user), [OrderVoter::VIEW]));
    }

    public function testUnAutreClientNePeutPasVoirLaCommande(): void
    {
        $proprietaire = new User('a@test.local', 'A', 'A');
        $autre = new User('b@test.local', 'B', 'B');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true)->vote($this->jeton($autre), new Order($proprietaire), [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true)->vote($this->jeton($autre), new Order($proprietaire), [OrderVoter::CANCEL]));
    }

    public function testUnAnonymeEstRefuse(): void
    {
        $user = new User('a@test.local', 'A', 'A');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true)->vote(new NullToken(), new Order($user), [OrderVoter::VIEW]));
    }

    public function testAnnulationExigeLeProprietaireEtLaTransitionPossible(): void
    {
        $user = new User('a@test.local', 'A', 'A');
        $commande = new Order($user);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter(true)->vote($this->jeton($user), $commande, [OrderVoter::CANCEL]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(false)->vote($this->jeton($user), $commande, [OrderVoter::CANCEL]), 'Transition « cancel » impossible : refus même pour le propriétaire.');
    }

    public function testLeVoterSAbstientPourUnAutreAttributOuSujet(): void
    {
        $user = new User('a@test.local', 'A', 'A');

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter(true)->vote($this->jeton($user), new Order($user), ['AUTRE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter(true)->vote($this->jeton($user), new \stdClass(), [OrderVoter::VIEW]));
    }

    public function testPaiementExigeLeProprietaireEtLaTransitionPay(): void
    {
        $user = new User('a@test.local', 'A', 'A');
        $autre = new User('b@test.local', 'B', 'B');
        $commande = new Order($user);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter(true)->vote($this->jeton($user), $commande, [OrderVoter::PAY]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(false)->vote($this->jeton($user), $commande, [OrderVoter::PAY]), 'Transition « pay » impossible : refus même pour le propriétaire.');
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true)->vote($this->jeton($autre), $commande, [OrderVoter::PAY]), 'Un autre client ne peut pas payer.');
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true)->vote(new NullToken(), $commande, [OrderVoter::PAY]), 'Un anonyme ne peut pas payer.');
    }

    public function testLeVoterInterrogeLaTransitionPay(): void
    {
        $user = new User('a@test.local', 'A', 'A');
        $commande = new Order($user);
        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->expects(self::once())->method('can')->with($commande, 'pay')->willReturn(true);

        (new OrderVoter($workflow))->vote($this->jeton($user), $commande, [OrderVoter::PAY]);
    }
}
