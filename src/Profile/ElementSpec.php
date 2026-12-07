<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Profile;

use InvalidArgumentException;

/**
 * An element and its attributes, written compactly:
 *
 *     p
 *     hi[@rend="bold"]
 *     ref[@target={url}]
 *     lb[@break="no"][@n={n}]
 *
 * `{name}` takes a value from the node being rendered (url, title, level,
 * start, id, n, role, alt). An attribute whose whole value is a placeholder
 * without a value is left out.
 */
final class ElementSpec
{
    /** @param array<string, string> $attributes */
    public function __construct(
        public readonly string $name,
        public readonly array $attributes = [],
    ) {
    }

    public static function parse(string $spec): self
    {
        $spec = trim($spec);

        if (! preg_match('/^([A-Za-z_][\w.:-]*)((?:\[@[A-Za-z_][\w.:-]*=(?:"[^"]*"|\'[^\']*\'|\{\w+\})\])*)$/u', $spec, $m)) {
            throw new InvalidArgumentException("Invalid element spec: {$spec}");
        }

        $attributes = [];
        if ($m[2] !== '') {
            preg_match_all('/\[@([A-Za-z_][\w.:-]*)=(?:"([^"]*)"|\'([^\']*)\'|(\{\w+\}))\]/u', $m[2], $all, PREG_SET_ORDER);
            foreach ($all as $a) {
                $attributes[$a[1]] = ($a[4] ?? '') !== '' ? $a[4] : (($a[2] ?? '') !== '' ? $a[2] : ($a[3] ?? ''));
            }
        }

        return new self($m[1], $attributes);
    }

    /**
     * @param  array<string, string|int|null>  $vars
     * @return array<string, string>
     */
    public function resolveAttributes(array $vars): array
    {
        $resolved = [];

        foreach ($this->attributes as $name => $template) {
            if (preg_match('/^\{(\w+)\}$/', $template, $m)) {
                $value = $vars[$m[1]] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $resolved[$name] = (string) $value;

                continue;
            }

            $resolved[$name] = (string) preg_replace_callback(
                '/\{(\w+)\}/',
                fn (array $p) => (string) ($vars[$p[1]] ?? ''),
                $template
            );
        }

        return $resolved;
    }

    public function needsCounter(): bool
    {
        foreach ($this->attributes as $template) {
            if (str_contains($template, '{n}')) {
                return true;
            }
        }

        return false;
    }
}
