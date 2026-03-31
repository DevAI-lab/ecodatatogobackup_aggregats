<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251229082904 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE indicateur ALTER code DROP NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER libelle DROP NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER description SET NOT NULL');
        $this->addSql('ALTER TABLE sous_indicateur ALTER description SET NOT NULL');
        $this->addSql('ALTER TABLE sous_indicateur ALTER actif SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE indicateur ALTER code SET NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER libelle SET NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER description DROP NOT NULL');
        $this->addSql('ALTER TABLE sous_indicateur ALTER description DROP NOT NULL');
        $this->addSql('ALTER TABLE sous_indicateur ALTER actif DROP NOT NULL');
    }
}
