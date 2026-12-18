<?php

/**
 * Merge a JSON object of translations into lang/<locale>.json without touching keys already there,
 * then verify that every ":placeholder" in the English key also appears in the translation.
 *
 *   php scripts/merge-translations.php fr path/to/fr-part.json
 */
[$_, $locale, $partFile] = $argv + [null, null, null];
if (! $locale || ! is_file($partFile)) {
    fwrite(STDERR, "usage: merge-translations.php <locale> <part.json>\n");
    exit(1);
}
$root = dirname(__DIR__);
$target = "$root/lang/$locale.json";
$have = is_file($target) ? json_decode(file_get_contents($target), true) : [];
$part = json_decode(file_get_contents($partFile), true);
if (! is_array($part)) {
    fwrite(STDERR, "part file is not a JSON object\n");
    exit(1);
}

$added = 0;
$bad = [];
foreach ($part as $key => $value) {
    if (! is_string($value) || trim($value) === '') {
        continue;
    }
    preg_match_all('/:[a-zA-Z_]+/', $key, $ph);
    foreach ($ph[0] as $p) {
        if (! str_contains($value, $p)) {
            $bad[] = "$key  =>  $value   (missing $p)";
            continue 2;
        }
    }
    if (! isset($have[$key])) {
        $added++;
    }
    $have[$key] = $value;
}
ksort($have, SORT_STRING | SORT_FLAG_CASE);
file_put_contents($target, json_encode($have, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
echo "$locale: $added new keys merged, ".count($have)." total\n";
if ($bad) {
    echo "Rejected (placeholder missing):\n  ".implode("\n  ", $bad)."\n";
}
