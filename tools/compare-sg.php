<?php
/**
 * Compares the sgMissiven preset with zero's conversion (sg-missiven/4_tools/zero,
 * CreateTei::render_text) on every *.md below a directory.
 * Usage: php tools/compare-sg.php <dir> [--show=N]
 */
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/lib/canonical.php';

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Presets;

// --- zero, copied from CreateTei::render_text / tagLinks ---
function zero_render_text(string $text): array {
    $pb = 1; $lb = 1; $break = ''; $lines = [];
    $text = preg_replace('/\R/u', "\n", $text);
    foreach (explode("\n", trim($text)) as $line) {
        if (str_starts_with($line, '##')) {
            $lines[] = '<pb facs="'.ltrim($line, '# ').'" n="'.$pb++.'" />';
            if (2 == $pb) $lines[] = '<p>';
        } elseif (preg_match('/^<!--\s*Maschinelle (Erst)?[Ll]esung/u', trim($line))) {
            continue;
        } elseif (str_starts_with($line, '<!--')) {
            $lines[] = rtrim($line, '-->').'-->';
        } elseif (trim($line) == '¶') {
            $lines[] = '</p><p>';
        } elseif (! $line) {
            continue;
        } else {
            $str = $break === '' ? '<lb n="'.$lb++.'" />'.$line : '<lb break="no" n="'.$lb++.'" />'.$line;
            $break = str_ends_with($line, '-') ? 'no' : '';
            $str = preg_replace('|\[([^]]+)\]\(([^)]+)\)|', '<ref target="$2">$1</ref>', $str);
            $lines[] = rtrim($str, '-');
        }
    }
    $lines[] = '</p>';
    return $lines;
}

$dir = $argv[1];
$show = 3;
foreach ($argv as $a) if (str_starts_with($a, '--show=')) $show = (int) substr($a, 7);
$preset = Presets::sgMissiven();
$conv = new Converter($preset->profile()->withNamespace(null), $preset->options());
$same = $diff = $oldBroken = $skipped = 0; $shown = 0; $warnCount = []; $because = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
foreach ($it as $f) {
    $file = (string) $f;
    if (! str_ends_with($file, '.md') || str_contains($file, 'xx_deleted') || str_contains($file, 'Test Ordner')) continue;
    $parts = explode('---', file_get_contents($file));
    if (count($parts) !== 3 || trim($parts[2]) === '') { $skipped++; continue; }
    $text = $parts[2];
    $old = '<body>'.implode("\n", zero_render_text($text)).'</body>';
    $new = '<body>'.$conv->toXml($text).'</body>';
    foreach ($conv->warnings() as $w) $warnCount[$w] = ($warnCount[$w] ?? 0) + 1;
    $o = canonical($old);
    if ($o === null) { $oldBroken++; continue; }
    $n = canonical($new);
    if ($n === null) { echo "NEW NOT WELL-FORMED: $file\n"; continue; }
    if ($o === $n) { $same++; continue; }
    $explained = null;
    foreach (explanations() as $why => $fn) { $o = $fn($o); $n = $fn($n); if ($o === $n) { $explained = $why; break; } }
    if ($explained !== null) { $because[$explained] = ($because[$explained] ?? 0) + 1; continue; }
    $diff++;
    if ($shown++ < $show) { echo "--- ".basename($file)."\n"; show_diff($o, $n); }
}
foreach ($because as $why => $count) printf("  %d files differ only by: %s (and the ones above)\n", $count, $why);
printf("\nfiles: %d identical, %d different, %d where zero's own output is not well-formed XML, %d without text\n", $same, $diff, $oldBroken, $skipped);
arsort($warnCount); foreach (array_slice($warnCount, 0, 10, true) as $w => $c) echo "  warning ($c files): $w\n";
