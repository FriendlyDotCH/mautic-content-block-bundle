<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticContentBlockBundle\Migrations\Version_2_7_0;

final class BlockTypeMigrationFunctionalTest extends MauticMysqlTestCase
{
    // ALTER TABLE commits implicitly, so the rollback cleanup cannot be used.
    protected $useCleanupRollback = false;

    public function testExistingBlocksGetTheTypeOfTheirContent(): void
    {
        $prefix = self::getContainer()->getParameter('mautic.db_table_prefix');
        $this->assertIsString($prefix);
        $table = $prefix.'friendly_content_blocks';

        $this->connection->executeStatement("ALTER TABLE `{$table}` DROP COLUMN `block_type`");

        $rows = [
            'mjml copy'       => ['<mj-section></mj-section>', 0],
            'upper-case mjml' => ['<MJ-SECTION></MJ-SECTION>', 0],
            'html copy'       => ['<section></section>', 0],
            'empty copy'      => [' ', 0],
            'linked html'     => ['<p>Footer</p>', 1],
        ];
        foreach ($rows as $name => [$content, $linked]) {
            $this->connection->insert($table, [
                'name'         => $name,
                'html_content' => $content,
                'is_linked'    => $linked,
                'is_published' => 1,
            ]);
        }

        $migration = new Version_2_7_0($this->em, $prefix);
        $this->assertTrue($migration->shouldExecute());
        $migration->execute();
        $this->assertFalse($migration->shouldExecute());

        $this->assertEquals([
            'mjml copy'       => 'mjml',
            'upper-case mjml' => 'mjml',
            'html copy'       => 'html',
            'empty copy'      => 'mjml',
            'linked html'     => 'mjml',
        ], $this->connection->fetchAllKeyValue("SELECT `name`, `block_type` FROM `{$table}`"));
    }
}
