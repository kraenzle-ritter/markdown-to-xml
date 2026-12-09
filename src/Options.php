<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml;

use KraenzleRitter\MarkdownToXml\Construct\Construct;
use KraenzleRitter\MarkdownToXml\Options\BlankLine;
use KraenzleRitter\MarkdownToXml\Options\Mode;
use KraenzleRitter\MarkdownToXml\Options\RawHtml;
use KraenzleRitter\MarkdownToXml\Options\SoftBreak;
use KraenzleRitter\MarkdownToXml\Options\Unknown;
use League\CommonMark\Extension\ExtensionInterface;

/**
 * Immutable settings for a {@see Converter}. Every `with…()` returns a copy.
 */
final class Options
{
    public Mode $mode = Mode::Markdown;

    public SoftBreak $softBreak = SoftBreak::LineBreak;

    public RawHtml $rawHtml = RawHtml::Map;

    public Unknown $unknown = Unknown::Text;

    /**
     * Elements that pass through unchanged under {@see RawHtml::Map}, by exact
     * name, each with the attributes it may keep (`true`: all but `on…`).
     *
     * @var array<string, list<string>|true>
     */
    public array $allowedElements = [];

    /** @var list<Construct> */
    public array $constructs = [];

    /** @var list<ExtensionInterface> league/commonmark extensions (Markdown mode), e.g. tables */
    public array $extensions = [];

    /** Text put between top-level blocks, e.g. "\n" for readable output. */
    public string $blockSeparator = '';

    public bool $keepComments = true;

    /** Comments whose content matches this pattern are dropped. */
    public ?string $dropCommentsMatching = null;

    // Transcription mode

    public BlankLine $blankLine = BlankLine::Paragraph;

    /** A line ending in `-` joins the next one: the hyphen goes, the next `<lb/>` gets `@break="no"`. */
    public bool $hyphenBreak = true;

    /**
     * A line-end hyphen stays (and the line break is an ordinary one) when the
     * next line matches: «graf-» / «unnd herrschafften» is a suspended
     * compound, not a word split across lines. Null: always join.
     */
    public ?string $keepHyphenBefore = '/^\s*(und|unnd|vnd|oder|odder|noch|bis|sowie|u\.)\b/u';

    /**
     * A line ending in this mark always joins the next one, before «und» too:
     * the mark goes, the next `<lb/>` gets `@break="no"` («urkh=» / «und haben»
     * is the word «urkhund»). Null: no such mark.
     */
    public ?string $joinMark = null;

    /**
     * Text put before each `<lb/>` and `<pb/>` that does not start its parent,
     * e.g. "\n": one source line per output line, and words stay apart when
     * the text is read without the elements. Empty: none.
     */
    public string $lineSeparator = '';

    /** The first page break of the text stands before the first paragraph, not in it (sg-missiven). */
    public bool $hoistFirstPageBreak = false;

    public string $paragraphMark = '¶';

    public string $pageBreakPrefix = '##';

    /** Markdown links `[text](url)` within transcription lines. */
    public bool $inlineLinks = false;

    /** Markdown emphasis `*x*`, `**x**` within transcription lines. */
    public bool $inlineEmphasis = false;

    public static function make(): self
    {
        return new self();
    }

    public function withMode(Mode $mode): self
    {
        return $this->with('mode', $mode);
    }

    public function withSoftBreak(SoftBreak $softBreak): self
    {
        return $this->with('softBreak', $softBreak);
    }

    public function withRawHtml(RawHtml $rawHtml): self
    {
        return $this->with('rawHtml', $rawHtml);
    }

    public function withUnknown(Unknown $unknown): self
    {
        return $this->with('unknown', $unknown);
    }

    /** @param array<string, list<string>|true>|list<string> $elements */
    public function withAllowedElements(array $elements): self
    {
        $normalized = [];
        foreach ($elements as $key => $value) {
            if (is_int($key)) {
                $normalized[(string) $value] = true;
            } else {
                $normalized[$key] = $value;
            }
        }

        return $this->with('allowedElements', $normalized);
    }

    public function withConstructs(Construct ...$constructs): self
    {
        return $this->with('constructs', [...$this->constructs, ...$constructs]);
    }

    public function withExtensions(ExtensionInterface ...$extensions): self
    {
        return $this->with('extensions', [...$this->extensions, ...$extensions]);
    }

    public function withBlockSeparator(string $separator): self
    {
        return $this->with('blockSeparator', $separator);
    }

    public function withLineSeparator(string $separator): self
    {
        return $this->with('lineSeparator', $separator);
    }

    public function withComments(bool $keep, ?string $dropMatching = null): self
    {
        $copy = $this->with('keepComments', $keep);
        $copy->dropCommentsMatching = $dropMatching;

        return $copy;
    }

    public function withBlankLine(BlankLine $blankLine): self
    {
        return $this->with('blankLine', $blankLine);
    }

    public function withHyphenBreak(bool $hyphenBreak): self
    {
        return $this->with('hyphenBreak', $hyphenBreak);
    }

    public function withKeepHyphenBefore(?string $pattern): self
    {
        return $this->with('keepHyphenBefore', $pattern);
    }

    public function withJoinMark(?string $mark): self
    {
        return $this->with('joinMark', $mark === '' ? null : $mark);
    }

    public function withHoistFirstPageBreak(bool $hoist): self
    {
        return $this->with('hoistFirstPageBreak', $hoist);
    }

    public function withInlineMarkdown(bool $links, bool $emphasis): self
    {
        $copy = $this->with('inlineLinks', $links);
        $copy->inlineEmphasis = $emphasis;

        return $copy;
    }

    private function with(string $property, mixed $value): self
    {
        $copy = clone $this;
        $copy->{$property} = $value;

        return $copy;
    }
}
