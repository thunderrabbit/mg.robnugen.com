<?php

/**
 * Imports one FS facts answer read from STDIN as a single JSON object, the
 * one tools/ec2-sweep/sweep_fs.sh makes on Lemur 13 from what the server's
 * facts key printed:
 *
 *     {"answered_at_utc": "2026-12-05T23:24:22Z", "web_php": "8.1.2-1ubuntu2.29",
 *      "reboot_required": "yes", ..., "ssh_alias": "example-fs"}
 *
 * --dry-run does everything inside the transaction and rolls it back. Exits 1
 * with the reason on stderr when the answer is refused.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../classes/Mlaphp/Autoloader.php';
spl_autoload_register([new \Mlaphp\Autoloader(), 'load']);

$options = getopt('', ['dry-run']);
$dry_run = is_array($options) && array_key_exists('dry-run', $options);

try {
    $json = stream_get_contents(STDIN);
    $data = json_decode($json === false ? '' : $json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new \Inventory\SweepFormatException('STDIN should hold one JSON object');
    }
    $sweep = \Inventory\Fs\SweepPayload::fromArray($data);
    $result = new \Inventory\Fs\SweepImporter(\Database\Base::getPDO(\Config\Loader::load(dirname(__DIR__))))->import($sweep, $dry_run);
} catch (\JsonException | \Inventory\SweepFormatException | \Inventory\SweepRefusedException $e) {
    fwrite(STDERR, 'REFUSED: ' . $e->getMessage() . "\n");
    exit(1);
}

echo ($dry_run ? 'DRY RUN (rolled back)' : 'IMPORTED') . " FS answer of {$sweep->sshAlias} at {$sweep->answeredAtUtc} UTC: "
    . count($sweep->facts) . ' facts' . ($result['login_proven_now'] ? ', ssh login proven' : '') . "\n";
