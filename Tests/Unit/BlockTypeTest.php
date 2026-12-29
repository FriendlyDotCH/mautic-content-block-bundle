<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Unit;

use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BlockTypeTest extends TestCase
{
    /**
     * @dataProvider contentProvider
     */
    #[DataProvider('contentProvider')]
    public function testTheTypeFollowsTheMarkup(string $content, BlockType $expected): void
    {
        $this->assertSame($expected, BlockType::fromContent($content));
    }

    /**
     * @return iterable<string, array{string, BlockType}>
     */
    public static function contentProvider(): iterable
    {
        yield 'mjml' => ['<mj-section></mj-section>', BlockType::MJML];
        yield 'upper-case mjml' => ['<MJ-SECTION></MJ-SECTION>', BlockType::MJML];
        yield 'html' => ['<section><p>mj-section</p></section>', BlockType::HTML];
    }

    public function testANewBlockIsMjmlAndRecordsTypeChangesAsStrings(): void
    {
        $block = new ContentBlock();
        $this->assertSame(BlockType::MJML, $block->getBlockType());

        $block->setBlockType(BlockType::MJML);
        $this->assertSame([], $block->getChanges());

        $block->setBlockType(BlockType::HTML);
        $this->assertSame(BlockType::HTML, $block->getBlockType());
        $this->assertSame(['blockType' => ['mjml', 'html']], $block->getChanges());
    }
}
