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
 * @var \Database\DBExistaroo $dbExistaroo
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

if ($is_logged_in->isLoggedIn() && $is_logged_in->isAdmin()) {
    // Handle alert dismiss POST actions
    if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
        $action = $mla_request->post['action'] ?? '';
        if ($action === 'dismiss_alerts') {
            \Admin\OmgAlerts::dismissAll($mla_database);
            header('Location: /admin/');
            exit;
        } elseif ($action === 'dismiss_alert' && !empty($mla_request->post['omg_id'])) {
            \Admin\OmgAlerts::dismissOne($mla_database, \Field::int($mla_request->post, 'omg_id'));
            header('Location: /admin/');
            exit;
        }
    }

    $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $page->setTemplate("admin/index.tpl.php");
    $page->set(name: "site_version", value: SENTIMENTAL_VERSION);
    $page->set(name: "username", value: $is_logged_in->getLoggedInUsername());

    // Asked here because this is the served PHP; see Auth\Argon2id.
    $page->set(name: "password_hashing", value: \Auth\Argon2id::report());

    $pending = $dbExistaroo->getPendingMigrations();
    $page->set(name: "has_pending_migrations", value: !empty($pending));

    // Due notifications (mg #851), so a count higher than the migration list says why.
    $page->set(name: "due_notifications", value: new \Admin\Notifications($mla_database)->dueCount());

    $omg_alerts = \Admin\OmgAlerts::getUnread($mla_database);
    $page->set(name: "omg_alerts", value: $omg_alerts);
    $page->set(name: "csrf_token", value: $mla_request->session['csrf_token']);

    $inner = $page->grabTheGoods();

    $layout = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $layout->setTemplate("layout/base.tpl.php");
    $layout->set("page_title", "Admin Dashboard");
    $layout->set("page_content", $inner);
    $layout->echoToScreen();
    exit;
} else {
    // Check if user is logged in but not admin
    if ($is_logged_in->isLoggedIn()) {
        // Logged in but not admin - show error
        echo "<h1>Access Denied</h1>";
        echo "<p>You need administrator privileges to access this page.</p>";
        echo "<p>Logged in as: <strong>" . htmlspecialchars($is_logged_in->getLoggedInUsername()) . "</strong></p>";
        echo "<p><a href='/mg/'>Return to Meditation Timer</a></p>";
        echo "<form method='POST' action='/logout/'>" . $csrfProtect->field() . "<button type='submit'>Logout</button></form>";
        exit;
    }

    // Not logged in - save URL and redirect to login
    $mla_request->session['return_url'] = $mla_request->server['REQUEST_URI'];
    header(header: "Location: /login/");
    exit;
}
