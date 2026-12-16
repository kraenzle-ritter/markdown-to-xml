<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Render;

use Closure;
use DOMDocument;
use DOMDocumentFragment;
use DOMElement;
use DOMNode;
use DOMText;
use KraenzleRitter\MarkdownToXml\Node\ConstructNode;
use KraenzleRitter\MarkdownToXml\Node\MarkerNode;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\Mode;
use KraenzleRitter\MarkdownToXml\Options\RawHtml;
use KraenzleRitter\MarkdownToXml\Options\SoftBreak;
use KraenzleRitter\MarkdownToXml\Options\Unknown;
use KraenzleRitter\MarkdownToXml\Profile\ElementSpec;
use KraenzleRitter\MarkdownToXml\Profile\Profile;
use KraenzleRitter\MarkdownToXml\Profile\Role;
use KraenzleRitter\MarkdownToXml\Warnings;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\Strikethrough\Strikethrough;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableCell;
use League\CommonMark\Extension\Table\TableRow;
use League\CommonMark\Extension\Table\TableSection;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Util\RegexHelper;

/**
 * Walks the league/commonmark tree once and builds DOM nodes. All text goes
 * through DOM, so the result is always well-formed and escaped once.
 *
 * Also the context handed to Closure mappings: {@see createElement()},
 * {@see document()}, {@see warn()}.
 */
final class DomRenderer
{
    /** Tags, comments, processing instructions, declarations, CDATA. */
    public const TOKEN = '/(<!--.*?-->|<\?.*?\?>|<!\[CDATA\[.*?\]\]>|<![A-Za-z][^>]*>|<\/?[A-Za-z][\w:.-]*(?:\s+[A-Za-z_:][\w:.-]*(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*\/?>)/s';

    /** HTML tag => role; null: no element, content kept. */
    private const HTML_ROLES = [
        'b' => Role::STRONG, 'strong' => Role::STRONG,
        'i' => Role::EMPHASIS, 'em' => Role::EMPHASIS, 'cite' => Role::EMPHASIS,
        'u' => Role::UNDERLINE, 'ins' => Role::UNDERLINE,
        's' => Role::STRIKETHROUGH, 'strike' => Role::STRIKETHROUGH, 'del' => Role::STRIKETHROUGH,
        'sup' => Role::SUPERSCRIPT, 'sub' => Role::SUBSCRIPT,
        'code' => Role::CODE, 'kbd' => Role::CODE, 'tt' => Role::CODE,
        'a' => Role::LINK, 'img' => Role::IMAGE, 'br' => Role::LINE_BREAK,
        'p' => Role::PARAGRAPH, 'ul' => 'list.bullet', 'ol' => 'list.ordered', 'li' => Role::ITEM,
        'blockquote' => Role::BLOCKQUOTE, 'pre' => Role::CODE_BLOCK, 'hr' => Role::THEMATIC_BREAK,
        'h1' => 'heading.1', 'h2' => 'heading.2', 'h3' => 'heading.3', 'h4' => 'heading.4', 'h5' => 'heading.5', 'h6' => 'heading.6',
        'table' => Role::TABLE, 'tr' => Role::TABLE_ROW, 'td' => Role::TABLE_CELL, 'th' => 'table_cell.header',
        'span' => null, 'div' => null, 'small' => null, 'big' => null, 'font' => null, 'center' => null,
        'section' => null, 'article' => null, 'thead' => null, 'tbody' => null, 'tfoot' => null, 'abbr' => null,
    ];

    /** Raw elements dropped together with their content. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript'];

    private const VOID = ['br', 'hr', 'img', 'wbr', 'input', 'meta', 'link', 'col', 'area', 'source'];

    private DOMDocument $dom;

    /** @var array<string, int> */
    private array $counters = [];

    // Transcription line state
    private bool $pendingLine = false;

    private bool $breakNo = false;

    private ?DOMText $lastText = null;

    private bool $hoisted = false;

    /**
     * Elements created for lists, tables and rows. SplObjectStorage, not
     * WeakMap: it holds the PHP wrappers, and only a held wrapper is the one
     * DOM hands back for the same node later.
     *
     * @var \SplObjectStorage<DOMElement, true>
     */
    private \SplObjectStorage $structural;

