<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Unit;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlockRepository;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContentBlockModelTest extends TestCase
{
    public function testACopyBlockHasNoEmailsThatWouldLoseItsContent(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('findEmailsUsingBlock');

        $this->assertSame([], $this->model($repository)->emailsUsingLinkedBlock($this->block(false, 4)));
    }

    public function testAnUnsavedLinkedBlockHasNoEmails(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('findEmailsUsingBlock');

        $this->assertSame([], $this->model($repository)->emailsUsingLinkedBlock($this->block(true, null)));
    }

    public function testASavedLinkedBlockAsksWhichEmailsUseIt(): void
    {
        $emails     = [$this->email(9, 'November news')];
        $repository = $this->repository();
        $repository->expects($this->once())->method('findEmailsUsingBlock')->with(4)->willReturn($emails);

        $this->assertSame($emails, $this->model($repository)->emailsUsingLinkedBlock($this->block(true, 4)));
    }

    public function testDeleteEntityLeavesALinkedBlockThatEmailsUse(): void
    {
        $repository = $this->repository();
        $repository->method('findEmailsUsingBlock')->willReturn([$this->email(9, 'November news')]);
        $repository->expects($this->never())->method('deleteEntity');

        $this->model($repository)->deleteEntity($this->block(true, 4));
    }

    public function testDeleteEntityRemovesALinkedBlockThatNoEmailUses(): void
    {
        $block      = $this->block(true, 4);
        $repository = $this->repository();
        $repository->method('findEmailsUsingBlock')->willReturn([]);
        $repository->expects($this->once())->method('deleteEntity')->with($block);

        $this->model($repository)->deleteEntity($block);
    }

    public function testDeleteEntitiesSkipsLinkedBlocksThatEmailsUse(): void
    {
        $used = $this->block(true, 5);
        $free = $this->block(true, 6);
        $copy = $this->block(false, 7);

        $repository = $this->repository();
        $repository->method('find')->willReturnCallback(static fn (int $id): ?ContentBlock => match ($id) {
            5       => $used,
            6       => $free,
            7       => $copy,
            default => null,
        });
        $repository->method('findEmailsUsingBlock')->willReturnCallback(
            fn (int $id): array => 5 === $id ? [$this->email(9, 'November news')] : []
        );

        $deletedIds = [];
        $repository->expects($this->exactly(2))->method('deleteEntity')->willReturnCallback(
            function (ContentBlock $entity, bool $flush) use (&$deletedIds): void {
                $this->assertFalse($flush);
                $deletedIds[] = $entity->getId();
            }
        );

        $deleted = $this->model($repository, true)->deleteEntities([5, 6, 7, 99]);

        $this->assertSame([6, 7], $deletedIds);
        $this->assertSame(
            [6, 7],
            array_values(array_map(static fn (ContentBlock $block): ?int => $block->getId(), $deleted))
        );
    }

    private function model(ContentBlockRepository&MockObject $repository, bool $flush = false): ContentBlockModel
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(ContentBlock::class)->willReturn($repository);
        if ($flush) {
            $entityManager->expects($this->once())->method('flush');
        }

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('hasListeners')->willReturn(false);

        return new ContentBlockModel(
            $entityManager,
            $this->createMock(CorePermissions::class),
            $dispatcher,
            $this->createMock(UrlGeneratorInterface::class),
            $this->createMock(TranslatorInterface::class),
            $this->createMock(UserHelper::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(CoreParametersHelper::class),
        );
    }

    private function repository(): ContentBlockRepository&MockObject
    {
        return $this->createMock(ContentBlockRepository::class);
    }

    private function block(bool $linked, ?int $id): ContentBlock
    {
        $block = new ContentBlock();
        $block->setName('Footer');
        $block->setLinked($linked);
        if (null !== $id) {
            (new \ReflectionProperty(ContentBlock::class, 'id'))->setValue($block, $id);
        }

        return $block;
    }

    /**
     * @return array{id: int, name: string, published: bool, type: string}
     */
    private function email(int $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'published' => true, 'type' => 'template'];
    }
}
