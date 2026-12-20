<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261220111131 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE session_planning DROP FOREIGN KEY `FK_5F35DF9E613FECDF`');
        $this->addSql('ALTER TABLE session_planning ADD CONSTRAINT FK_5F35DF9E613FECDF FOREIGN KEY (session_id) REFERENCES session (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE session_planning DROP FOREIGN KEY FK_5F35DF9E613FECDF');
        $this->addSql('ALTER TABLE session_planning ADD CONSTRAINT `FK_5F35DF9E613FECDF` FOREIGN KEY (session_id) REFERENCES session (id)');
    }
}
