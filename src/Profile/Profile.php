<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Profile;

use Closure;

/**
 * Which element each role becomes in a target format.
 *
 * A mapping value is
 *  - a string spec (see {@see ElementSpec}),
 *  - `null`: no element, the content goes into the parent,
 *  - `false`: dropped with its content,
 *  - a Closure `fn (Node $node, RenderContext $ctx, array $vars): DOMElement|null|false`
 *    for cases a spec cannot express.
 *
 * Profiles are immutable; `with()` returns a copy.
 */
final class Profile
{
    public const XLINK = 'http://www.w3.org/1999/xlink';

    public const XML = 'http://www.w3.org/XML/1998/namespace';

    /** @var array<string, ElementSpec|Closure|null|false> */
    private array $roles = [];

    /**
     * @param  array<string, string|Closure|null|false>  $roles
     * @param  array<string, string>  $prefixes  namespace prefixes usable in element and attribute names
     * @param  array<string, string>  $texts  text put at the start of a role's content, e.g. `item.ordered` => `{number}. `
     */
    public function __construct(
        public readonly string $name,
        array $roles,
        public readonly ?string $namespace = null,
        public readonly array $prefixes = [],
        public readonly array $texts = [],
    ) {
        foreach ($roles as $role => $spec) {
            $this->roles[$role] = self::normalize($spec);
        }
    }

    public static function tei(): self
    {
        return new self('tei', [
            Role::PARAGRAPH => 'p',
            'heading.1' => 'head[@type="main"]',
            'heading.2' => 'head[@type="section"]',
            'heading.3' => 'head[@type="subsection"]',
            Role::HEADING => 'head',
            'list.bullet' => 'list[@type="unordered"]',
            'list.ordered' => 'list[@type="ordered"]',
            'item.ordered' => 'item[@n={number}]',
            Role::ITEM => 'item',
            Role::BLOCKQUOTE => 'quote',
            Role::CODE_BLOCK => 'ab[@type="code"]',
            Role::THEMATIC_BREAK => 'milestone[@unit="section"]',
            Role::TABLE => 'table',
            Role::TABLE_ROW => 'row',
            'table_cell.header' => 'cell[@role="label"]',
            Role::TABLE_CELL => 'cell',
            Role::EMPHASIS => 'hi[@rend="italic"]',
            Role::STRONG => 'hi[@rend="bold"]',
            Role::UNDERLINE => 'hi[@rend="underline"]',
            Role::STRIKETHROUGH => 'hi[@rend="strikethrough"]',
            Role::SUPERSCRIPT => 'hi[@rend="superscript"]',
            Role::SUBSCRIPT => 'hi[@rend="subscript"]',
            Role::CODE => 'code',
            Role::LINK => 'ref[@target={url}]',
            Role::IMAGE => 'graphic[@url={url}]',
            Role::LINE_BREAK => 'lb',
            'line_break.no_break' => 'lb[@break="no"]',
            Role::PAGE_BREAK => 'pb[@facs={id}]',
            // Editorial constructs (only used when the construct is enabled)
            'gap' => 'gap',
            'unclear' => 'unclear',
            'supplied' => 'supplied',
            'editorial_note' => 'note[@type="editorial"]',
            'deletion' => 'del',
            'addition' => 'add',
            Role::FALLBACK_BLOCK => 'div[@type={role}]',
            Role::FALLBACK_INLINE => 'seg[@type={role}]',
        ], 'http://www.tei-c.org/ns/1.0');
    }

