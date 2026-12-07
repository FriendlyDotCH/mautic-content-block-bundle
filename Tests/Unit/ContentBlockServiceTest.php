<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Unit;

use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Exception\AjaxException;
use MauticPlugin\MauticContentBlockBundle\Exception\ApiErrors;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use MauticPlugin\MauticContentBlockBundle\Service\ContentBlockService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContentBlockServiceTest extends TestCase
{
    public function testDeleteBlockReportsAMissingBlock(): void
    {
        $model = $this->model();
        $model->method('getEntity')->with(4)->willReturn(null);
        $model->expects($this->never())->method('deleteEntity');

        $this->assertFalse($this->service($model)->deleteBlock(4));
    }

    public function testDeleteBlockRefusesALinkedBlockThatEmailsUse(): void
    {
        $block = new ContentBlock();
        $block->setName('Used footer');

        $model = $this->model();
        $model->method('getEntity')->with(4)->willReturn($block);
        $model->method('emailsUsingLinkedBlock')->with($block)->willReturn([
            ['id' => 9, 'name' => 'November news', 'published' => true, 'type' => 'template'],
        ]);
        $model->expects($this->never())->method('deleteEntity');

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects($this->once())->method('trans')->with(
            'mautic.contentblock.delete.in_use',
            ['%name%' => 'Used footer', '%count%' => 1, '%emails%' => 'November news (#9)']
        )->willReturn('Used footer is still used by November news (#9)');

        try {
            $this->service($model, $translator)->deleteBlock(4);
            $this->fail('An in-use linked block must not be deleted.');
        } catch (AjaxException $exception) {
            $this->assertSame(ApiErrors::CONTENT_BLOCK_IN_USE, $exception->getErrorCode());
            $this->assertSame('Used footer is still used by November news (#9)', $exception->getDescription());
        }
    }

    public function testDeleteBlockRemovesABlockThatNoEmailUses(): void
    {
        $block = new ContentBlock();
        $model = $this->model();
        $model->method('getEntity')->with(4)->willReturn($block);
        $model->method('emailsUsingLinkedBlock')->with($block)->willReturn([]);
        $model->expects($this->once())->method('deleteEntity')->with($block);

        $this->assertTrue($this->service($model)->deleteBlock(4));
    }

    private function service(ContentBlockModel&MockObject $model, ?TranslatorInterface $translator = null): ContentBlockService
    {
        return new ContentBlockService($model, $translator ?? $this->createMock(TranslatorInterface::class));
    }

    private function model(): ContentBlockModel&MockObject
    {
        return $this->createMock(ContentBlockModel::class);
    }
}
