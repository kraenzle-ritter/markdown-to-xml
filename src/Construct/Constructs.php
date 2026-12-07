<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Construct;

/**
 * The constructs that come with the package. None is enabled by default.
 *
 * Priorities decide which parser gets a character first: the gap literal
 * before `[[`, `[[` before `[`, and all of them before the Markdown link
 * parser (20). A `[` that opens a Markdown link is left to the link parser.
 */
final class Constructs
{
    /** `[…]` or `[...]` → gap (lub) */
    public static function gap(): LeafConstruct
    {
        return new LeafConstruct('gap', ['[…]', '[...]'], priority: 130);
    }

    /** `[[x]]` → unclear (lub) */
    public static function unclearDoubleBrackets(): PairedConstruct
    {
        return new PairedConstruct('unclear', '[[', ']]', priority: 120);
    }

    /** `{x}` → unclear (markdown-to-tei) */
    public static function unclearBraces(): PairedConstruct
    {
        return new PairedConstruct('unclear', '{', '}', priority: 100);
    }

    /**
     * `[x]` → supplied (lub, markdown-to-tei). Not when `(` or `[` follows (a
     * Markdown link) or when `x` is a defined reference label. (Reference
     * definitions `[x]: url` are taken out before inline parsing.)
     */
    public static function supplied(): PairedConstruct
    {
        return new PairedConstruct('supplied', '[', ']', priority: 110, notFollowedBy: '/^[(\[]/', notAReference: true);
    }

    /** `{x}` → deletion (lub) */
    public static function deletionBraces(): PairedConstruct
    {
        return new PairedConstruct('deletion', '{', '}', priority: 100);
    }

    /** `((x))` → editorial note (markdown-to-tei) */
    public static function editorialNote(): PairedConstruct
    {
        return new PairedConstruct('editorial_note', '((', '))', priority: 100);
    }

    /** `--x--` → deletion (markdown-to-tei). Flanking: `1914--1918` is not a deletion. */
    public static function deletion(): PairedConstruct
    {
        return new PairedConstruct('deletion', '--', '--', priority: 100, flanking: true, multiline: false);
    }

    /** `++x++` → addition (markdown-to-tei) */
    public static function addition(): PairedConstruct
    {
        return new PairedConstruct('addition', '++', '++', priority: 100, flanking: true, multiline: false);
    }

    /** All five editorial conventions of markdown-to-tei 1.x. */
    public static function markdownToTeiConventions(): array
    {
        return [self::supplied(), self::unclearBraces(), self::editorialNote(), self::deletion(), self::addition()];
    }
}
