<?php

/**
 * Todo History Page
 * Lists completed todos with pagination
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

// Authentication Check - Allow admins and paid users only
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
$todoHelper = new \ActivityTracking\Todo($pdo);

// Pagination Logic
$page_num = isset($mla_request->get['page']) ? max(1, \Field::int($mla_request->get, 'page')) : 1;
$limit = 20;
$offset = ($page_num - 1) * $limit;

// Get history
$history = $todoHelper->getCompletedHistory($user_id, $limit, $offset);

// Prepare View
$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", "Todo History - Meiso Gambare");

$inner_page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner_page->setTemplate("todos/history.tpl.php");
$inner_page->set("history", $history);
$inner_page->set("current_page", $page_num);
$inner_page->set("has_more", count($history) === $limit); // Simple check, ideally check count+1

$page->set("page_content", $inner_page->grabTheGoods());
$page->echoToScreen();
