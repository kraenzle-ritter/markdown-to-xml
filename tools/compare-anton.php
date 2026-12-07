<?php
/**
 * Compares the old Anton paths (markdown-to-tei 1.x as TeiBasis::text2dom uses it,
 * markdown-to-ead as EadBaseController::text2dom uses it) with the Anton presets,
 * on notes exported as base64 lines. Prints counts and masked structure only.
 * Usage: php tools/compare-anton.php <anton.test path> <dir with *.b64>
 */
declare(strict_types=1);
$anton = rtrim($argv[1], '/');
require $anton.'/vendor/autoload.php';
spl_autoload_register(function (string $class) {
    $prefix = 'KraenzleRitter\\MarkdownToXml\\';
    if (str_starts_with($class, $prefix)) {
        require __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    }
});
require __DIR__.'/lib/canonical.php';
error_reporting(E_ALL & ~E_DEPRECATED);

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Presets;

$teiOld = new MarkdownToTei\Converter(new MarkdownToTei\Config\ConversionConfig);
$eadOld = new KraenzleRitter\MarkdownToEad\Convert;
$p = Presets::antonTei();
$teiNew = new Converter($p->profile()->withNamespace(null), $p->options());
$p = Presets::antonEad2002();
$eadNew = new Converter($p->profile()->withNamespace(null), $p->options());

function old_tei(MarkdownToTei\Converter $c, string $s): ?string {
    if (trim($s) === '') return '<root/>';
    try { $xml = $c->convert($s); } catch (Throwable) { return null; }
    $dom = new DOMDocument; libxml_use_internal_errors(true);
    if (! $dom->loadXML($xml)) return null;
    $body = $dom->getElementsByTagName('body')->item(0);
    $inner = ''; foreach ($body?->childNodes ?? [] as $n) $inner .= $dom->saveXML($n);
    return '<root>'.str_replace("\n", '', $inner).'</root>';
}
function old_ead(KraenzleRitter\MarkdownToEad\Convert $c, string $s): ?string {
    try { $xml = $c->toEad($s, true); } catch (Throwable) { return null; }
    return '<root xmlns:xlink="http://www.w3.org/1999/xlink">'.preg_replace('#<br\s*/?>#i', '<lb/>', $xml).'</root>';
}
/** Never prints note text: letters become x, digits 9, attribute values …. */
function mask(array $tokens): array {
    return array_map(function ($t) {
        if (str_starts_with($t, '<')) {
            return (string) preg_replace('/="[^"]*"/', '="…"', $t);
        }

        return (string) preg_replace(['/\p{L}/u', '/\p{N}/u'], ['x', '9'], $t);
    }, $tokens);
}
function merge_text(array $t): array {
    $out = [];
    foreach ($t as $x) {
        if (str_starts_with($x, '"') && $out !== [] && str_starts_with(end($out), '"')) {
            $out[array_key_last($out)] = '"'.trim(substr(end($out), 1, -1).' '.substr($x, 1, -1)).'"';
        } else {
            $out[] = $x;
        }
    }
    return $out;
}
$norms = [
    'line breaks (old: space)' => fn (array $t) => merge_text(array_values(array_filter($t, fn ($x) => $x !== '<lb>' && $x !== '</lb>'))),
    'editorial conventions of markdown-to-tei' => fn (array $t) => array_map(
        fn ($x) => str_starts_with($x, '"') ? (string) preg_replace('/[\[\]{}()+\-]/', '', $x) : $x,
        array_values(array_filter($t, fn ($x) => ! preg_match('#^</?(supplied|unclear|del|add|note)[ >]#', $x.' '))),
    ),
    'raw HTML (old TEI: <div type=…>, old EAD: passed through)' => fn (array $t) => merge_text(array_values(array_filter($t, fn ($x) => str_starts_with($x, '"') || preg_match('#^</?(p|list|item|head|quote|lb)[ >]#', $x.' ')))),
    'markup only (text identical)' => fn (array $t) => [preg_replace('/\s+/u', '', implode('', array_map(fn ($x) => str_starts_with($x, '"') ? substr($x, 1, -1) : '', $t)))],
];

