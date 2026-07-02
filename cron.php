<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/CronGenerator.php';

/**
 * Cron key can be supplied by:
 * - URL: cron.php?key=xxxx
 * - Plesk Run PHP Script arguments: key=xxxx
 * - CLI: php cron.php key=xxxx
 * - Environment variable: CRON_KEY
 */
$key = '';

if (!empty($_GET['key'])) {
    $key = trim((string)$_GET['key']);
}

if (!$key && PHP_SAPI === 'cli') {
    global $argv;
    if (!empty($argv) && is_array($argv)) {
        foreach ($argv as $idx => $arg) {
            if ($idx === 0) continue;
            $arg = trim((string)$arg);
            if ($arg === '') continue;
            if (strpos($arg, 'key=') === 0) {
                $key = substr($arg, 4);
                break;
            }
            if (!$key) {
                $key = $arg;
            }
        }
    }
    if (!$key) {
        $key = getenv('CRON_KEY') ?: '';
    }
}

$s = settings();
if (!$s || empty($s['cron_key']) || !hash_equals(trim((string)$s['cron_key']), trim((string)$key))) {
    http_response_code(403);
    header('Content-Type: text/plain');
    echo "Invalid cron key\n";
    if (PHP_SAPI === 'cli') echo "Received: {$key}\n";
    exit;
}

try {
    $result = CronGenerator::run(false);
    header('Content-Type: text/plain');
    echo "Status: {$result['status']}\nDrafts created: {$result['drafts_created']}\nTopics posted: {$result['topics_posted']}\n{$result['message']}\n";
} catch (Throwable $e) {
    db()->prepare('INSERT INTO cron_runs (status,message) VALUES (?,?)')->execute(['failed',$e->getMessage()]);
    http_response_code(500);
    header('Content-Type: text/plain');
    echo "Cron failed: {$e->getMessage()}\n";
}
