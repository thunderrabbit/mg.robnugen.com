<?php

/**
 * Create Project Page
 * Displays the form on GET; handles creation on POST.
 * Admin/paid only. On success redirects to the new project's detail page.
 * Auto-joins the creator's human actor as RW member (matching the API's create flow).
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

$projects = new \Projects\ProjectService(new \Projects\PdoProjectStore(\Database\Base::getPDO($config)));
$caller   = $projects->humanCaller($is_logged_in->loggedInID());

$error = null;

if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
    if ($caller === null) {
        $error = "Your account has no human actor configured; contact admin.";
    } else {
        try {
            $project = $projects->create($caller, \Projects\Command\CreateProject::fromInput($mla_request->post));
            header("Location: /projects/view.php?project_id={$project->projectId}");
            exit;
        } catch (\Input\InvalidInput $e) {
            $error = ucfirst($e->getMessage()) . '.';
        } catch (\Issues\ConflictException $e) {
            $error = $e->getMessage() . ' in your account.';
        }
    }
}

$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", "Create Project - Meiso Gambare");

$inner = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner->setTemplate("projects/create.tpl.php");
if ($error !== null) {
    $inner->set("error", $error);
}
if (isset($mla_request->post['name'])) {
    $inner->set("form_name", $mla_request->post['name']);
}
if (isset($mla_request->post['description'])) {
    $inner->set("form_description", $mla_request->post['description']);
}

$page->set("page_content", $inner->grabTheGoods());
$page->echoToScreen();
