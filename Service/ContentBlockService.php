<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Service;

use MauticPlugin\MauticContentBlockBundle\DTO\AddBlockRequest;
use MauticPlugin\MauticContentBlockBundle\DTO\ContentBlockDto;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use MauticPlugin\MauticContentBlockBundle\Exception\AjaxException;
use MauticPlugin\MauticContentBlockBundle\Exception\ApiErrors;
use MauticPlugin\MauticContentBlockBundle\Model\ContentBlockModel;
use Symfony\Contracts\Translation\TranslatorInterface;

class ContentBlockService
{
    public function __construct(
        private readonly ContentBlockModel $contentBlockModel,
        private readonly TranslatorInterface $translator,
    ) {
    }

    private function convertEntityToDto(ContentBlock $entity): ContentBlockDto
    {
        $dto = new ContentBlockDto();
        $dto->setId($entity->getId());
        $dto->setName($entity->getName());
        $dto->setBlockType($entity->getBlockType());
        $dto->setIcon($entity->getIcon());
        $dto->setCategory($entity->getCategory()?->getTitle());
        $dto->setHtmlContent($entity->getHtmlContent());
        $dto->setThumbnail($entity->getThumbnail());
        $dto->setLinked($entity->isLinked());

        return $dto;
    }

    /**
     * @param array{start: int, limit: int, isPublished: bool, blockType: BlockType} $args
     *
     * @return ContentBlockDto[]
     */
    public function getBlocks(array $args = [
        'start'       => 0,
        'limit'       => 100,
        'isPublished' => true,
        'blockType'   => BlockType::MJML,
    ]): array
    {
        $data = [];

        $entities = $this->contentBlockModel->getEntities([
            'limit'  => $args['limit'],
            'start'  => $args['start'],
            'filter' => [
                'force' => [
                    [
                        'column' => 'cb.isPublished',
                        'expr'   => 'eq',
                        'value'  => $args['isPublished'],
                    ],
                    [
                        'column' => 'cb.blockType',
                        'expr'   => 'eq',
                        'value'  => $args['blockType']->value,
                    ],
                ],
            ],
        ]);

        foreach ($entities as $entity) {
            $data[] = $this->convertEntityToDto($entity);
        }

        return $data;
    }

    public function addBlock(AddBlockRequest $dto): ContentBlockDto
    {
        $entity = $this->contentBlockModel->getEntity();
        $entity->setName($dto->getName());
        $entity->setBlockType($dto->getBlockType());
        $entity->setHtmlContent($dto->getHtmlContent());
        $entity->setIcon($dto->getIcon());
        $entity->setThumbnail(null);
        $entity->setIsPublished(true);
        $entity->setLinked($dto->isLinked());
        $entity->setCompiledHtml($dto->isLinked() ? $dto->getCompiledHtml() : null);
        $entity->setTheme($dto->getTheme());
        // Category is defaulted to General by ContentBlockModel::saveEntity().

        $this->contentBlockModel->saveEntity($entity);

        return $this->convertEntityToDto($entity);
    }

    public function findBlock(int $id): ?ContentBlock
    {
        return $this->contentBlockModel->getEntity($id);
    }

    public function updateBlock(int $id, AddBlockRequest $dto): ?ContentBlockDto
    {
        $entity = $this->contentBlockModel->getEntity($id);
        if (null === $entity) {
            return null;
        }

        $entity->setName($dto->getName());
        $entity->setHtmlContent($dto->getHtmlContent());
        $entity->setIcon($dto->getIcon());

        $this->contentBlockModel->saveEntity($entity);

        return $this->convertEntityToDto($entity);
    }

    public function deleteBlock(int $id): bool
    {
        $entity = $this->contentBlockModel->getEntity($id);
        if (null === $entity) {
            return false;
        }

        $emails = $this->contentBlockModel->emailsUsingLinkedBlock($entity);
        if ([] !== $emails) {
            $names = array_map(static fn (array $email): string => $email['name'].' (#'.$email['id'].')', $emails);
            throw new AjaxException(
                ApiErrors::CONTENT_BLOCK_IN_USE,
                $this->translator->trans('mautic.contentblock.delete.in_use', [
                    '%name%'   => $entity->getName(),
                    '%count%'  => count($emails),
                    '%emails%' => implode(', ', $names),
                ])
            );
        }

        $this->contentBlockModel->deleteEntity($entity);

        return true;
    }
}
