<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261217123512 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE session_planning (id INT AUTO_INCREMENT NOT NULL, visibility VARCHAR(255) NOT NULL, date DATE NOT NULL, comment LONGTEXT DEFAULT NULL, session_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_5F35DF9E613FECDF (session_id), INDEX IDX_5F35DF9EA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE session_planning ADD CONSTRAINT FK_5F35DF9E613FECDF FOREIGN KEY (session_id) REFERENCES session (id)');
        $this->addSql('ALTER TABLE session_planning ADD CONSTRAINT FK_5F35DF9EA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE activity_exercise CHANGE position position INT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE session_planning DROP FOREIGN KEY FK_5F35DF9E613FECDF');
        $this->addSql('ALTER TABLE session_planning DROP FOREIGN KEY FK_5F35DF9EA76ED395');
        $this->addSql('DROP TABLE session_planning');
        $this->addSql('ALTER TABLE activity_exercise CHANGE position position INT DEFAULT 0 NOT NULL');
    }
}
