<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class ContentBlockFormFunctionalTest extends MauticMysqlTestCase
{
    private const MJML = '<mj-section><mj-column><mj-text>Footer</mj-text></mj-column></mj-section>';
    private const HTML = '<style>.a{color:red}</style><section class="a">Footer</section>';

    /**
     * @dataProvider typeProvider
     */
    #[DataProvider('typeProvider')]
    public function testABlockIsCreatedWithTheChosenType(BlockType $type, string $content): void
    {
        $crawler = $this->request('/s/content-blocks/new');
        $this->assertSame('mjml', $crawler->filter('input[name="content_block[blockType]"]:checked')->attr('value'));

        $this->save($crawler, ['name' => 'Footer', 'blockType' => $type->value, 'htmlContent' => $content]);

        $block = $this->em->getRepository(ContentBlock::class)->findOneBy(['name' => 'Footer']);
        $this->assertInstanceOf(ContentBlock::class, $block);
        $this->assertSame($type, $block->getBlockType());
        $this->assertSame($content, $block->getHtmlContent());
    }

    /**
     * @return iterable<string, array{BlockType, string}>
     */
    public static function typeProvider(): iterable
    {
        yield 'mjml' => [BlockType::MJML, self::MJML];
        yield 'html' => [BlockType::HTML, self::HTML];
    }

    /**
     * @dataProvider rejectedProvider
     */
    #[DataProvider('rejectedProvider')]
    public function testARejectedNewBlockKeepsTheChosenType(string $content, string $linked, string $message): void
    {
        $crawler = $this->request('/s/content-blocks/new');
        $crawler = $this->save($crawler, [
            'name' => 'Footer', 'blockType' => 'html', 'htmlContent' => $content, 'linked' => $linked,
        ]);

        $this->assertStringContainsString($message, $crawler->filter('#cb-mjml-editor')->text());
        $this->assertSame('html', $crawler->filter('input[name="content_block[blockType]"]:checked')->attr('value'));
        $this->assertSame(0, $this->em->getRepository(ContentBlock::class)->count([]));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function rejectedProvider(): iterable
    {
        yield 'mjml code' => [self::MJML, '0', 'This is an HTML block, but its code has MJML tags.'];
        yield 'linked' => [self::HTML, '1', 'An HTML block cannot be linked.'];
    }

    public function testABlockWithoutASubmittedTypeIsMjml(): void
    {
        $this->submitRaw('/s/content-blocks/new', ['name' => 'Footer', 'htmlContent' => self::MJML]);

        $block = $this->em->getRepository(ContentBlock::class)->findOneBy(['name' => 'Footer']);
        $this->assertInstanceOf(ContentBlock::class, $block);
        $this->assertSame(BlockType::MJML, $block->getBlockType());
    }

    public function testAnUnknownTypeIsRejected(): void
    {
        $this->submitRaw('/s/content-blocks/new', ['name' => 'Footer', 'htmlContent' => self::MJML, 'blockType' => 'pdf']);

        $this->assertSame(0, $this->em->getRepository(ContentBlock::class)->count([]));
    }

    public function testTheTypeOfASavedBlockIsFixed(): void
    {
        $block = $this->block('Footer', BlockType::HTML, self::HTML);
        $url   = '/s/content-blocks/edit/'.$block->getId();

        $crawler = $this->request($url);
        $this->assertCount(0, $crawler->filter('input[name="content_block[blockType]"]'));
        $this->assertStringContainsString('HTML', $crawler->filter('#cb-block-type')->text());
        $this->assertSame('html', $crawler->filter('#cb-mjml-editor')->attr('data-block-type'));

        $this->save($crawler, ['htmlContent' => '<section>New</section>']);
        $this->assertStored($block, BlockType::HTML, '<section>New</section>');

        $this->submitRaw($url, ['name' => 'Footer', 'htmlContent' => self::MJML, 'blockType' => 'mjml']);
        $this->assertStored($block, BlockType::HTML, '<section>New</section>');
    }

    public function testTheListShowsAndSortsTypes(): void
    {
        $this->block('A', BlockType::MJML, self::MJML);
        $this->block('B', BlockType::HTML, self::HTML);

        $rows = [];
        foreach ([1, 2] as $ignored) {
            $crawler = $this->request('/s/content-blocks?orderby=cb.blockType');
            $rows[]  = $crawler->filter('td.col-cb-type')->each(static fn (Crawler $cell): string => $cell->text());
        }

        sort($rows);
        $this->assertSame([['HTML', 'MJML'], ['MJML', 'HTML']], $rows);
    }

    private function request(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @param array<string, string> $values
     */
    private function save(Crawler $crawler, array $values): Crawler
    {
        $form = $crawler->selectButton('content_block[buttons][save]')->form();
        foreach ($values as $name => $value) {
            $form['content_block['.$name.']'] = $value;
        }

        $crawler = $this->client->submit($form);
        $this->assertResponseIsSuccessful();
        $this->em->clear();

        return $crawler;
    }

    /**
     * Submits values the rendered form would not allow.
     *
     * @param array<string, string> $values
     */
    private function submitRaw(string $url, array $values): void
    {
        $token = (string) $this->request($url)->filter('input[name="content_block[_token]"]')->attr('value');
        $values += ['_token' => $token, 'linked' => '0', 'buttons' => ['save' => '']];

        $this->client->request('POST', $url, ['content_block' => $values]);
        $this->assertResponseIsSuccessful();
        $this->em->clear();
    }

    private function block(string $name, BlockType $type, string $content): ContentBlock
    {
        $block = (new ContentBlock())->setName($name)->setBlockType($type)->setHtmlContent($content);
        $this->em->persist($block);
        $this->em->flush();

        return $block;
    }

    private function assertStored(ContentBlock $block, BlockType $type, string $content): void
    {
        $stored = $this->em->find(ContentBlock::class, $block->getId());
        $this->assertInstanceOf(ContentBlock::class, $stored);
        $this->assertSame($type, $stored->getBlockType());
        $this->assertSame($content, $stored->getHtmlContent());
    }
}
