<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlockRepository;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;

final class ContentBlockUsageFunctionalTest extends MauticMysqlTestCase
{
    public function testALongerTokenDoesNotCountAsUseOfTheShorterBlock(): void
    {
        $block   = $this->block();
        $blockId = $block->getId();
        $this->assertIsInt($blockId);

        $longer = $this->email('Longer token', '{contentblock='.$blockId.'9}');
        $exact  = $this->email('Exact token', '{contentblock='.$blockId.'}');

        $using = $this->repository()->findEmailsUsingBlock($blockId);

        $this->assertSame([$exact->getId()], array_column($using, 'id'));
        $this->assertNotContains($longer->getId(), array_column($using, 'id'));
    }

    private function block(): ContentBlock
    {
        $block = new ContentBlock();
        $block->setName('Usage block');
        $block->setHtmlContent('<mj-section><mj-column><mj-text>Footer</mj-text></mj-column></mj-section>');
        $block->setLinked(true);
        $block->setCompiledHtml('<p>Footer</p>');
        $block->setIsPublished(true);

        $model = self::getContainer()->get(ContentBlockModel::class);
        $this->assertInstanceOf(ContentBlockModel::class, $model);
        $model->saveEntity($block);

        return $block;
    }

    private function email(string $name, string $html): Email
    {
        $email = new Email();
        $email->setName($name);
        $email->setSubject($name);
        $email->setEmailType('template');
        $email->setCustomHtml($html);
        $this->em->persist($email);
        $this->em->flush();

        return $email;
    }

    private function repository(): ContentBlockRepository
    {
        $repository = $this->em->getRepository(ContentBlock::class);
        $this->assertInstanceOf(ContentBlockRepository::class, $repository);

        return $repository;
    }
}
