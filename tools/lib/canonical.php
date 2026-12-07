<?php
declare(strict_types=1);

/**
 * A comparable token list of an XML string: elements with sorted attributes,
 * text with whitespace collapsed, empty paragraphs and whitespace-only text left
 * out. Null when the XML is not well-formed.
 *
 * @return list<string>|null
 */
function canonical(string $xml): ?array
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $ok = $dom->loadXML($xml);
    libxml_clear_errors();
    if (! $ok) {
        return null;
    }
    $tokens = [];
    walk($dom->documentElement, $tokens);
    // join adjacent text tokens
    $out = [];
    foreach ($tokens as $t) {
        if (str_starts_with($t, '"') && $out !== [] && str_starts_with(end($out), '"')) {
            $out[array_key_last($out)] = '"'.trim(substr(end($out), 1, -1).' '.substr($t, 1, -1)).'"';
        } else {
            $out[] = $t;
        }
    }

    return $out;
}

function walk(DOMNode $node, array &$tokens): void
{
    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMText) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $child->data));
            if ($text !== '') {
                $tokens[] = '"'.$text.'"';
            }
        } elseif ($child instanceof DOMComment) {
            $tokens[] = '<!--'.trim((string) preg_replace('/\s+/u', ' ', $child->data)).'-->';
        } elseif ($child instanceof DOMElement) {
            if ($child->localName === 'p' && trim($child->textContent) === '' && $child->getElementsByTagName('*')->length === 0) {
                continue;
            }
            $attrs = [];
            foreach ($child->attributes as $a) {
                $attrs[] = $a->name.'="'.$a->value.'"';
            }
            sort($attrs);
            $tokens[] = '<'.$child->localName.($attrs ? ' '.implode(' ', $attrs) : '').'>';
            walk($child, $tokens);
            $tokens[] = '</'.$child->localName.'>';
        }
    }
}

function show_diff(array $a, array $b, int $context = 3): void
{
    $n = min(count($a), count($b));
    for ($i = 0; $i < $n && $a[$i] === $b[$i]; $i++);
    $from = max(0, $i - $context);
    echo '  old: '.implode('', array_slice($a, $from, 12))."\n";
    echo '  new: '.implode('', array_slice($b, $from, 12))."\n";
}

/**
 * Successive normalisations that explain known, intended differences. Each
 * returns the token list with one kind of difference evened out.
 *
 * @return array<string, callable(list<string>): list<string>>
 */
function explanations(): array
{
    return [
        'attribute values trimmed (old: "lub-media-629 ")' => fn (array $t) => array_map(
            fn (string $x) => preg_replace('/="\s*([^"]*?)\s*"/', '="$1"', $x), $t),
        'line-end hyphen: break="no" and hyphen handling' => fn (array $t) => array_map(
            fn (string $x) => str_starts_with($x, '"') ? (string) preg_replace('/-(?="$)/', '', $x) : (string) preg_replace('/ break="no"/', '', $x), $t),
        'whitespace-only line (old: an empty <lb/>; line numbers shift)' => fn (array $t) => (function (array $t) {
            $out = [];
            foreach ($t as $i => $x) {
                if (str_starts_with($x, '<lb') && ($t[$i + 1] ?? '') === '</lb>' && ! str_starts_with($t[$i + 2] ?? '"', '"')) {
                    $skip = $i + 1;

                    continue;
                }
                if (isset($skip) && $i === $skip) {
                    continue;
                }
                $out[] = str_starts_with($x, '<lb') ? (string) preg_replace('/ n="\d+"/', '', $x) : $x;
            }

            return $out;
        })($t),
        '[[...]] (old: supplied around gap)' => fn (array $t) => (function (array $t) {
            $s = implode("\x1F", $t);
            $s = str_replace(["<supplied>\x1F<gap>\x1F</gap>\x1F</supplied>", "<unclear>\x1F\"...\"\x1F</unclear>", "<unclear>\x1F\"…\"\x1F</unclear>"], '[[...]]', $s);
            $s = (string) preg_replace('/"([^"\x1F]*)"\x1F\[\[\.\.\.\]\]\x1F"([^"\x1F]*)"/', '"$1 [[...]] $2"', $s);

            return explode("\x1F", $s);
        })($t),
    ];
}