    public static function ead2002(): self
    {
        return new self('ead2002', [
            Role::PARAGRAPH => 'p',
            Role::HEADING => 'p',
            'list.bullet' => 'list[@type="marked"]',
            // EAD has no start number for a list: the numbers stay text
            // (`20. Jahrgang`), in a list without a type, which the reader
            // does not number again (apeEAD rejects `@type="simple"`).
            'list.ordered' => 'list',
            Role::ITEM => 'item',
            Role::BLOCKQUOTE => 'blockquote',
            Role::EMPHASIS => 'emph[@render="italic"]',
            Role::STRONG => 'emph[@render="bold"]',
            Role::UNDERLINE => 'emph[@render="underline"]',
            Role::SUPERSCRIPT => 'emph[@render="super"]',
            Role::SUBSCRIPT => 'emph[@render="sub"]',
            Role::LINK => 'extref[@xlink:href={url}][@xlink:title={title}]',
            'image.with_text' => 'extref[@xlink:href={url}][@xlink:title={title}]',
            Role::LINE_BREAK => 'lb',
            'line_break.no_break' => 'lb',
        ], 'urn:isbn:1-931666-22-9', ['xlink' => self::XLINK], ['item.ordered' => '{number}{delimiter} ']);
    }

    public static function ead3(): self
    {
        return new self('ead3', [
            Role::PARAGRAPH => 'p',
            Role::HEADING => 'p',
            'list.bullet' => 'list[@listtype="unordered"]',
            'list.ordered' => 'list[@listtype="unordered"][@mark="none"]',
            Role::ITEM => 'item',
            Role::BLOCKQUOTE => 'blockquote',
            Role::EMPHASIS => 'emph[@render="italic"]',
            Role::STRONG => 'emph[@render="bold"]',
            Role::UNDERLINE => 'emph[@render="underline"]',
            Role::SUPERSCRIPT => 'emph[@render="super"]',
            Role::SUBSCRIPT => 'emph[@render="sub"]',
            Role::LINK => 'ref[@href={url}][@linktitle={title}]',
            'image.with_text' => 'ref[@href={url}][@linktitle={title}]',
            Role::LINE_BREAK => 'lb',
            'line_break.no_break' => 'lb',
        ], 'http://ead3.archivists.org/schema/', [], ['item.ordered' => '{number}{delimiter} ']);
    }

    /** @param string|Closure|null|false $spec */
    public function with(string $role, string|Closure|null|false $spec): self
    {
        $copy = clone $this;
        $copy->roles[$role] = self::normalize($spec);

        return $copy;
    }

    /** @param array<string, string|Closure|null|false> $roles */
    public function withRoles(array $roles): self
    {
        $copy = $this;
        foreach ($roles as $role => $spec) {
            $copy = $copy->with($role, $spec);
        }

        return $copy;
    }

    public function withNamespace(?string $namespace): self
    {
        return (new self($this->name, [], $namespace, $this->prefixes, $this->texts))->copyRolesFrom($this);
    }

    /**
     * The mapping for a role, most specific variant first.
     *
     * @return array{0: bool, 1: ElementSpec|Closure|null|false} [found, mapping]
     */
    public function lookup(string ...$candidates): array
    {
        foreach ($candidates as $role) {
            if (array_key_exists($role, $this->roles)) {
                return [true, $this->roles[$role]];
            }
        }

        return [false, null];
    }

    /** @param array<string, string|int|null> $vars */
    public function text(string $role, array $vars): ?string
    {
        if (! isset($this->texts[$role])) {
            return null;
        }

        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $m) => (string) ($vars[$m[1]] ?? ''), $this->texts[$role]);
    }

    public function withText(string $role, ?string $template): self
    {
        $texts = $this->texts;
        if ($template === null) {
            unset($texts[$role]);
        } else {
            $texts[$role] = $template;
        }

        return (new self($this->name, [], $this->namespace, $this->prefixes, $texts))->copyRolesFrom($this);
    }

    public function namespaceFor(string $prefix): ?string
    {
        return match ($prefix) {
            'xml' => self::XML,
            default => $this->prefixes[$prefix] ?? null,
        };
    }

    private function copyRolesFrom(self $other): self
    {
        $this->roles = $other->roles;

        return $this;
    }

    private static function normalize(string|Closure|null|false $spec): ElementSpec|Closure|null|false
    {
        return is_string($spec) ? ElementSpec::parse($spec) : $spec;
    }
}
