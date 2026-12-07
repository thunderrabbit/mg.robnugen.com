<?php

/**
 * Create Repository Page
 * Displays the form on GET; handles creation on POST.
 * Admin/paid + human-only. The API (POST /repositories/create) is narrower:
 * a human key on an admin account, or an actor with can_write_repos.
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

$has_human = new \Auth\Actors($pdo)->hasHumanActor($user_id);

$error = null;

if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
    if (!$has_human) {
        $error = "Your account has no human actor configured; contact admin.";
    } else {
        $name           = trim(\Field::string($mla_request->post, 'name'));
        $url            = trim(\Field::string($mla_request->post, 'url'));
        $default_branch = trim(\Field::string($mla_request->post, 'default_branch')) ?: 'main';

        if ($name === '') {
            $error = "Name is required.";
        } elseif (mb_strlen($name) > 100) {
            $error = "Name must be 100 characters or fewer.";
        } elseif ($url !== '' && mb_strlen($url) > 500) {
            $error = "URL must be 500 characters or fewer.";
        } elseif (mb_strlen($default_branch) > 100) {
            $error = "Default branch must be 100 characters or fewer.";
        } else {
            $repositories = new \Issues\Repositories($pdo);
            if ($repositories->repoIdOfName($user_id, $name) !== null) {
                $error = "A repository named '" . htmlspecialchars($name) . "' already exists in your account.";
            } else {
                $repositories->addRepository($user_id, $name, $url !== '' ? $url : null, $default_branch);
                header("Location: /repositories/?msg=repository_created");
                exit;
            }
        }
    }
}

$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", "Create Repository - Meiso Gambare");

$inner = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner->setTemplate("repositories/create.tpl.php");
$inner->set("has_human", $has_human);
if ($error !== null) {
    $inner->set("error", $error);
}
if (isset($mla_request->post['name'])) {
    $inner->set("form_name", $mla_request->post['name']);
}
if (isset($mla_request->post['url'])) {
    $inner->set("form_url", $mla_request->post['url']);
}
if (isset($mla_request->post['default_branch'])) {
    $inner->set("form_default_branch", $mla_request->post['default_branch']);
}

$page->set("page_content", $inner->grabTheGoods());
$page->echoToScreen();
