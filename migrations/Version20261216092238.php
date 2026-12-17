<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216092238 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE activity_exercise ADD position INT NOT NULL DEFAULT 0');
        $this->addSql('
            UPDATE activity_exercise ae
            INNER JOIN (
                SELECT
                    activity_id,
                    exercise_id,
                    ROW_NUMBER() OVER (
                        PARTITION BY activity_id
                        ORDER BY exercise_id ASC
                    ) - 1 AS new_position
                FROM activity_exercise
            ) ranked
            ON ae.activity_id = ranked.activity_id
            AND ae.exercise_id = ranked.exercise_id
            SET ae.position = ranked.new_position
        ');
        $this->addSql('ALTER TABLE exercise DROP position');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE activity_exercise DROP position');
        $this->addSql('ALTER TABLE exercise ADD position INT NOT NULL');
    }
}
