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

$domain = $browse->domain(\Field::int($mla_request->get, 'dh_domain_id'));
if ($domain === null) {
    http_response_code(404);
    exit('No such domain.');
}
$domain_id = \Field::int($domain, 'dh_domain_id');
\Inventory\AdminPage::render($config, $is_logged_in, $csrfProtect, $admin_count, 'admin/dh/domain.tpl.php', 'DreamHost domain', [
    'sweep' => $sweep,
    'domain' => $domain,
    'sites' => $browse->domainSites($domain_id),
    'standards_sites' => new \Inventory\Standards\Board($mla_database)->sitesOnDomain($domain_id),
    'certs' => $browse->domainCerts($domain_id),
    'registrations' => $browse->domainRegistrations($domain_id),
]);
