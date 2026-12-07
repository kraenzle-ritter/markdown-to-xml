<?php
/**
 * Compares the lub preset with lub3's own conversion (XmlString, CreateTei::getTextXml)
 * on every transcription in a directory. Usage: php tools/compare-lub.php <dir with *.txt> [--show=N]
 */
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/lib/canonical.php';

use KraenzleRitter\MarkdownToXml\Presets;

// --- lub3's pipeline, copied from lub3 app/Helpers/XmlString.php and CreateTei::getTextXml ---
function lub_render_text(string $text): string {
    $pb = 1; $lb = 1; $break = '';
    $text = preg_replace('/\R/u', "\n", $text);
    $lines = explode("\n", trim($text));
    $x[] = '<p>';
    foreach ($lines as $line) {
        if (str_starts_with($line, '##')) { $x[] = '<pb facs="'.ltrim($line, '# ').'" n="'.$pb++.'" />'; }
        elseif (str_starts_with($line, '<!--')) { $x[] = rtrim($line, ' -->').'-->'; }
        elseif (trim($line) == '¶' || trim($line) == '') { $x[] = '</p><p>'; }
        else {
            $str = $break === '' ? '<lb n="'.$lb++.'" />'.$line.' ' : '<lb break="no" n="'.$lb++.'" />'.$line;
            $break = str_ends_with($line, '-') ? 'no' : '';
            if (str_ends_with(trim($str), '-')) { $str = trim($str, '- '); }
            $x[] = $str;
        }
    }
    $x[] = '</p>';
    return implode("\n", $x);
}
function lub_old(string $t): ?string {
    if (preg_match('/&(?!amp;|lt;|gt;|quot;|apos;)/', $t)) { $t = preg_replace('/&(?!amp;|lt;|gt;|quot;|apos;)/', '&amp;', $t); }
    $texts = explode("\n\n\n", preg_replace('/\R/u', "\n", $t));
    if (count($texts) > 3) return null;
    $xml = '<div type="main">'.lub_render_text($texts[0]).'</div>';
    if (isset($texts[1])) $xml .= '<div type="back">'.lub_render_text($texts[1]).'</div>';
    $xml = str_replace(['[…]', '[...]'], ['[...]', '<gap />'], $xml);
    $xml = str_replace(['[[', ']]'], ['<unclear>', '</unclear>'], $xml);
    $xml = str_replace(['[', ']'], ['<supplied>', '</supplied>'], $xml);
    $xml = str_replace(['{', '}'], ['<del>', '</del>'], $xml);
    return '<body>'.$xml.'</body>';
}
// --- new ---
function lub_new(string $t, array &$warnings): string {
    $c = Presets::lub()->profile()->withNamespace(null);
    $conv = new KraenzleRitter\MarkdownToXml\Converter($c, Presets::lub()->options());
    $texts = explode("\n\n\n", preg_replace('/\R/u', "\n", $t));
    $xml = '<div type="main">'.$conv->toXml($texts[0]).'</div>';
    $warnings = $conv->warnings();
    if (isset($texts[1])) { $xml .= '<div type="back">'.$conv->toXml($texts[1]).'</div>'; $warnings = [...$warnings, ...$conv->warnings()]; }
    return '<body>'.$xml.'</body>';
}

$dir = $argv[1];
$show = 3;
foreach ($argv as $a) if (str_starts_with($a, '--show=')) $show = (int) substr($a, 7);
$same = $diff = $oldBroken = 0; $shown = 0; $warnCount = [];
foreach (glob($dir.'/*.txt') as $file) {
    $t = file_get_contents($file);
    $old = lub_old($t);
    $warnings = [];
    $new = lub_new($t, $warnings);
    foreach ($warnings as $w) $warnCount[$w] = ($warnCount[$w] ?? 0) + 1;
    $o = $old === null ? null : canonical($old);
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
$because ??= [];
foreach ($because as $why => $count) printf("  %d files differ only by: %s (and the ones above)\n", $count, $why);
printf("\nfiles: %d identical, %d different, %d where lub3's own output is not well-formed XML\n", $same, $diff, $oldBroken);
arsort($warnCount); foreach (array_slice($warnCount, 0, 10, true) as $w => $c) echo "  warning ($c files): $w\n";
