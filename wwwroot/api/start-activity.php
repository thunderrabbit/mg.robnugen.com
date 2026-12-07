<?php

/**
 * API Endpoint: Start Activity
 * Creates a new activity session (meditation, sleeping, etc.)
 */

declare(strict_types=1);

# Must include here because DH runs FastCGI
# Extract DreamHost project root: /home/username/domain.com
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

// Get JSON input
$input = \Field::jsonArray((string) file_get_contents('php://input'));

// Validate input
$activity_id = \Field::int($input, 'activity_id', 1); // Default to meditation
$todo_id = \Field::intOrNull($input, 'todo_id');
$intended_sec = \Field::int($input, 'intended_sec');
$timezone_iana = trim(\Field::string($input, 'timezone_iana'));
$start_local_dt = trim(\Field::string($input, 'start_local_dt'));

if ($intended_sec <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid intended_sec']);
    exit;
}

if (empty($timezone_iana)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing timezone_iana']);
    exit;
}

if (empty($start_local_dt)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing start_local_dt']);
    exit;
}

try {
    $pdo = \Database\Base::getPDO($config);
    $user_id = $is_logged_in->loggedInID();
    $is_admin = $is_logged_in->isAdmin();

    // The expired-timer sweep logs a completion of the linked todo and the
    // history pages show its title, so both ids must be the caller's own.
    if ($todo_id !== null && !new \ActivityTracking\Todo($pdo)->verifyOwnership($todo_id, $user_id)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Todo not found']);
        exit;
    }
    if (!new \ActivityTracking\Activity($pdo)->userMayUse($activity_id, $user_id)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Activity not found']);
        exit;
    }

    // Get or create timezone
    $timezoneHelper = new \ActivityTracking\Timezone($pdo);
    $timezone_id = $timezoneHelper->getTimezoneId($timezone_iana);

    // Start activity
    $activityHelper = new \ActivityTracking\ActivityKai($pdo);
    $ak_id = $activityHelper->startActivity(
        $user_id,
        $activity_id,
        $todo_id,
        $intended_sec,
        $timezone_id,
        $start_local_dt
    );

    // Store ak_id in session for later
    $mla_request->session['active_ak_id'] = $ak_id;

    // Generate session key for admin and paid users
    $session_key = null;
    $is_paid = $is_logged_in->isPaid();
    if ($is_admin || $is_paid) {
        $sessionKeyHelper = new \ActivityTracking\SessionKey($pdo);
        $session_key = $sessionKeyHelper->createSessionKey($ak_id);
    }

    $response = [
        'success' => true,
        'ak_id' => $ak_id,
        'message' => 'Activity started successfully'
    ];

    // Include session_key in response for admin and paid users
    if ($session_key !== null) {
        $response['session_key'] = $session_key;
    }

    http_response_code(201);
    echo json_encode($response);
} catch (\Exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to start activity'
    ]);
}
