<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209235748 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les dates d\'expédition et de remboursement (shipped_at, refunded_at) sur customer_order';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD shipped_at DATETIME DEFAULT NULL, ADD refunded_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order DROP shipped_at, DROP refunded_at');
    }
}