    /** @var \SplObjectStorage<DOMElement, true> elements created for block roles */
    private \SplObjectStorage $blocks;

    public function __construct(
        private readonly Profile $profile,
        private readonly Options $options,
        private readonly Warnings $warnings,
    ) {
    }

    public function render(Document $document, DOMDocument $dom): DOMDocumentFragment
    {
        $this->dom = $dom;
        $this->counters = [];
        $this->pendingLine = false;
        $this->breakNo = false;
        $this->lastText = null;
        $this->hoisted = false;
        $this->structural = new \SplObjectStorage();
        $this->blocks = new \SplObjectStorage();

        $fragment = $dom->createDocumentFragment();

        foreach ($document->children() as $block) {
            $before = $fragment->childNodes->length;
            if ($before > 0 && $this->options->blockSeparator !== '') {
                $separator = $dom->createTextNode($this->options->blockSeparator);
                $fragment->appendChild($separator);
                $this->renderBlock($block, $fragment);
                if ($fragment->childNodes->length === $before + 1) {
                    $fragment->removeChild($separator);
                }

                continue;
            }
            $this->renderBlock($block, $fragment);
        }

        return $fragment;
    }

    // Context for Closure mappings

    public function document(): DOMDocument
    {
        return $this->dom;
    }

    public function profile(): Profile
    {
        return $this->profile;
    }

    public function warn(string $message): void
    {
        $this->warnings->add($message);
    }

    /**
     * An element from a spec (`ref[@target={url}]`) in the profile's namespace.
     *
     * @param  array<string, string|int|null>  $vars
     */
    public function createElement(string|ElementSpec $spec, array $vars = []): DOMElement
    {
        $spec = is_string($spec) ? ElementSpec::parse($spec) : $spec;

        if ($spec->needsCounter()) {
            $this->counters[$spec->name] = ($this->counters[$spec->name] ?? 0) + 1;
            $vars['n'] = $this->counters[$spec->name];
        }

        $element = $this->newElement($spec->name);
        foreach ($spec->resolveAttributes($vars) as $name => $value) {
            $this->setAttribute($element, $name, $value);
        }

        return $element;
    }

    // Blocks

    private function renderBlock(Node $node, DOMNode $parent): void
    {
        match (true) {
            $node instanceof Paragraph => $this->renderParagraph($node, $parent),
            $node instanceof Heading => $this->renderInlines($node, $this->container(['heading.' . $node->getLevel(), Role::HEADING], ['level' => $node->getLevel()], $node, $parent, block: true, inlineContent: true)),
            $node instanceof ListBlock => $this->renderBlocks($node, $this->container(
                ['list.' . $node->getListData()->type, Role::LIST],
                ['start' => $node->getListData()->start],
                $node, $parent, block: true,
            )),
            $node instanceof ListItem => $this->renderItem($node, $parent),
            $node instanceof BlockQuote => $this->renderBlocks($node, $this->container([Role::BLOCKQUOTE], [], $node, $parent, block: true)),
            $node instanceof FencedCode, $node instanceof IndentedCode => $this->literal(
                rtrim($node->getLiteral(), "\n"),
                $this->container([Role::CODE_BLOCK], [], $node, $parent, block: true, inlineContent: true),
            ),
            $node instanceof ThematicBreak => $this->container([Role::THEMATIC_BREAK], [], $node, $parent, block: true, empty: true),
            $node instanceof HtmlBlock => $this->renderHtmlBlock($node->getLiteral(), $parent),
            $node instanceof Table => $this->renderBlocks($node, $this->container([Role::TABLE], [], $node, $parent, block: true)),
            $node instanceof TableSection => $this->renderBlocks($node, $parent),
            $node instanceof TableRow => $this->renderBlocks($node, $this->container([Role::TABLE_ROW], [], $node, $parent, block: true)),
            $node instanceof TableCell => $this->renderInlines($node, $this->container(['table_cell.' . $node->getType(), Role::TABLE_CELL], [], $node, $parent, block: true)),
            default => $this->renderUnknownBlock($node, $parent),
        };
    }

