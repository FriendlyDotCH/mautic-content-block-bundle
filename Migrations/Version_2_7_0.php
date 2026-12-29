<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaException;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * Adds the `block_type` column. Existing blocks are MJML, except copy blocks whose content
 * has no MJML tag (same rule as BlockType::fromContent()). Linked and empty blocks stay MJML.
 */
class Version_2_7_0 extends AbstractMigration
{
    private string $table = 'friendly_content_blocks';

    protected function isApplicable(Schema $schema): bool
    {
        try {
            return !$schema->getTable($this->concatPrefix($this->table))->hasColumn('block_type');
        } catch (SchemaException) {
            return false;
        }
    }

    protected function up(): void
    {
        $blocks = $this->concatPrefix($this->table);
        $this->addSql("ALTER TABLE `{$blocks}` ADD `block_type` VARCHAR(10) DEFAULT 'mjml' NOT NULL AFTER `name`");
        $this->addSql("UPDATE `{$blocks}` SET `block_type` = 'html' WHERE `is_linked` = 0 AND TRIM(`html_content`) <> '' AND LOCATE('<mj-', LOWER(`html_content`)) = 0");
    }
}
