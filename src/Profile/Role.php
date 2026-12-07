<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Profile;

/**
 * The names a profile maps to elements. A role may have a more specific
 * variant after a dot (`heading.1`, `list.ordered`); the profile is asked for
 * the variant first, then for the role.
 */
final class Role
{
    // Blocks
    public const PARAGRAPH = 'paragraph';

    public const HEADING = 'heading';

    public const LIST = 'list';

    public const ITEM = 'item';

    public const BLOCKQUOTE = 'blockquote';

    public const CODE_BLOCK = 'code_block';

    public const THEMATIC_BREAK = 'thematic_break';

    public const TABLE = 'table';

    public const TABLE_ROW = 'table_row';

    public const TABLE_CELL = 'table_cell';

    // Inlines
    public const EMPHASIS = 'emphasis';

    public const STRONG = 'strong';

    public const UNDERLINE = 'underline';

    public const STRIKETHROUGH = 'strikethrough';

    public const SUPERSCRIPT = 'superscript';

    public const SUBSCRIPT = 'subscript';

    public const CODE = 'code';

    public const LINK = 'link';

    public const IMAGE = 'image';

    public const LINE_BREAK = 'line_break';

    public const PAGE_BREAK = 'page_break';

    // Fallbacks for Unknown::Element
    public const FALLBACK_BLOCK = 'fallback.block';

    public const FALLBACK_INLINE = 'fallback.inline';

    /** Roles whose element stands alone in block context. */
    public const BLOCKS = [
        self::PARAGRAPH, self::HEADING, self::LIST, self::ITEM, self::BLOCKQUOTE,
        self::CODE_BLOCK, self::THEMATIC_BREAK, self::TABLE, self::TABLE_ROW, self::TABLE_CELL,
    ];

    /** Roles that never have content. */
    public const EMPTY = [self::LINE_BREAK, self::PAGE_BREAK, self::THEMATIC_BREAK, self::IMAGE];

    public static function base(string $role): string
    {
        return explode('.', $role, 2)[0];
    }

    public static function isBlock(string $role): bool
    {
        return in_array(self::base($role), self::BLOCKS, true);
    }
}