    private function renderItem(ListItem $node, DOMNode $parent): void
    {
        $list = $node->parent();
        $ordered = $list instanceof ListBlock && $list->getListData()->type === ListBlock::TYPE_ORDERED;
        $vars = [];
        $candidates = [Role::ITEM];

        if ($ordered) {
            // The number as written: «1. … 1. … 1.» or «3. … 7.» stay what they
            // are (CommonMark's HTML would count on from the first).
            $data = $node->getListData();
            $vars = ['number' => $data->start ?? 1, 'delimiter' => $data->delimiter === ListBlock::DELIM_PAREN ? ')' : '.'];
            $candidates = ['item.ordered', Role::ITEM];
        }

        $item = $this->container($candidates, $vars, $node, $parent, block: true);
        if ($item === null) {
            return;
        }

        $before = $item->lastChild;
        $this->renderBlocks($node, $item);

        $prefix = $ordered ? $this->profile->text('item.ordered', $vars) : null;
        if ($prefix !== null && $prefix !== '') {
            // Into the item's first paragraph if it has one, else at its start.
            $first = $before === null ? $item->firstChild : $before->nextSibling;
            $target = $first instanceof DOMElement && isset($this->blocks[$first]) ? $first : $item;
            $anchor = $target === $item ? $first : $target->firstChild;
            $target->insertBefore($this->dom->createTextNode($prefix), $anchor);
        }
    }

    private function renderBlocks(Node $node, ?DOMNode $parent): void
    {
        if ($parent === null) {
            return;
        }

        foreach ($node->children() as $child) {
            $this->renderBlock($child, $parent);
        }
    }

    private function renderParagraph(Paragraph $node, DOMNode $parent): void
    {
        $item = $node->parent();
        if ($item instanceof ListItem && $item->parent() instanceof ListBlock && $item->parent()->isTight()) {
            $this->renderInlines($node, $parent);

            return;
        }

        $skipFirst = false;
        if ($this->options->mode === Mode::Transcription) {
            $this->pendingLine = true;
            $this->breakNo = false;
            $this->lastText = null;

            $first = $node->firstChild();
            if (
                $this->options->hoistFirstPageBreak && ! $this->hoisted
                && $first instanceof ConstructNode && $first->role === Role::PAGE_BREAK
            ) {
                $this->renderInline($first, $parent);
                $skipFirst = true;
            }
            $this->hoisted = true;
        }

        $this->renderInlines($node, $this->container([Role::PARAGRAPH], [], $node, $parent, block: true), $skipFirst);
    }

    private function renderUnknownBlock(Node $node, DOMNode $parent): void
    {
        $this->warn(sprintf('unsupported block node %s', $node::class));

        if ($node->firstChild() instanceof AbstractBlock) {
            $this->renderBlocks($node, $parent);
        } else {
            $this->renderInlines($node, $this->paragraphIn($parent));
        }
    }

    // Inlines

    private function renderInlines(Node $node, ?DOMNode $parent, bool $skipFirst = false): void
    {
        if ($parent === null) {
            return;
        }

        /** @var list<array{0: string, 1: DOMNode}> $stack open raw HTML elements */
        $stack = [];
        $closing = $this->closingTags(array_map(
            fn (Node $n) => $n->getLiteral(),
            array_filter([...$node->children()], fn (Node $n) => $n instanceof HtmlInline),
        ));

        foreach ($node->children() as $index => $child) {
            if ($skipFirst && $index === 0) {
                continue;
            }

            $current = $stack === [] ? $parent : $stack[array_key_last($stack)][1];

            if ($child instanceof HtmlInline) {
                $this->rawToken($child->getLiteral(), $stack, $parent, inline: true, closing: $closing);

                continue;
            }

            $this->renderInline($child, $current);
        }

        foreach ($stack as [$name]) {
            if ($name !== '') {
                $this->warn(sprintf('raw <%s> not closed', $name));
            }
        }
    }

