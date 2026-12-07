<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Model;

use Mautic\CategoryBundle\Entity\Category;
use Mautic\CategoryBundle\Model\CategoryModel;
use Mautic\CoreBundle\Model\FormModel;
use MauticPlugin\MauticContentBlockBundle\ContentBlockEvents;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlockRepository;
use MauticPlugin\MauticContentBlockBundle\Event\ContentBlockEvent;
use MauticPlugin\MauticContentBlockBundle\Form\Type\ContentBlockType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Contracts\EventDispatcher\Event;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @extends FormModel<ContentBlock>
 */
class ContentBlockModel extends FormModel
{
    public const CATEGORY_BUNDLE = 'content_block';

    private ?CategoryModel $categoryModel = null;

    #[Required]
    public function setCategoryModel(
        CategoryModel $categoryModel
    ): void {
        $this->categoryModel = $categoryModel;
    }

    public function getEntity(mixed $id = null): ?ContentBlock
    {
        if (null === $id) {
            return new ContentBlock();
        }

        return $this->getRepository()->find($id);
    }

    /**
     * Resolve the default "General" category for content blocks, or null if absent.
     */
    public function getDefaultCategory(): ?Category
    {
        $category = $this->categoryModel?->getRepository()->findOneBy([
            'bundle' => self::CATEGORY_BUNDLE,
            'alias'  => 'general',
        ]);

        return $category instanceof Category ? $category : null;
    }

    /**
     * @param ContentBlock $entity
     */
    public function saveEntity($entity, $unlock = true): void
    {
        if ($entity instanceof ContentBlock && null === $entity->getCategory()) {
            $entity->setCategory($this->getDefaultCategory());
        }

        // FormModel only fills dateModified while it is empty, so after the first save it would
        // never move again. Core controllers (Asset, Page, Campaign) bump it themselves; do the
        // same here so both the block form and the builder's save path get it.
        if ($entity instanceof ContentBlock && !$this->isNewEntity($entity) && [] !== $entity->getChanges()) {
            $entity->setDateModified(new \DateTime());
        }

        parent::saveEntity($entity, $unlock);
    }

    /**
     * Emails that would lose this block's content if it were deleted. Copy blocks have none:
     * their MJML already lives in the email.
     *
     * @return array<int, array{id: int, name: string, published: bool, type: string}>
     */
    public function emailsUsingLinkedBlock(ContentBlock $block): array
    {
        if (!$block->isLinked()) {
            return [];
        }

        $blockId = $block->getId();
        if (!is_int($blockId)) {
            return [];
        }

        return $this->getRepository()->findEmailsUsingBlock($blockId);
    }

    public function deleteEntity($entity): void
    {
        if ($entity instanceof ContentBlock && [] !== $this->emailsUsingLinkedBlock($entity)) {
            return;
        }

        parent::deleteEntity($entity);
    }

    public function deleteEntities($ids): array
    {
        $deletable = [];
        foreach ($ids as $id) {
            $entity = $this->getEntity($id);
            if ($entity instanceof ContentBlock && [] !== $this->emailsUsingLinkedBlock($entity)) {
                continue;
            }

            $deletable[] = $id;
        }

        return parent::deleteEntities($deletable);
    }

    public function getRepository(): ContentBlockRepository
    {
        /** @var ContentBlockRepository */
        return $this->em->getRepository(ContentBlock::class);
    }

    public function getPermissionBase(): string
    {
        return 'contentBlock:blocks';
    }

    /**
     * @param ContentBlock $entity
     * @param array<mixed> $options
     */
    public function createForm($entity, FormFactoryInterface $formFactory, $action = null, $options = []): FormInterface
    {
        if (!$entity instanceof ContentBlock) {
            throw new MethodNotAllowedHttpException(['ContentBlock']);
        }

        if (!empty($action)) {
            $options['action'] = $action;
        }

        return $formFactory->create(ContentBlockType::class, $entity, $options);
    }

    protected function dispatchEvent($action, &$entity, $isNew = false, ?Event $event = null): ?Event
    {
        if (!$entity instanceof ContentBlock) {
            throw new MethodNotAllowedHttpException(['ContentBlock']);
        }

        $name = match ($action) {
            'pre_save'    => ContentBlockEvents::CONTENT_BLOCK_PRE_SAVE,
            'post_save'   => ContentBlockEvents::CONTENT_BLOCK_POST_SAVE,
            'pre_delete'  => ContentBlockEvents::CONTENT_BLOCK_PRE_DELETE,
            'post_delete' => ContentBlockEvents::CONTENT_BLOCK_POST_DELETE,
            default       => null,
        };

        if (null === $name || !$this->dispatcher->hasListeners($name)) {
            return null;
        }

        if (!$event instanceof Event) {
            $event = new ContentBlockEvent($entity, $isNew);
            $event->setEntityManager($this->em);
        }

        $this->dispatcher->dispatch($event, $name);

        return $event;
    }
}
