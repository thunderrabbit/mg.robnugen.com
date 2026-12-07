<?php

/**
 * API Endpoint: List Fully Completed Todos
 * Returns fully completed todos (nth >= target_count)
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

header('Content-Type: application/json');

// Require authentication
if (!$is_logged_in->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

// Get pagination parameters
$limit = min(\Field::int($mla_request->get, 'limit', 10), 50); // Max 50 per page
$offset = max(\Field::int($mla_request->get, 'offset'), 0);

try {
    $pdo = \Database\Base::getPDO($config);
    $user_id = $is_logged_in->loggedInID();
    $todoHelper = new \ActivityTracking\Todo($pdo);

    $completed_todos = $todoHelper->getFullyCompletedHistory($user_id, $limit, $offset);

    // Get total count for pagination (rough optimization: query count separately)
    $totalCount = $todoHelper->getFullyCompletedCount($user_id);

    echo json_encode([
        'success' => true,
        'completed_sessions' => $completed_todos, // Keep same key for easier JS migration, or rename? Plan said completed_todos. Let's use completed_todos.
        'total_count' => $totalCount,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => ($offset + $limit) < $totalCount
    ]);
} catch (\Exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to retrieve completed todos'
    ]);
}
