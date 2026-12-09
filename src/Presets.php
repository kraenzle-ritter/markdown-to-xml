<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml;

use KraenzleRitter\MarkdownToXml\Construct\Constructs;
use KraenzleRitter\MarkdownToXml\Options\BlankLine;
use KraenzleRitter\MarkdownToXml\Options\Mode;
use KraenzleRitter\MarkdownToXml\Options\RawHtml;
use KraenzleRitter\MarkdownToXml\Options\SoftBreak;
use KraenzleRitter\MarkdownToXml\Profile\Profile;
use KraenzleRitter\MarkdownToXml\Profile\Role;

/**
 * Ready-made converters for the projects that use the package. Each returns a
 * new Converter; adjust with the profile and options it exposes if needed.
 */
final class Presets
{
    /**
     * Anton notes and descriptions in TEI: Markdown, a single line break is a
     * line break (`<lb/>`), known HTML tags mapped, no editorial conventions.
     *
     * @param  array<string, list<string>|true>|list<string>|null  $allowedElements  TEI passed through; null: {@see ANTON_TEI_INLINE}
     */
    public static function antonTei(?array $allowedElements = null): Converter
    {
        return new Converter(Profile::tei(), self::antonOptions($allowedElements ?? self::ANTON_TEI_INLINE));
    }

    /**
     * TEI that tenants write into notes (kae: `<date>`, `<ref>`), passed through
     * in TEI. In EAD the tags go and their content stays.
     */
    public const ANTON_TEI_INLINE = [
        'date' => ['when', 'from', 'to', 'notBefore', 'notAfter', 'type'],
        'ref' => ['target', 'type'],
        'persName' => ['ref', 'key', 'type'],
        'placeName' => ['ref', 'key', 'type'],
        'orgName' => ['ref', 'key', 'type'],
        'name' => ['ref', 'key', 'type'],
        'title' => ['level', 'ref', 'type'],
        'term' => ['ref', 'key', 'type'],
        'foreign' => ['xml:lang'],
    ];

    public static function antonEad2002(): Converter
    {
        return new Converter(Profile::ead2002(), self::antonOptions([]));
    }

    public static function antonEad3(): Converter
    {
        return new Converter(Profile::ead3(), self::antonOptions([]));
    }

    /**
     * LUB transcriptions (lub3 `lub:create-tei`): every line `<lb n/>`, `## id`
     * a numbered `<pb>`, an empty line or `¶` a new paragraph, `[…]` gap,
     * `[[x]]` unclear, `[x]` supplied, `{x}` deletion, `=` at line end joins
     * always (a split word before «und»). No Markdown links or emphasis.
     */
    public static function lub(): Converter
    {
        return new Converter(self::transcriptionProfile(), Options::make()
            ->withMode(Mode::Transcription)
            ->withBlankLine(BlankLine::Paragraph)
            ->withHyphenBreak(true)
            ->withJoinMark('=')
            ->withLineSeparator("\n")
            ->withRawHtml(RawHtml::Escape)
            ->withConstructs(Constructs::gap(), Constructs::unclearDoubleBrackets(), Constructs::supplied(), Constructs::deletionBraces()));
    }

    /**
     * St. Gallen Missiven (zero `create:tei`): like lub, but only `¶` starts a
     * paragraph, the first page break stands before it, Markdown links become
     * `<ref>`, TEI written inline (`<choice>`, `<ex>`, `<gap/>`) passes through,
     * the "Maschinelle Lesung" markers of the editor are dropped.
     */
    public static function sgMissiven(): Converter
    {
        return new Converter(self::transcriptionProfile(), Options::make()
            ->withMode(Mode::Transcription)
            ->withBlankLine(BlankLine::Ignore)
            ->withHyphenBreak(true)
            ->withHoistFirstPageBreak(true)
            ->withLineSeparator("\n")
            ->withInlineMarkdown(links: true, emphasis: false)
            ->withRawHtml(RawHtml::Pass)
            ->withComments(true, '/^\s*Maschinelle (Erst)?[Ll]esung/u'));
    }

    public static function transcriptionProfile(): Profile
    {
        return Profile::tei()->withRoles([
            Role::LINE_BREAK => 'lb[@n={n}]',
            'line_break.no_break' => 'lb[@break="no"][@n={n}]',
            Role::PAGE_BREAK => 'pb[@facs={id}][@n={n}]',
        ]);
    }

    /** @param array<string, list<string>|true>|list<string> $allowedElements */
    private static function antonOptions(array $allowedElements): Options
    {
        return Options::make()
            ->withSoftBreak(SoftBreak::LineBreak)
            ->withRawHtml(RawHtml::Map)
            ->withAllowedElements($allowedElements);
    }
}