    private function renderInline(Node $node, DOMNode $parent): void
    {
        switch (true) {
            case $node instanceof Text:
                $this->text($node->getLiteral(), $parent);
                break;

            case $node instanceof Newline:
                $next = $node->next();
                $hard = $node->getType() === Newline::HARDBREAK;
                if (! $hard && $this->followsWrittenBreak($node, $parent)) {
                    break;
                }
                $this->newline($hard, $parent, $next instanceof Text ? $next->getLiteral() : '');
                break;

            case $node instanceof Emphasis:
                $this->inlineContainer([Role::EMPHASIS], [], $node, $parent);
                break;

            case $node instanceof Strong:
                $this->inlineContainer([Role::STRONG], [], $node, $parent);
                break;

            case $node instanceof Strikethrough:
                $this->inlineContainer([Role::STRIKETHROUGH], [], $node, $parent);
                break;

            case $node instanceof Code:
                $this->beforeContent($parent);
                $this->literal($node->getLiteral(), $this->container([Role::CODE], [], $node, $parent));
                break;

            case $node instanceof Link:
                $url = $this->safeUrl($node->getUrl());
                if ($url === null) {
                    $this->renderInlines($node, $parent);
                    break;
                }
                $this->inlineContainer([Role::LINK], ['url' => $url, 'title' => $node->getTitle()], $node, $parent);
                break;

            case $node instanceof Image:
                $this->beforeContent($parent);
                $vars = ['url' => $this->safeUrl($node->getUrl()), 'title' => $node->getTitle(), 'alt' => $this->plainText($node)];
                // `image.with_text`: an element that takes the description as
                // content (EAD has no image element, a link does); `image`: an
                // empty element (TEI graphic).
                [$withText] = $this->profile->lookup('image.with_text');
                if ($withText && $vars['url'] !== null) {
                    $this->renderInlines($node, $this->container(['image.with_text'], $vars, $node, $parent));
                    break;
                }
                $element = $this->container([Role::IMAGE], $vars, $node, $parent, empty: true);
                if ($element === $parent) {
                    $this->renderInlines($node, $parent);
                }
                break;

            case $node instanceof ConstructNode:
                $this->renderConstruct($node, $parent);
                break;

            case $node instanceof MarkerNode:
                $this->text($node->literal, $parent);
                break;

            default:
                $this->warn(sprintf('unsupported inline node %s', $node::class));
                $this->renderInlines($node, $parent);
        }
    }

    /** @param list<string> $candidates */
    private function inlineContainer(array $candidates, array $vars, Node $node, DOMNode $parent): void
    {
        $this->beforeContent($parent);
        $this->renderInlines($node, $this->container($candidates, $vars, $node, $parent));
    }

    private function renderConstruct(ConstructNode $node, DOMNode $parent): void
    {
        $isPageBreak = $node->role === Role::PAGE_BREAK;
        if (! $isPageBreak) {
            $this->beforeContent($parent);
        }

        [$found] = $this->profile->lookup($node->role);
        if (! $found && $this->options->unknown === Unknown::Text) {
            $this->warn(sprintf('no mapping for role "%s" in profile %s, kept as text', $node->role, $this->profile->name));
            $this->text($node->openLiteral, $parent);
            $this->renderInlines($node, $parent);
            $this->text($node->closeLiteral, $parent);

            return;
        }

        if ($isPageBreak && $found) {
            $this->separateLine($parent);
        }

        $element = $this->container([$node->role], $node->vars, $node, $parent, empty: $node->empty);
        if (! $node->empty) {
            $this->renderInlines($node, $element);
        }
    }

    private function text(string $literal, DOMNode $parent): void
    {
        if ($literal === '') {
            return;
        }

        if ($this->pendingLine && trim($literal) !== '') {
            $this->beforeContent($parent);
        }

        $this->lastText = $this->dom->createTextNode($literal);
        $parent->appendChild($this->lastText);
    }

    private function literal(string $literal, ?DOMNode $parent): void
    {
        if ($parent !== null && $literal !== '') {
            $parent->appendChild($this->dom->createTextNode($literal));
        }
    }

