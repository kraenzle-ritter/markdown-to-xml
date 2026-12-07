<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Options;

enum Mode
{
    /** CommonMark blocks: paragraphs, headings, lists, quotes. */
    case Markdown;

    /**
     * Line-oriented diplomatic transcription: every source line is a line of the
     * original (`<lb/>`), `## <id>` is a page break, `¶` starts a paragraph.
     * Inline Markdown and constructs still apply within the lines.
     */
    case Transcription;
}
