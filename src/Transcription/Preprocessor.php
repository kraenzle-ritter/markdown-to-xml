<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Transcription;

use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\BlankLine;

/**
 * Rewrites a line-oriented transcription so the paragraph parser can read it:
 * page-break lines become a marker the {@see PageBreak} construct picks up,
 * `¶` becomes an empty line, empty lines are kept or dropped, comments are
 * closed, trailing whitespace goes (a transcription line has no hard breaks).
 */
final class Preprocessor
{
    public const MARK_OPEN = "\u{E000}";

    public const MARK_CLOSE = "\u{E001}";

    public function __construct(private readonly Options $options)
    {
    }

    public function __invoke(string $text): string
    {
        $out = [];

        foreach (explode("\n", $text) as $line) {
            $line = rtrim($line, " \t");
            $trimmed = trim($line);

            if ($this->options->pageBreakPrefix !== '' && str_starts_with($trimmed, $this->options->pageBreakPrefix)) {
                $id = trim(ltrim(substr($trimmed, strlen($this->options->pageBreakPrefix)), '#'));
                $out[] = self::MARK_OPEN . $id . self::MARK_CLOSE;

                continue;
            }

            if ($trimmed === $this->options->paragraphMark) {
                $out[] = '';

                continue;
            }

            if ($trimmed === '') {
                if ($this->options->blankLine === BlankLine::Paragraph) {
                    $out[] = '';
                }

                continue;
            }

            if (str_starts_with($trimmed, '<!--') && ! str_contains($trimmed, '-->')) {
                $line = rtrim($line, '- ') . ' -->';
            }

            $out[] = $line;
        }

        return implode("\n", $out);
    }
}
