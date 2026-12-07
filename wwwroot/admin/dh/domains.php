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

$type = \Field::string($mla_request->get, 'type');
$php = \Field::string($mla_request->get, 'php');
\Inventory\AdminPage::render($config, $is_logged_in, $csrfProtect, $admin_count, 'admin/dh/domains.tpl.php', 'DreamHost domains', [
    'sweep' => $sweep,
    'filter_type' => $type,
    'filter_php' => $php,
    'filter_cert' => \Field::string($mla_request->get, 'cert') === 'problem',
    'domains' => $browse->domains($type === '' ? null : $type, $php === '' ? null : $php, \Field::string($mla_request->get, 'cert') === 'problem'),
]);
