<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260219132336 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE domaine_economique ADD type_graphique VARCHAR(55) DEFAULT NULL');
        $this->addSql('ALTER TABLE domaine_economique ADD couleur_graphique VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE domaine_economique ALTER code TYPE VARCHAR(100)');
        $this->addSql('ALTER TABLE indicateur ADD type_graphique_override VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE indicateur ADD unite_axe_y VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER code DROP NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER libelle TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE indicateur ALTER libelle DROP NOT NULL');
        $this->addSql('ALTER TABLE periode ALTER type_periode SET NOT NULL');
        $this->addSql('ALTER TABLE periode ALTER libelle TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE produit_agricole ALTER nom TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE sous_indicateur DROP CONSTRAINT fk_sous_indicateur_parent');
        $this->addSql('ALTER TABLE sous_indicateur ALTER groupe TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE sous_indicateur ADD CONSTRAINT FK_9A1E6FCD727ACA70 FOREIGN KEY (parent_id) REFERENCES sous_indicateur (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE unite ALTER libelle TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE valeur_indicateur ALTER valeur TYPE NUMERIC(20, 5)');
        $this->addSql('ALTER TABLE valeur_indicateur ALTER indicateur_id SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE domaine_economique DROP type_graphique');
        $this->addSql('ALTER TABLE domaine_economique DROP couleur_graphique');
        $this->addSql('ALTER TABLE domaine_economique ALTER code TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE indicateur DROP type_graphique_override');
        $this->addSql('ALTER TABLE indicateur DROP unite_axe_y');
        $this->addSql('ALTER TABLE indicateur ALTER code SET NOT NULL');
        $this->addSql('ALTER TABLE indicateur ALTER libelle TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE indicateur ALTER libelle SET NOT NULL');
        $this->addSql('ALTER TABLE periode ALTER type_periode DROP NOT NULL');
        $this->addSql('ALTER TABLE periode ALTER libelle TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE produit_agricole ALTER nom TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE sous_indicateur DROP CONSTRAINT FK_9A1E6FCD727ACA70');
        $this->addSql('ALTER TABLE sous_indicateur ALTER groupe TYPE VARCHAR(50)');
        $this->addSql('ALTER TABLE sous_indicateur ADD CONSTRAINT fk_sous_indicateur_parent FOREIGN KEY (parent_id) REFERENCES sous_indicateur (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE unite ALTER libelle TYPE VARCHAR(100)');
        $this->addSql('ALTER TABLE valeur_indicateur ALTER valeur TYPE NUMERIC(25, 2)');
        $this->addSql('ALTER TABLE valeur_indicateur ALTER indicateur_id DROP NOT NULL');
    }
}