    /**
     * Whether the line ends in a written break, `<br>` or an allowed `<lb/>`,
     * that became an element: a soft break that is a line break would be a
     * second one for the same line end.
     */
    private function followsWrittenBreak(Newline $newline, DOMNode $parent): bool
    {
        if ($this->options->mode === Mode::Transcription || $this->options->softBreak !== SoftBreak::LineBreak) {
            return false;
        }

        $previous = $newline->previous();
        while ($previous instanceof Text && trim($previous->getLiteral()) === '') {
            $previous = $previous->previous();
        }
        if (! $previous instanceof HtmlInline || preg_match('#^<(br|lb)\s*/?>$#i', $previous->getLiteral()) !== 1) {
            return false;
        }

        $last = $parent->lastChild;
        while ($last instanceof DOMText && trim($last->data) === '') {
            $last = $last->previousSibling;
        }

        return $last instanceof DOMElement && ! $last->hasChildNodes();
    }

    private function newline(bool $hard, DOMNode $parent, string $nextLine = ''): void
    {
        if ($this->options->mode === Mode::Transcription) {
            $mark = $this->options->joinMark;
            if ($mark !== null && $this->lastText !== null && str_ends_with(rtrim($this->lastText->data), $mark)) {
                $this->lastText->data = substr(rtrim($this->lastText->data), 0, -strlen($mark));
                $this->breakNo = true;
                $this->pendingLine = true;

                return;
            }
            $keep = $this->options->keepHyphenBefore !== null && preg_match($this->options->keepHyphenBefore, $nextLine) === 1;
            if ($this->options->hyphenBreak && ! $keep && $this->lastText !== null && preg_match('/-\s*$/u', $this->lastText->data)) {
                $this->lastText->data = (string) preg_replace('/-\s*$/u', '', $this->lastText->data);
                $this->breakNo = true;
            }
            $this->pendingLine = true;

            return;
        }

        if (! $hard) {
            match ($this->options->softBreak) {
                SoftBreak::Space => $this->text(' ', $parent),
                SoftBreak::Newline => $this->text("\n", $parent),
                SoftBreak::LineBreak => $this->lineBreak($parent, false),
            };

            return;
        }

        $this->lineBreak($parent, false);
    }

    private function lineBreak(DOMNode $parent, bool $noBreak): void
    {
        $candidates = $noBreak ? ['line_break.no_break', Role::LINE_BREAK] : [Role::LINE_BREAK];
        [$found] = $this->profile->lookup(...$candidates);
        if (! $found) {
            $this->warn(sprintf('no mapping for role "line_break" in profile %s', $this->profile->name));
            $this->text(' ', $parent);

            return;
        }

        $this->container($candidates, [], null, $parent, empty: true);
    }

    /** Transcription: the `<lb/>` that starts a line, placed right before its first content. */
    private function beforeContent(DOMNode $parent): void
    {
        if (! $this->pendingLine || $this->options->mode !== Mode::Transcription) {
            return;
        }

        $this->pendingLine = false;
        $noBreak = $this->breakNo;
        $this->breakNo = false;
        $this->separateLine($parent);
        $this->lineBreak($parent, $noBreak);
    }

    /** Transcription: the line separator before a line or page break that does not start its parent. */
    private function separateLine(DOMNode $parent): void
    {
        if ($this->options->lineSeparator === '' || $this->options->mode !== Mode::Transcription) {
            return;
        }

        $last = $parent->lastChild;
        if ($last === null || ($last instanceof DOMText && preg_match('/\s$/u', $last->data))) {
            return;
        }

        $parent->appendChild($this->dom->createTextNode($this->options->lineSeparator));
    }

    // Raw HTML

