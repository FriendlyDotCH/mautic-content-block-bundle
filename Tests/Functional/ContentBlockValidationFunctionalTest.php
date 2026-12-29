<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ContentBlockValidationFunctionalTest extends MauticMysqlTestCase
{
    /**
     * @param list<string> $expectedPaths
     *
     * @dataProvider blockProvider
     */
    #[DataProvider('blockProvider')]
    public function testTheContentMustMatchTheType(BlockType $type, string $content, bool $linked, array $expectedPaths): void
    {
        $block = $this->block('Footer', $type, $content);
        $block->setLinked($linked);
        $block->setCompiledHtml($linked ? '<p>Footer</p>' : null);

        $this->assertSame($expectedPaths, $this->violationPaths($block));
    }

    /**
     * @return iterable<string, array{BlockType, string, bool, list<string>}>
     */
    public static function blockProvider(): iterable
    {
        yield 'mjml copy' => [BlockType::MJML, '<mj-section></mj-section>', false, []];
        yield 'html copy' => [BlockType::HTML, '<section></section>', false, []];
        yield 'html in an mjml block' => [BlockType::MJML, '<section></section>', false, ['htmlContent']];
        yield 'mjml in an html block' => [BlockType::HTML, '<mj-section></mj-section>', false, ['htmlContent']];
        yield 'empty copy block' => [BlockType::MJML, '', false, []];
        yield 'older linked block with plain html' => [BlockType::MJML, '<p>Footer</p>', true, []];
        yield 'linked html block' => [BlockType::HTML, '<p>Footer</p>', true, ['linked']];
    }

    public function testNamesAreUniquePerType(): void
    {
        $this->em->persist($this->block('Footer', BlockType::MJML, '<mj-section></mj-section>'));
        $this->em->flush();

        $this->assertSame([], $this->violationPaths($this->block('Footer', BlockType::HTML, '<section></section>')));
        $this->assertSame(['name'], $this->violationPaths($this->block('Footer', BlockType::MJML, '<mj-section></mj-section>')));
    }

    private function block(string $name, BlockType $type, string $content): ContentBlock
    {
        return (new ContentBlock())->setName($name)->setBlockType($type)->setHtmlContent($content);
    }

    /**
     * @return list<string>
     */
    private function violationPaths(ContentBlock $block): array
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $paths = [];
        foreach ($validator->validate($block) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
