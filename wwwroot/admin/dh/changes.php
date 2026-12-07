<?php

declare(strict_types=1);

# Must include here because DH runs FastCGI https://www.phind.com/search?cache=zfj8o8igbqvaj8cm91wp1b7k
# Extract DreamHost project root: /home/username/domain.com
preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/prepend.php';

/**
 * Set up by prepend.php.
 *
 * @var \Config\Settings $config
 * @var \Auth\IsLoggedIn $is_logged_in
 * @var \PDO $mla_database
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

\Inventory\AdminPage::guard($is_logged_in, $mla_request);
$browse = new \Inventory\Browse($mla_database);
$sweep = $browse->latestSweep();

$wanted = \Field::int($mla_request->get, 'dh_sweep_id', $sweep['id'] ?? 0);
\Inventory\AdminPage::render($config, $is_logged_in, $csrfProtect, $admin_count, 'admin/dh/changes.tpl.php', 'DreamHost changes', [
    'sweep' => $sweep,
    'sweeps' => $browse->sweeps(),
    'chosen' => $wanted,
    'changes' => $wanted > 0 ? $browse->changes($wanted) : [],
]);
