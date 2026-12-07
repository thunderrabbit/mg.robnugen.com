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

if (!$is_logged_in->isLoggedIn()) {
    $mla_request->session['return_url'] = $mla_request->server['REQUEST_URI'];
    header("Location: /login/");
    exit;
}

$error_message = '';
$success_message = '';

// prepend.php has already rejected any POST without the CSRF token.
if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
    $action = $mla_request->post['action'] ?? '';
    if ($action === 'revoke') {
        $cookie_id = $mla_request->post['cookie_id'] ?? '';
        if (is_string($cookie_id) && ctype_digit($cookie_id) && $is_logged_in->revokeDevice((int) $cookie_id)) {
            $success_message = "Signed that device out.";
        } else {
            $error_message = "That device was already signed out.";
        }
    } elseif ($action === 'revoke_others') {
        $revoked = $is_logged_in->revokeOtherSessions();
        $success_message = "Signed out {$revoked} other " . ($revoked === 1 ? "device" : "devices") . ".";
    } elseif ($action === 'rename') {
        // Only this browser's own row: the form carries no device id, and
        // renameThisDevice() scopes to the cookie in hand (mg 0.57.0 review).
        $name = \Auth\DeviceName::clean(\Field::string($mla_request->post, 'device_name'));
        if (!$is_logged_in->renameThisDevice($name)) {
            $error_message = "Could not find this device to name it.";
        } elseif ($name === null) {
            $success_message = "Cleared this device's name.";
        } else {
            $success_message = "Named this device \"{$name}\".";
        }
    }
}

// ?rename=1 opens this device's rename form for a browser without JavaScript;
// with it, clicking the name opens the form in place.
$renaming = \Field::string($mla_request->get, 'rename') !== '';

$page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
$page->setTemplate("profile/devices.tpl.php");
$page->set("devices", $is_logged_in->devices());
$page->set("now", new \DateTimeImmutable());
$page->set("renaming", $renaming);
$page->set("error_message", $error_message);
$page->set("success_message", $success_message);

$inner = $page->grabTheGoods();

$layout = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
$layout->setTemplate("layout/base.tpl.php");
$layout->set("username", $is_logged_in->getLoggedInUsername());
$layout->set("page_title", "Signed-in Devices");
$layout->set("page_content", $inner);
$layout->echoToScreen();
