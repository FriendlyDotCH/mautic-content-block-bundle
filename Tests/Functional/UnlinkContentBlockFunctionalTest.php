<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;

final class UnlinkContentBlockFunctionalTest extends MauticMysqlTestCase
{
    public function testAUsedLinkedBlockCannotBeSavedAsACopy(): void
    {
        $block = $this->block('Used footer');
        $email = new Email();
        $email->setName('November news');
        $email->setSubject('November news');
        $email->setEmailType('template');
        $email->setCustomHtml('<mj-raw>{contentblock='.$block->getId().'}</mj-raw>');
        $this->em->persist($email);
        $this->em->flush();

        $this->submitLinked($block, '0');

        $this->assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('November news (#'.$email->getId().')', $page);
        $this->assertStringContainsString('Turning the link off would remove that content', $page);

        $this->em->clear();
        $stored = $this->em->find(ContentBlock::class, $block->getId());
        $this->assertInstanceOf(ContentBlock::class, $stored);
        $this->assertTrue($stored->isLinked());
    }

    public function testAnUnusedLinkedBlockCanBeSavedAsACopy(): void
    {
        $block = $this->block('Unused footer');

        $this->submitLinked($block, '0');

        $this->em->clear();
        $stored = $this->em->find(ContentBlock::class, $block->getId());
        $this->assertInstanceOf(ContentBlock::class, $stored);
        $this->assertFalse($stored->isLinked());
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

    private function submitLinked(ContentBlock $block, string $linked): void
    {
        $crawler = $this->client->request('GET', '/s/content-blocks/edit/'.$block->getId());
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('content_block[buttons][save]')->form();
        $form['content_block[linked]']->select($linked);
        $this->client->submit($form);
    }
}
