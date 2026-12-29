<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Enum;

/**
 * The markup of a content block. It decides which GrapesJS builder offers the block:
 * MJML in the MJML email builder, HTML in the landing page builder.
 */
enum BlockType: string
{
    case MJML = 'mjml';
    case HTML = 'html';

    /**
     * Version_2_7_0 classifies existing blocks with the same rule in SQL.
     */
    public static function fromContent(string $content): self
    {
        return false !== stripos($content, '<mj-') ? self::MJML : self::HTML;
    }
}
