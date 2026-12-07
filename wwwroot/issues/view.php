<?php

/**
 * Issue Detail Page
 * Shows a single issue and its comments. Gated on admin/paid; IssueService then
 * decides whether this account's human actor may read the issue at all.
 * Cross-account attempts redirect to /projects/?msg=issue_not_found
 * (same response whether the issue doesn't exist or isn't owned — don't leak existence).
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
$pdo     = \Database\Base::getPDO($config);
$store   = new \Issues\PdoIssueStore($pdo);
$service = new \Issues\IssueService($store);

$caller = $store->humanCaller($user_id);
if ($caller === null) {
    header("Location: /projects/?msg=issue_not_found");
    exit;
}

try {
    $issue_id = \Input\Input::positiveId($mla_request->get, 'issue_id');
    $issue    = $service->detail($caller, $issue_id);
    // The page shows every comment it loads; no issue here is anywhere near 500.
    $comments = $service->comments($caller, $issue_id, new \Issues\Command\Paging(limit: 500))->items;
    // Done children too: the table is how you see what an umbrella issue finished.
    if ($issue->projectId < 1) {
        throw new \Issues\NotFoundException("Issue {$issue_id} has no project");
    }
    $children = $service->listIssues($caller, new \Issues\Command\ListIssues(
        projectId: $issue->projectId,
        parentIssueId: $issue_id,
        includeTerminal: true,
        paging: new \Issues\Command\Paging(limit: 200),
    ))->items;
    // The table opens sorted by id, as its header says.
    usort($children, fn ($a, $b): int => $a->issue->issueId <=> $b->issue->issueId);
} catch (\Input\InvalidInput | \Issues\NotFoundException | \Issues\AccessException) {
    header("Location: /projects/?msg=issue_not_found");
    exit;
}

// A parent the caller can't read just isn't linked; the issue itself still shows.
$parent = null;
if ($issue->parentIssueId !== null) {
    try {
        $parent = $service->detail($caller, $issue->parentIssueId);
    } catch (\Issues\NotFoundException | \Issues\AccessException) {
        $parent = null;
    }
}

$page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$page->setTemplate("layout/base.tpl.php");
$page->set("page_title", $issue->title . " - Meiso Gambare");

$inner_page = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$inner_page->setTemplate("issues/view.tpl.php");
$inner_page->set("issue", $issue);
$inner_page->set("comments", $comments);
$inner_page->set("children", $children);
$inner_page->set("parent", $parent);
$inner_page->set("statuses", $service->statuses());

// The Images card. What the last upload had to say is shown once.
$pictures    = \Issues\Images\ImageService::forConfig($config, $pdo);
$image_notes = \Issues\Images\PostedFiles::takeNotes($mla_request->session);
$image_strip = new \Template($config, $is_logged_in, $csrfProtect, $admin_count);
$image_strip->setTemplate("issues/image_strip.tpl.php");
$image_strip->set("images", $pictures->forIssue($caller, $issue_id));
$image_strip->set("can_write", $issue->canWrite && $pictures->enabled());
$image_strip->set("issue_id", $issue_id);
$image_strip->set("notes", $image_notes);
$image_strip->set("max_files", \Issues\Images\PostedFiles::MAX_PER_POST);
$image_strip->set("max_bytes", \Issues\Images\ImageCheck::MAX_BYTES);
$inner_page->set("image_strip", $image_strip->grabTheGoods());

if (isset($mla_request->get['msg']) && is_string($mla_request->get['msg'])) {
    $inner_page->set("msg", $mla_request->get['msg']);
}

$page->set("page_content", $inner_page->grabTheGoods());
$page->echoToScreen();
