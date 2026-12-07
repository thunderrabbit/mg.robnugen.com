<?php

/**
 * Delete Todo Endpoint
 * Permanently deletes a todo and all its history with ownership verification
 */

declare(strict_types=1);

preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/prepend.php';

/**
 * Set up by prepend.php.
 *
 * @var \Config\Settings $config
 * @var \Auth\IsLoggedIn $is_logged_in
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

// Get todo_id from the POST body
// Only a POST changes anything: prepend.php checks its CSRF token, which a
// link or an image on another site cannot carry. A GET (an old bookmark,
// say) just goes back to the list.
if ($mla_request->server['REQUEST_METHOD'] !== 'POST') {
    header("Location: /todos/");
    exit;
}
$todo_id = \Field::intOrNull($mla_request->post, 'todo_id');

if (!$todo_id) {
    header("Location: /todos/?msg=invalid_todo");
    exit;
}

// Verify ownership and permanently delete
$success = $todoHelper->hardDeleteTodo($todo_id, $user_id);

// Check if this is an AJAX request
$isAjax = (!empty($mla_request->server['HTTP_X_REQUESTED_WITH']) && strtolower(\Field::string($mla_request->server, 'HTTP_X_REQUESTED_WITH')) == 'xmlhttprequest');

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success]);
    exit;
}

if ($success) {
    header("Location: /todos/?msg=todo_deleted");
    exit;
} else {
    header("Location: /todos/?msg=delete_failed");
    exit;
}
