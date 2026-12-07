<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use Symfony\Component\HttpFoundation\Request;

final class ContentBlockDeleteFunctionalTest extends MauticMysqlTestCase
{
    public function testBatchDeleteKeepsALinkedBlockThatEmailsUse(): void
    {
        $used   = $this->block('Used footer');
        $free   = $this->block('Free footer');
        $usedId = $used->getId();
        $freeId = $free->getId();
        $this->emailReferencing($used);

        $this->client->request(
            Request::METHOD_POST,
            '/s/content-blocks/batchDelete/0?ids='.json_encode([$used->getId(), $free->getId()])
        );
        $this->assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('November news', $page);
        $this->assertStringContainsString('still used by', $page);

        $this->em->clear();
        $this->assertInstanceOf(ContentBlock::class, $this->em->find(ContentBlock::class, $usedId));
        $this->assertNull($this->em->find(ContentBlock::class, $freeId));
    }

    public function testTheEditorApiRefusesToDeleteALinkedBlockThatEmailsUse(): void
    {
        $used = $this->block('Used footer');
        $this->emailReferencing($used);

        $this->client->request(Request::METHOD_DELETE, '/s/content-blocks/editor/'.$used->getId());

        $this->assertResponseStatusCodeSame(409);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertFalse($payload['success']);
        $this->assertStringContainsString('November news', (string) $payload['error']);

        $this->em->clear();
        $this->assertInstanceOf(ContentBlock::class, $this->em->find(ContentBlock::class, $used->getId()));
    }

    public function testTheEditorApiDeletesALinkedBlockThatNoEmailUses(): void
    {
        $free   = $this->block('Free footer');
        $freeId = $free->getId();

        $this->client->request(Request::METHOD_DELETE, '/s/content-blocks/editor/'.$freeId);

        $this->assertResponseIsSuccessful();
        $this->em->clear();
        $this->assertNull($this->em->find(ContentBlock::class, $freeId));
    }

    private function block(string $name): ContentBlock
    {
        $block = new ContentBlock();
        $block->setName($name);
        $block->setHtmlContent('<mj-section><mj-column><mj-text>Footer</mj-text></mj-column></mj-section>');
        $block->setLinked(true);
        $block->setCompiledHtml('<p>Footer</p>');
        $block->setIsPublished(true);

        $model = self::getContainer()->get(ContentBlockModel::class);
        $this->assertInstanceOf(ContentBlockModel::class, $model);
        $model->saveEntity($block);

        return $block;
    }

    private function emailReferencing(ContentBlock $block): void
    {
        $email = new Email();
        $email->setName('November news');
        $email->setSubject('November news');
        $email->setEmailType('template');
        $email->setCustomHtml('<mj-raw>{contentblock='.$block->getId().'}</mj-raw>');
        $this->em->persist($email);
        $this->em->flush();
    }
}
