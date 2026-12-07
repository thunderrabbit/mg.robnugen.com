<?php

/**
 * Repositories Index Page
 * Lists active repositories scoped to the logged-in user's account.
 * Admin or paid role required (matches /projects/ gating).
 */

declare(strict_types=1);

preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/prepend.php';

/**
 * Set up by prepend.php.
 *
 * @var \Config\Settings $config
 * @var \Auth\IsLoggedIn $is_logged_in
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

if (!$is_logged_in->isLoggedIn()) {
    header("Location: /login/");
    exit;
}
if (!$is_logged_in->isAdmin() && !$is_logged_in->isPaid()) {
    header("Location: /?msg=upgrade_required");
    exit;
}

$user_id = $is_logged_in->loggedInID();
$pdo = \Database\Base::getPDO($config);

$include_inactive = !empty($mla_request->get['include_inactive']);
$repositories = new \Issues\Repositories($pdo)->getRepositories($user_id, $include_inactive);

$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", "Repositories - Meiso Gambare");

$inner_page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner_page->setTemplate("repositories/index.tpl.php");
$inner_page->set("repositories", $repositories);
$inner_page->set("include_inactive", $include_inactive);
if (isset($mla_request->get['msg'])) {
    $inner_page->set("msg", $mla_request->get['msg']);
}

$page->set("page_content", $inner_page->grabTheGoods());
$page->echoToScreen();
