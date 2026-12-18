<?php

/**
 * CoreStock24 update server: receives the daily check from installations and answers with the latest version.
 *
 * Stores one row per installation (random install_id) with its version and platform, and the contact only when the
 * installation chose to register. IP addresses are not stored. Plain PHP 8 + SQLite, no framework.
 */

declare(strict_types=1);

const DATA_DIR = __DIR__.'/../../data';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function text(mixed $value, int $max): string
{
    return is_scalar($value) ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : '';
}

$latest = json_decode((string) @file_get_contents(DATA_DIR.'/latest.json'), true) ?: [];
$answer = [
    'latest_version' => (string) ($latest['latest_version'] ?? ''),
    'release_url' => (string) ($latest['release_url'] ?? ''),
    'security' => (bool) ($latest['security'] ?? false),
    'message' => (string) ($latest['message'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(200, $answer); // a plain GET just shows the latest version
}

$raw = (string) file_get_contents('php://input', false, null, 0, 8192);
$in = json_decode($raw, true);
if (! is_array($in)) {
    $in = $_POST;
}

$installId = text($in['install_id'] ?? '', 36);
if (($in['product'] ?? '') !== 'corestock24' || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $installId)) {
    reply(422, ['message' => 'Invalid request.']);
}

$registration = is_array($in['registration'] ?? null) ? $in['registration'] : [];
$email = filter_var(text($registration['email'] ?? '', 150), FILTER_VALIDATE_EMAIL) ?: null;

try {
    $db = new PDO('sqlite:'.DATA_DIR.'/installs.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE IF NOT EXISTS installs (
        install_id TEXT PRIMARY KEY, version TEXT, php TEXT, laravel TEXT, db TEXT, language TEXT,
        company TEXT, email TEXT, first_seen TEXT NOT NULL, last_seen TEXT NOT NULL, checks INTEGER NOT NULL DEFAULT 1)');
    $now = gmdate('Y-m-d H:i:s');
    $db->prepare('INSERT INTO installs (install_id, version, php, laravel, db, language, company, email, first_seen, last_seen)
        VALUES (:id, :version, :php, :laravel, :db, :language, :company, :email, :now, :now)
        ON CONFLICT(install_id) DO UPDATE SET version = excluded.version, php = excluded.php, laravel = excluded.laravel,
            db = excluded.db, language = excluded.language, company = excluded.company, email = excluded.email,
            last_seen = excluded.last_seen, checks = installs.checks + 1')
        ->execute([
            'id' => strtolower($installId),
            'version' => text($in['version'] ?? '', 20),
            'php' => text($in['php'] ?? '', 10),
            'laravel' => text($in['laravel'] ?? '', 20),
            'db' => text($in['database'] ?? '', 20),
            'language' => text($in['language'] ?? '', 10),
            'company' => $email ? text($registration['company'] ?? '', 150) : null, // contact only when registered
            'email' => $email,
            'now' => $now,
        ]);
} catch (Throwable $e) {
    error_log('corestock24 update check: '.$e->getMessage());
}

reply(200, $answer);
