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
 * @var \Database\DBExistaroo $dbExistaroo
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

if ($is_logged_in->isLoggedIn() && $is_logged_in->isAdmin()) {
    $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $page->setTemplate("admin/migrate_tables.tpl.php");
    $pending = $dbExistaroo->getPendingMigrations();
    $page->set(name: "pending_migrations", value: $pending);
    $page->set(name: "has_pending_migrations", value: !empty($pending));
    $inner = $page->grabTheGoods();

    $layout = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $layout->setTemplate("layout/base.tpl.php");
    $layout->set("page_title", "Admin Migrations");
    $layout->set("page_content", $inner);
    $layout->echoToScreen();
    exit;
} else {
    $mla_request->session['return_url'] = $mla_request->server['REQUEST_URI'];
    header(header: "Location: /login/");
    exit;
}
