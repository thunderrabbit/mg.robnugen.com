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
 * @var \Mlaphp\Request $mla_request
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 */

// This page is the ONLY place credentials are checked.
$login_error = '';
if (!$is_logged_in->isLoggedIn() && $mla_request->server['REQUEST_METHOD'] === 'POST') {
    $username = trim(\Field::string($mla_request->post, 'username'));
    $password = \Input\PasswordField::read($mla_request->post, 'pass');

    // prepend.php has already refused a POST without the CSRF token.
    $result = \Auth\LoginResult::BadCredentials;
    if ($username !== '' && $password !== '') {
        $result = $is_logged_in->attemptPasswordLogin($username, $password);
    }

    if ($result !== \Auth\LoginResult::Success) {
        // One message for every bad credential. Saying which half was wrong
        // tells a guesser which usernames exist. Throttling is the one thing
        // worth naming, so a real user knows waiting will help and retyping
        // will not.
        $login_error = match ($result) {
            \Auth\LoginResult::Throttled => "Too many failed logins. Wait "
                . intdiv(\Auth\LoginThrottle::WINDOW_SECONDS, 60) . " minutes and try again.",
            default => "Username or password incorrect.",
        };
    }
}

if ($is_logged_in->isLoggedIn()) {
    // We logged in.. yay!
    // Check if there's a return URL saved
    if (isset($mla_request->session['return_url'])) {
        $return_url = \Field::string($mla_request->session, 'return_url');
        unset($mla_request->session['return_url']); // Clear it
        // Only allow safe relative paths (must start with / but not //)
        if (!preg_match('#^/[^/]#', $return_url)) {
            $return_url = '/';
        }
    } else {
        // Default redirect based on user role
        // Admin and paid users go to dashboard (/), free users go to timer (/mg/)
        $return_url = ($is_logged_in->isAdmin() || $is_logged_in->isPaid()) ? '/' : '/mg/';
    }
    header(header: "Location: $return_url");
    exit;
} else {
    $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $page->setTemplate("layout/welcome_base.tpl.php");
    $page->set("page_title", "Log In - Meiso Gambare");

    // Get the inner content
    $inner_page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
    $inner_page->setTemplate("login/login_content.tpl.php");

    // Check if user just registered
    $show_success = isset($mla_request->get['registered']) && $mla_request->get['registered'] === '1';
    $inner_page->set("show_success_message", $show_success);
    $inner_page->set("login_error", $login_error);

    $page->set("page_content", $inner_page->grabTheGoods());

    $page->echoToScreen();
    exit;
}