    private function renderHtmlBlock(string $html, DOMNode $parent): void
    {
        if ($this->options->rawHtml === RawHtml::Escape) {
            $this->text($html, $this->paragraphIn($parent));

            return;
        }

        $tokens = preg_split(self::TOKEN, $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        // Comments only: straight into the parent.
        $significant = array_values(array_filter($tokens, fn (string $t) => trim($t) !== '' && ! str_starts_with($t, '<!--')));
        if ($significant === []) {
            foreach ($tokens as $token) {
                if (str_starts_with($token, '<!--')) {
                    $this->comment($token, $parent);
                }
            }

            return;
        }

        // Starts with a block element (`<p>`, `<ul>`, …): build into the parent;
        // otherwise the whole block is inline content of one paragraph.
        $first = $significant[0];
        $base = $this->opensBlock($first) ? $parent : $this->paragraphIn($parent);

        $stack = [];
        $closing = $this->closingTags($tokens);
        foreach ($tokens as $token) {
            $current = $stack === [] ? $base : $stack[array_key_last($stack)][1];
            if ($token[0] === '<' && preg_match(self::TOKEN, $token, $m) && $m[0] === $token) {
                $this->rawToken($token, $stack, $base, inline: $base !== $parent, closing: $closing);

                continue;
            }

            $text = (string) preg_replace('/\s+/u', ' ', html_entity_decode($token, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (trim($text) === '' && ($current === $parent || $this->isStructural($current))) {
                continue;
            }
            $this->text($text, $current);
        }

        if ($base !== $parent && ! $base->hasChildNodes()) {
            $parent->removeChild($base);

            return;
        }

        $this->trimBlockEdges($base === $parent ? $parent : $base);
    }

    /** HTML source is indented and wrapped; the whitespace at the inner edges of block elements is not content. */
    private function trimBlockEdges(DOMNode $node): void
    {
        if ($node instanceof DOMElement && isset($this->blocks[$node])) {
            if ($node->firstChild instanceof DOMText) {
                $node->firstChild->data = ltrim($node->firstChild->data);
            }
            if ($node->lastChild instanceof DOMText) {
                $node->lastChild->data = rtrim($node->lastChild->data);
            }
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText && $child->data === '') {
                $node->removeChild($child);
            } elseif ($child instanceof DOMElement) {
                $this->trimBlockEdges($child);
            }
        }
    }

    /** Elements that hold only other elements (lists, tables, rows): whitespace between them is no content. */
    private function isStructural(DOMNode $node): bool
    {
        return $node instanceof DOMElement && isset($this->structural[$node]);
    }

    private function opensBlock(string $token): bool
    {
        if (! preg_match('/^<([A-Za-z][\w:.-]*)/', $token, $m)) {
            return false;
        }

        $role = self::HTML_ROLES[strtolower($m[1])] ?? null;

        return ! isset($this->options->allowedElements[$m[1]]) && $role !== null && Role::isBlock($role);
    }

    /**
     * One raw HTML token: a tag, a comment, or something else.
     *
     * @param  list<array{0: string, 1: DOMNode}>  $stack
     */
    private function rawToken(string $token, array &$stack, DOMNode $base, bool $inline, array $closing = []): void
    {
        $current = $stack === [] ? $base : $stack[array_key_last($stack)][1];

        // Comments follow keepComments, whatever the policy for tags.
        if (str_starts_with($token, '<!--')) {
            $this->comment($token, $current);

            return;
        }

        if ($this->options->rawHtml === RawHtml::Escape) {
            $this->text($token, $current);

            return;
        }

        if (str_starts_with($token, '<![CDATA[')) {
            $this->text(substr($token, 9, -3), $current);

            return;
        }

        if (! preg_match('/^<(\/?)([A-Za-z][\w:.-]*)(.*?)(\/?)>$/s', $token, $m)) {
            $this->warn(sprintf('raw markup %s dropped', mb_substr($token, 0, 40)));

            return;
        }

        [, $slash, $name, $attributeString, $selfClosing] = $m;
        $lower = strtolower($name);
        $allowed = $this->options->rawHtml === RawHtml::Pass
            ? (in_array($lower, self::DROP, true) ? null : true)
            : ($this->options->allowedElements[$name] ?? null);
        $key = $allowed !== null ? $name : $lower;

        if ($this->options->rawHtml === RawHtml::Strip) {
            $this->warn('raw HTML tags removed');

            return;
        }

        // Closing tag: pop to the matching open element.
        if ($slash === '/') {
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i][0] === $key) {
                    $stack = array_slice($stack, 0, $i);

                    return;
                }
            }
            if (! in_array($lower, self::VOID, true)) {
                $this->warn(sprintf('raw </%s> without opening tag', $name));
            }

            return;
        }

