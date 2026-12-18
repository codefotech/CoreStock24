<?php

/**
 * Collects every translatable string in app/ and resources/views/ into lang/en.json (key = value),
 * and reports which keys are missing from each other lang/<locale>.json so translators can fill them in.
 *
 * It finds __('…'), __("…") and trans_choice('…'), plus labels kept in class constants and translated later with
 * __($label), e.g. Store::TYPES or ReportController::REPORTS. In a constant, an array value counts as a label when
 * it starts with a capital letter or digit and contains a lowercase letter ('icon' => 'cube' and codes are skipped).
 *
 *   php scripts/extract-translations.php            # rebuild en.json, print missing counts
 *   php scripts/extract-translations.php --missing fr  # print the keys fr.json lacks, as JSON
 */
$root = dirname(__DIR__);
$files = array_merge(
    iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app")), '/\.php$/')),
    iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/resources/views")), '/\.php$/')),
);

$keys = [];
foreach ($files as $file) {
    $src = file_get_contents($file->getPathname());
    // __('single-quoted') with \' escapes, and __("double-quoted") with \" escapes
    preg_match_all('/__\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/s', $src, $m1);
    preg_match_all('/__\(\s*"((?:[^"\\\\]|\\\\.)*)"/s', $src, $m2);
    // trans_choice(':count line|:count lines', …)
    preg_match_all('/trans_choice\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/s', $src, $m3);
    // labels in class constants: const TYPES = ['retail' => 'Retail', …];
    preg_match_all('/\bconst (?:array )?[A-Z_]+ = \[(.*?)\];/s', $src, $consts);
    foreach ($consts[1] as $body) {
        preg_match_all('/=>\s*\'([A-Z0-9](?:[^\'\\\\]|\\\\.)*[a-z](?:[^\'\\\\]|\\\\.)*)\'/', $body, $labels);
        $m1[1] = array_merge($m1[1], $labels[1]);
    }
    foreach (array_merge($m1[1], $m3[1]) as $k) {
        $keys[stripcslashes(str_replace("\\'", "'", $k))] = true;
    }
    foreach ($m2[1] as $k) {
        $keys[stripcslashes($k)] = true;
    }
}
unset($keys['']);
ksort($keys, SORT_STRING | SORT_FLAG_CASE);

$en = [];
foreach (array_keys($keys) as $k) {
    $en[$k] = $k;
}
$existing = is_file("$root/lang/en.json") ? json_decode(file_get_contents("$root/lang/en.json"), true) : [];
file_put_contents("$root/lang/en.json", json_encode($en + $existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

if (($argv[1] ?? '') === '--missing') {
    $locale = $argv[2];
    $have = is_file("$root/lang/$locale.json") ? json_decode(file_get_contents("$root/lang/$locale.json"), true) : [];
    $missing = array_values(array_filter(array_keys($en), fn ($k) => ! isset($have[$k])));
    echo json_encode($missing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    exit;
}

echo count($en)." keys in lang/en.json\n";
foreach (array_keys(config_locales($root)) as $locale) {
    if ($locale === 'en') {
        continue;
    }
    $have = is_file("$root/lang/$locale.json") ? json_decode(file_get_contents("$root/lang/$locale.json"), true) : [];
    $missing = count(array_filter(array_keys($en), fn ($k) => ! isset($have[$k])));
    printf("%s: %d translated, %d missing\n", $locale, count($en) - $missing, $missing);
}

function config_locales(string $root): array
{
    // config/corestock.php calls env(); give it a no-op so the file can be included outside Laravel.
    if (! function_exists('env')) {
        function env(string $key, mixed $default = null): mixed
        {
            return $default;
        }
    }
    $cfg = include "$root/config/corestock.php";

    return $cfg['locales'] ?? ['en' => []];
}
