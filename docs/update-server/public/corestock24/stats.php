<?php

/**
 * Private overview of CoreStock24 installations. Open as stats.php?key=<STATS_KEY>; set the key in data/config.php.
 * Active = checked in during the last 30 days.
 */

declare(strict_types=1);

const DATA_DIR = __DIR__.'/../../data';

$config = is_file(DATA_DIR.'/config.php') ? require DATA_DIR.'/config.php' : [];
$key = (string) ($config['stats_key'] ?? '');
if (strlen($key) < 20 || ! hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit;
}

$db = new PDO('sqlite:'.DATA_DIR.'/installs.sqlite');
$since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
$q = fn (string $sql) => $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
$e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);

$total = (int) $db->query('SELECT COUNT(*) FROM installs')->fetchColumn();
$active = (int) $db->query("SELECT COUNT(*) FROM installs WHERE last_seen >= '$since'")->fetchColumn();
$byVersion = $q("SELECT version, COUNT(*) n FROM installs WHERE last_seen >= '$since' GROUP BY version ORDER BY n DESC");
$byDay = $q("SELECT substr(first_seen, 1, 10) day, COUNT(*) n FROM installs GROUP BY day ORDER BY day DESC LIMIT 30");
$registered = $q('SELECT company, email, version, first_seen, last_seen FROM installs WHERE email IS NOT NULL ORDER BY last_seen DESC');
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>CoreStock24 installations</title>
<style>body{font:14px system-ui,sans-serif;margin:2rem;color:#0f172a}table{border-collapse:collapse;margin:0 0 2rem}td,th{padding:.35rem .8rem;border-bottom:1px solid #e2e8f0;text-align:left}h2{margin-top:2rem}</style></head>
<body>
<h1>CoreStock24 installations</h1>
<p><strong><?= $active ?></strong> active in the last 30 days · <?= $total ?> ever seen · <?= count($registered) ?> registered</p>
<h2>Active by version</h2>
<table><tr><th>Version</th><th>Installations</th></tr><?php foreach ($byVersion as $r): ?><tr><td><?= $e($r['version']) ?></td><td><?= $r['n'] ?></td></tr><?php endforeach ?></table>
<h2>New installations per day</h2>
<table><tr><th>Day</th><th>New</th></tr><?php foreach ($byDay as $r): ?><tr><td><?= $e($r['day']) ?></td><td><?= $r['n'] ?></td></tr><?php endforeach ?></table>
<h2>Registered</h2>
<table><tr><th>Company</th><th>Email</th><th>Version</th><th>First seen</th><th>Last seen</th></tr>
<?php foreach ($registered as $r): ?><tr><td><?= $e($r['company']) ?></td><td><?= $e($r['email']) ?></td><td><?= $e($r['version']) ?></td><td><?= $e($r['first_seen']) ?></td><td><?= $e($r['last_seen']) ?></td></tr><?php endforeach ?></table>
</body></html>
