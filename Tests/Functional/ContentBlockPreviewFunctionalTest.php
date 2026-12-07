<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use Symfony\Component\HttpFoundation\Request;

final class ContentBlockPreviewFunctionalTest extends MauticMysqlTestCase
{
    public function testTheEditorReceivesCompiledHtmlOnlyForPublishedLinkedBlocks(): void
    {
        $linked       = $this->block('Published footer', true, true, '<p>Footer</p>');
        $copy         = $this->block('Copied footer', false, true, null);
        $unpublished  = $this->block('Hidden footer', true, false, '<p>Hidden</p>');

        $this->client->request(Request::METHOD_GET, '/s/content-blocks/editor/linked');

        $this->assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertTrue($payload['success']);
        $this->assertIsArray($payload['blocks']);

        $linkedId = (string) $linked->getId();
        $this->assertSame('Published footer', $payload['blocks'][$linkedId]['name']);
        $this->assertSame('<p>Footer</p>', $payload['blocks'][$linkedId]['html']);
        $this->assertArrayNotHasKey((string) $copy->getId(), $payload['blocks']);
        $this->assertArrayNotHasKey((string) $unpublished->getId(), $payload['blocks']);
    }

    private function block(string $name, bool $linked, bool $published, ?string $html): ContentBlock
    {
        $block = new ContentBlock();
        $block->setName($name);
        $block->setHtmlContent('<mj-section><mj-column><mj-text>Footer</mj-text></mj-column></mj-section>');
        $block->setLinked($linked);
        $block->setCompiledHtml($html);
        $block->setIsPublished($published);

        $model = self::getContainer()->get(ContentBlockModel::class);
        $this->assertInstanceOf(ContentBlockModel::class, $model);
        $model->saveEntity($block);

        return $block;
    }
}
