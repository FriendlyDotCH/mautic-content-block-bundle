<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\DTO;

use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;

class ContentBlockDto implements SerializableDtoInterface
{
    private int $id;

    private string $name;

    private BlockType $blockType = BlockType::MJML;

    private ?string $icon = null;

    private ?string $category = null;

    private string $htmlContent;

    private ?string $thumbnail = null;

    private bool $linked = false;

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getBlockType(): BlockType
    {
        return $this->blockType;
    }

    public function setBlockType(BlockType $blockType): self
    {
        $this->blockType = $blockType;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function setIcon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getHtmlContent(): string
    {
        return $this->htmlContent;
    }

    public function setHtmlContent(string $htmlContent): self
    {
        $this->htmlContent = $htmlContent;

        return $this;
    }

    public function getThumbnail(): ?string
    {
        return $this->thumbnail;
    }

    public function setThumbnail(?string $thumbnail): self
    {
        $this->thumbnail = $thumbnail;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'blockType'   => $this->blockType->value,
            'icon'        => $this->icon,
            'category'    => $this->category,
            'htmlContent' => $this->htmlContent,
            'thumbnail'   => $this->thumbnail,
            'linked'      => $this->linked,
        ];
    }

    public function isLinked(): bool
    {
        return $this->linked;
    }

    public function setLinked(bool $linked): self
    {
        $this->linked = $linked;

        return $this;
    }
}