foreach (['tei' => [$teiOld, $teiNew, 'old_tei'], 'ead2002' => [$eadOld, $eadNew, 'old_ead']] as $target => [$old, $new, $fn]) {
    $stats = ['notes' => 0, 'identical' => 0, 'old not well-formed' => 0, 'new not well-formed' => 0, 'text differs' => 0];
    $explained = []; $warnings = []; $examples = []; $tags = [];
    foreach (glob($argv[2].'/*.b64') as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
            $s = base64_decode($line);
            $stats['notes']++;
            $o = ($x = $fn($old, $s)) === null ? null : canonical($x);
            $n = canonical('<root xmlns:xlink="http://www.w3.org/1999/xlink">'.$new->toXml($s).'</root>');
            foreach ($new->warnings() as $w) { $w = preg_replace('/: .*/', '', $w); $warnings[$w] = ($warnings[$w] ?? 0) + 1; }
            if ($n === null) { $stats['new not well-formed']++; continue; }
            if ($o === null) { $stats['old not well-formed']++; continue; }
            if ($o === $n) { $stats['identical']++; continue; }
            $why = null;
            foreach ($norms as $name => $norm) { $o = $norm($o); $n = $norm($n); if ($o === $n) { $why = $name; break; } }
            if ($why !== null) {
                $explained[$why] = ($explained[$why] ?? 0) + 1;
                if ($why === 'markup only (text identical)') {
                    $oo = canonical($fn($old, $s)); $nn = canonical('<root xmlns:xlink="http://www.w3.org/1999/xlink">'.$new->toXml($s).'</root>');
                    $names = fn ($t) => array_count_values(array_map(fn ($x) => preg_replace('/^<(\w+).*/', '$1', $x), array_filter($t, fn ($x) => preg_match('/^<\w/', $x))));
                    $a = $names($oo); $b = $names($nn);
                    foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $tag) {
                        $d = ($b[$tag] ?? 0) - ($a[$tag] ?? 0);
                        if ($d !== 0) { $k = $tag.($d > 0 ? ' more in new' : ' fewer in new'); $tags[$k] = ($tags[$k] ?? 0) + 1; }
                    }
                }
                continue;
            }
            $stats['text differs']++;
            if (count($examples) < 8) {
                $a = implode('', mask($o)); $b = implode('', mask($n));
                for ($i = 0; $i < min(mb_strlen($a), mb_strlen($b)) && mb_substr($a, $i, 1) === mb_substr($b, $i, 1); $i++);
                $from = max(0, $i - 30);
                $ua = implode('', $o); $ub = implode('', $n);
                for ($j = 0; $j < min(mb_strlen($ua), mb_strlen($ub)) && mb_substr($ua, $j, 1) === mb_substr($ub, $j, 1); $j++);
                $examples[] = basename($file, ".b64").": first differing characters: U+".strtoupper(dechex(mb_ord(mb_substr($ua, $j, 1) ?: ' ')))." vs U+".strtoupper(dechex(mb_ord(mb_substr($ub, $j, 1) ?: ' ')))." | masked: …".mb_substr($a, $from, 60)." ≠ …".mb_substr($b, $from, 60);
            }
        }
    }
    echo "== $target\n";
    foreach ($stats as $k => $v) echo "  $k: $v\n";
    foreach ($explained as $k => $v) echo "  differs only by $k (after the ones above): $v\n";
        arsort($tags); foreach (array_slice($tags, 0, 12, true) as $k => $v) echo "  markup-only notes with <$k: $v\n";
    arsort($warnings); foreach (array_slice($warnings, 0, 12, true) as $k => $v) echo "  warning: $k ($v)\n";
    foreach ($examples as $e) echo '  ex '.mb_substr($e, 0, 400)."\n";
}
