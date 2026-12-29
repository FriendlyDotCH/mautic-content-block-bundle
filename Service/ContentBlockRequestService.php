<?php

namespace MauticPlugin\MauticContentBlockBundle\Service;

use Mautic\CoreBundle\Helper\InputHelper;
use MauticPlugin\MauticContentBlockBundle\DTO\AddBlockRequest;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlockRepository;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use MauticPlugin\MauticContentBlockBundle\Exception\AjaxException;
use MauticPlugin\MauticContentBlockBundle\Exception\ApiErrors;
use Symfony\Contracts\Translation\TranslatorInterface;

class ContentBlockRequestService
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ContentBlockRepository $contentBlockRepository,
        private readonly ThemeMjmlProvider $themeMjmlProvider,
    ) {
    }

    public function parseAddBlockPayload(string $payload): AddBlockRequest
    {
        $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        $data        = is_array($data) ? $data : [];
        $text        = static fn (string $key): string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
        $name        = trim(InputHelper::string($text('name')));
        $htmlContent = trim($text('htmlContent'));
        $iconRaw     = $text('icon');
        $icon        = mb_substr(strip_tags($iconRaw), 0, 20) ?: null;

        // Builder scripts cached from before 7.2 send no type and only know MJML.
        $blockType = array_key_exists('blockType', $data) ? BlockType::tryFrom($text('blockType')) : BlockType::MJML;
        if (null === $blockType) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.type_invalid'));
        }

        // Only "Save as Block" in the builder sends these; edits from the builder never do,
        // so they are applied on create only (see ContentBlockService::addBlock()).
        $linked       = true === ($data['linked'] ?? false);
        $compiledHtml = trim($text('compiledHtml')) ?: null;
        $theme        = $text('theme');
        $theme        = array_key_exists($theme, $this->themeMjmlProvider->getEmailThemeChoices()) ? $theme : null;

        $addBlockRequest = (new AddBlockRequest())
                ->setName($name)
                ->setHtmlContent($htmlContent)
                ->setIcon($icon)
                ->setBlockType($blockType)
                ->setLinked($linked)
                ->setCompiledHtml($linked ? $compiledHtml : null)
                ->setTheme($theme);

        return $addBlockRequest;
    }

    /**
     * The type of an existing block never changes, so on update it comes from the stored block.
     */
    public function validateAddBlockPayload(AddBlockRequest $dto, ?ContentBlock $existing = null): void
    {
        $blockType = $existing?->getBlockType() ?? $dto->getBlockType();
        $linked    = $existing?->isLinked() ?? $dto->isLinked();

        if (empty($dto->getName()) || strlen($dto->getName()) > 100) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.name_required'));
        }

        if ($this->contentBlockRepository->nameExists($dto->getName(), $blockType, $existing?->getId())) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.name_not_unique'));
        }

        if (empty($dto->getHtmlContent()) || mb_strlen($dto->getHtmlContent()) > ContentBlock::CONTENT_MAX_LENGTH) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.html_required'));
        }

        if ($linked && BlockType::HTML === $blockType) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.html_not_linked', [], 'validators'));
        }

        // Same exception for linked blocks as in ContentBlock::loadValidatorMetadata().
        if (!$linked && $blockType !== BlockType::fromContent($dto->getHtmlContent())) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.content_not_'.$blockType->value, [], 'validators'));
        }

        // A linked block is injected at send time, where there is no MJML compiler.
        if ($dto->isLinked() && null === $dto->getCompiledHtml()) {
            throw new AjaxException(ApiErrors::CONTENT_BLOCK_VALIDATION_ERROR, $this->translator->trans('mautic.contentblock.validation.compiled_required'));
        }
    }
}
