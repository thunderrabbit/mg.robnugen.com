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
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

$debugLevel = \Field::int($mla_request->get, 'debug');
if ($debugLevel > 0) {
    echo "<pre>Debug Level: $debugLevel</pre>";
}

$uri = parse_url(\Field::string($mla_request->server, 'REQUEST_URI', '/'), PHP_URL_PATH);

// Check if we're at the root
if ($uri === '/' || $uri === '' || $uri === '/index.php') {
    if ($is_logged_in->isLoggedIn() && $is_logged_in->isAdmin()) {
        // Admin users - show admin dashboard
        $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $page->setTemplate("layout/base.tpl.php");
        $page->set("page_title", "Dashboard - Meiso Gambare");

        // Get the dashboard content
        $inner_page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $inner_page->setTemplate("dashboard/paid_dashboard.tpl.php");
        $inner_page->set("is_admin", true);
        if (isset($mla_request->get['msg'])) {
            $inner_page->set("msg", $mla_request->get['msg']);
        }
        $page->set("page_content", $inner_page->grabTheGoods());

        $page->echoToScreen();
        exit;
    } elseif ($is_logged_in->isLoggedIn() && $is_logged_in->isPaid()) {
        // Paid users - show user dashboard (no admin link)
        $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $page->setTemplate("layout/base.tpl.php");
        $page->set("page_title", "Dashboard - Meiso Gambare");

        // Get the dashboard content
        $inner_page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $inner_page->setTemplate("dashboard/paid_dashboard.tpl.php");
        $inner_page->set("is_admin", false);
        if (isset($mla_request->get['msg'])) {
            $inner_page->set("msg", $mla_request->get['msg']);
        }
        $page->set("page_content", $inner_page->grabTheGoods());

        $page->echoToScreen();
        exit;
    } else {
        // Anonymous or free users - show welcome page
        $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $page->setTemplate("layout/welcome_base.tpl.php");
        $page->set("page_title", "Meiso Gambare - Meditation Timer");

        // Get the welcome content
        $inner_page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
        $inner_page->setTemplate("welcome.tpl.php");
        $inner_page->set("is_logged_in", $is_logged_in->isLoggedIn());
        $inner_page->set("is_admin", $is_logged_in->isAdmin());
        $page->set("page_content", $inner_page->grabTheGoods());

        $page->echoToScreen();
        exit;
    }
}
// Otherwise, let them access /admin/, /profile/, /mg/, etc.
