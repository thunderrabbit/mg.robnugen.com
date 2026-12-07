<?php

/**
 * Upcoming Todos Page
 * Lists future todos with pagination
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

// Get upcoming
$today = date('Y-m-d');
$upcoming = $todoHelper->getUpcomingTodos($user_id, $today, $limit, $offset);

// Merge in days-between todos with future next-due dates (first page only)
if ($page_num === 1) {
    $daysBetween = $todoHelper->getDaysBetweenTodos($user_id, $today);
    foreach ($daysBetween as $todo) {
        if ($todo['next_due_date'] > $today) {
            $upcoming[] = $todo;
        }
    }
    // Sort merged list by next_due_date / due_date
    usort($upcoming, function (array $a, array $b): int {
        $dateA = $a['next_due_date'] ?? $a['due_date'] ?? $a['do_dates'] ?? '';
        $dateB = $b['next_due_date'] ?? $b['due_date'] ?? $b['do_dates'] ?? '';
        return strcmp(\Field::toString($dateA), \Field::toString($dateB));
    });
}

// Prepare View
$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", "Upcoming Todos - Meiso Gambare");

$inner_page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner_page->setTemplate("todos/upcoming.tpl.php");
$inner_page->set("upcoming", $upcoming);
$inner_page->set("current_page", $page_num);
$inner_page->set("has_more", count($upcoming) === $limit);

$page->set("page_content", $inner_page->grabTheGoods());
$page->echoToScreen();