        $isVoid = $selfClosing === '/' || in_array($lower, self::VOID, true);
        $attributes = $this->parseAttributes($attributeString);

        // An opening tag that is never closed is not markup but text: «<ab> 1770»,
        // «Teil <I>», «<Frankfurt>». Kept as written.
        if (! $isVoid && ! isset($closing[$name]) && ! isset($closing[$lower])) {
            $this->warn(sprintf('<%s> without closing tag kept as text', $name));
            $this->text($token, $current);

            return;
        }

        if ($allowed !== null) {
            $this->beforeContent($current);
            $element = $this->newElement($name);
            foreach ($attributes as $attribute => $value) {
                if (
                    ($allowed === true || in_array($attribute, $allowed, true))
                    && ! preg_match('/^(on|xmlns)/i', $attribute)
                ) {
                    $this->setAttribute($element, $attribute, $value);
                }
            }
            $current->appendChild($element);
            if (! $isVoid) {
                $stack[] = [$key, $element];
            }

            return;
        }

        if (in_array($lower, self::DROP, true)) {
            $this->warn(sprintf('raw <%s> dropped with its content', $name));
            if (! $isVoid) {
                // A detached element swallows the content up to the closing tag.
                $stack[] = [$key, $this->dom->createElement('dropped')];
            }

            return;
        }

        if (! array_key_exists($lower, self::HTML_ROLES)) {
            $this->warn(sprintf('raw <%s> removed, content kept', $name));
            if (! $isVoid) {
                $stack[] = [$key, $current];
            }

            return;
        }

        $role = self::HTML_ROLES[$lower];

        if ($role === Role::LINE_BREAK) {
            $this->newline(true, $current);

            return;
        }

        if ($role === Role::LINK && $this->safeUrl($attributes['href'] ?? '') === null) {
            $role = null;
        }

        if ($role === null || ($inline && Role::isBlock($role))) {
            if (! $isVoid) {
                $stack[] = [$key, $current];
            }

            return;
        }

        $vars = match ($role) {
            Role::LINK => ['url' => $this->safeUrl($attributes['href'] ?? ''), 'title' => $attributes['title'] ?? null],
            Role::IMAGE => ['url' => $this->safeUrl($attributes['src'] ?? ''), 'alt' => $attributes['alt'] ?? null],
            default => [],
        };

        if (! Role::isBlock($role)) {
            $this->beforeContent($current);
        }

