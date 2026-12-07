<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Transcription;

use KraenzleRitter\MarkdownToXml\Construct\LeafConstruct;
use KraenzleRitter\MarkdownToXml\Profile\Role;

/** The page-break marker written by the {@see Preprocessor}; `{id}` is the image id. */
final class PageBreak extends LeafConstruct
{
    public function __construct()
    {
        parent::__construct(
            Role::PAGE_BREAK,
            regex: Preprocessor::MARK_OPEN . '(?<id>[^' . Preprocessor::MARK_CLOSE . ']*)' . Preprocessor::MARK_CLOSE,
            priority: 250,
        );
    }
}
