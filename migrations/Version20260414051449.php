<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260414051449 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE import_log ADD nom_fichier VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE import_log ALTER type TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE import_log ALTER message DROP NOT NULL');
        $this->addSql('ALTER TABLE import_log ALTER domaine_id DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE import_log DROP nom_fichier');
        $this->addSql('ALTER TABLE import_log ALTER type TYPE VARCHAR(30)');
        $this->addSql('ALTER TABLE import_log ALTER message SET NOT NULL');
        $this->addSql('ALTER TABLE import_log ALTER domaine_id SET NOT NULL');
    }
}