        $element = $this->container([$role, Role::base($role)], $vars, null, $current, block: Role::isBlock($role), empty: $isVoid);
        if (! $isVoid) {
            $stack[] = [$key, $element ?? $current];
        }
    }

    /**
     * Names of the closing tags among raw HTML pieces, exact and lowercase.
     *
     * @param  iterable<string>  $pieces
     * @return array<string, true>
     */
    private function closingTags(iterable $pieces): array
    {
        $names = [];
        foreach ($pieces as $piece) {
            if (preg_match_all('#</([A-Za-z][\w:.-]*)\s*>#', $piece, $m)) {
                foreach ($m[1] as $name) {
                    $names[$name] = true;
                    $names[strtolower($name)] = true;
                }
            }
        }

        return $names;
    }

    private function comment(string $token, DOMNode $parent): void
    {
        if (! $this->options->keepComments) {
            return;
        }

        $content = substr($token, 4, -3);
        if ($this->options->dropCommentsMatching !== null && preg_match($this->options->dropCommentsMatching, $content)) {
            return;
        }

        // `--` may not occur in an XML comment, nor may it end in `-`.
        $content = (string) preg_replace('/-(?=-)/', '- ', $content);
        if (str_ends_with($content, '-')) {
            $content .= ' ';
        }

        $parent->appendChild($this->dom->createComment($content));
    }

    /** @return array<string, string> */
    private function parseAttributes(string $string): array
    {
        preg_match_all('/([A-Za-z_:][\w:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $string, $all, PREG_SET_ORDER);

        $attributes = [];
        foreach ($all as $a) {
            $value = ($a[2] ?? '') !== '' ? $a[2] : (($a[3] ?? '') !== '' ? $a[3] : ($a[4] ?? ''));
            $attributes[$a[1]] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    // Elements

    /**
     * The element a role becomes, appended to $parent. Returns $parent when the
     * role has no element (content goes into the parent), null when it is
     * dropped.
     *
     * @param  list<string>  $candidates  most specific first
     * @param  array<string, string|int|null>  $vars
     */
    private function container(
        array $candidates,
        array $vars,
        ?Node $node,
        DOMNode $parent,
        bool $block = false,
        bool $inlineContent = false,
        bool $empty = false,
    ): ?DOMNode {
        [$found, $spec] = $this->profile->lookup(...$candidates);

        if (! $found) {
            $this->warn(sprintf('no mapping for role "%s" in profile %s', $candidates[0], $this->profile->name));

            switch ($this->options->unknown) {
                case Unknown::Drop:
                    return null;
                case Unknown::Element:
                    [$found, $spec] = $this->profile->lookup($block ? Role::FALLBACK_BLOCK : Role::FALLBACK_INLINE);
                    $vars['role'] = $candidates[0];
                    if (! $found) {
                        $spec = null;
                    }
                    break;
                case Unknown::Text:
                    $spec = null;
                    break;
            }
        }

        if ($spec === false) {
            return null;
        }

        if ($spec instanceof Closure) {
            $result = $spec($node, $this, $vars);
            if ($result === false) {
                return null;
            }
            if ($result instanceof DOMNode) {
                if ($result->parentNode === null) {
                    $parent->appendChild($result);
                }

                return $result;
            }
            $spec = null;
        }

        if ($spec === null) {
            if ($empty) {
                return $parent;
            }

            return $block && $inlineContent ? $this->paragraphIn($parent) : $parent;
        }

        $element = $this->createElement($spec, $vars);
        $parent->appendChild($element);
        if (in_array(Role::base($candidates[0]), [Role::LIST, Role::TABLE, Role::TABLE_ROW], true)) {
            $this->structural[$element] = true;
        }
        if ($block) {
            $this->blocks[$element] = true;
        }

        return $element;
    }

    private function paragraphIn(DOMNode $parent): DOMNode
    {
        [$found, $spec] = $this->profile->lookup(Role::PARAGRAPH);
        if (! $found || ! $spec instanceof ElementSpec) {
            return $parent;
        }

        $element = $this->createElement($spec);
        $parent->appendChild($element);
        $this->blocks[$element] = true;

        return $element;
    }

    private function newElement(string $qualifiedName): DOMElement
    {
        if (str_contains($qualifiedName, ':')) {
            $namespace = $this->profile->namespaceFor(explode(':', $qualifiedName, 2)[0]);
            if ($namespace !== null) {
                return $this->dom->createElementNS($namespace, $qualifiedName);
            }
        }

        return $this->profile->namespace !== null
            ? $this->dom->createElementNS($this->profile->namespace, $qualifiedName)
            : $this->dom->createElement($qualifiedName);
    }

    private function setAttribute(DOMElement $element, string $name, string $value): void
    {
        if (str_contains($name, ':')) {
            $namespace = $this->profile->namespaceFor(explode(':', $name, 2)[0]);
            if ($namespace !== null) {
                $element->setAttributeNS($namespace, $name, $value);

                return;
            }
        }

        $element->setAttribute($name, $value);
    }

    private function safeUrl(string $url): ?string
    {
        if ($url !== '' && RegexHelper::isLinkPotentiallyUnsafe($url)) {
            $this->warn(sprintf('unsafe link target removed: %s', mb_substr($url, 0, 40)));

            return null;
        }

        return $url;
    }

    private function plainText(Node $node): string
    {
        $text = '';
        foreach ($node->iterator() as $child) {
            if ($child instanceof Text) {
                $text .= $child->getLiteral();
            }
        }

        return $text;
    }
}
