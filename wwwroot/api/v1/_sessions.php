<?php

/**
 * Session endpoints — included by index.php, not directly accessible.
 *
 * GET    /api/v1/sessions                         list sessions
 * POST   /api/v1/sessions                         start a session  (costs 1 credit)
 * POST   /api/v1/sessions/backfill                create a past session with start/end times (costs 1 credit)
 * GET    /api/v1/sessions/{ak_id}                 get single session
 * PATCH  /api/v1/sessions/{ak_id}/stop            stop a session (server computes duration)
 * DELETE /api/v1/sessions/{ak_id}                 delete a session
 *
 * Variables from index.php: $pdo, $auth_user_id, $auth_key_id (null for Bearer callers), $auth_token_id (Bearer callers only), $method, $path
 */

declare(strict_types=1);

/**
 * Set up by index.php, which includes this file.
 *
 * @var \PDO $pdo
 * @var int $auth_user_id
 * @var ?int $auth_key_id
 * @var ?int $auth_token_id
 * @var array<string, mixed> $auth_actor
 * @var \Auth\Guards $guards
 * @var \Auth\TodoGrants $todo_grants
 * @var string $method
 * @var string $path
 * @var \Mlaphp\Request $mla_request
 */

// Permission: agent_inbox_user.can_read_sessions
if ($method === 'GET' && !$auth_actor['can_read_sessions']) {
    http_response_code(403);
    echo json_encode(['error' => 'This API key does not have permission to read sessions']);
    exit;
}
// Permission: agent_inbox_user.can_write_sessions
if ($method !== 'GET' && !$auth_actor['can_write_sessions']) {
    http_response_code(403);
    echo json_encode(['error' => 'This API key does not have permission to modify sessions']);
    exit;
}

$ak_id      = null;
$sub_action = null;
$is_backfill = ($path === '/sessions/backfill');

if (!$is_backfill) {
    if (preg_match('#^/sessions/(\d+)/(\w+)$#', $path, $m)) {
        $ak_id      = (int)$m[1];
        $sub_action = $m[2];
    } elseif (preg_match('#^/sessions/(\d+)$#', $path, $m)) {
        $ak_id = (int)$m[1];
    }
}

$activityHelper = new \ActivityTracking\ActivityKai($pdo);

// ── GET /sessions ─────────────────────────────────────────────────────────────

if ($method === 'GET' && $ak_id === null && !$is_backfill) {
    $from        = $mla_request->get['from'] ?? null;
    $to          = $mla_request->get['to']   ?? null;
    $activity_id = \Field::intOrNull($mla_request->get, 'activity_id');
    $is_active   = \Field::intOrNull($mla_request->get, 'is_active');
    $limit       = min(\Field::int($mla_request->get, 'limit', 20), 50);
    $offset      = max(\Field::int($mla_request->get, 'offset'), 0);

    $sessions = new \ActivityTracking\ActivityKai($pdo)->getFilteredSessions(
        $auth_user_id,
        $from ? \Field::toString($from) : null,
        $to ? \Field::toString($to) : null,
        $activity_id ?: null,
        $is_active,
        $limit,
        $offset
    );

    echo json_encode(['sessions' => $sessions]);
    exit;
}

// ── GET /sessions/{ak_id} ────────────────────────────────────────────────────

if ($method === 'GET' && $ak_id !== null && $sub_action === null) {
    $session = new \ActivityTracking\ActivityKai($pdo)->getSessionWithElapsed($ak_id, $auth_user_id);

    if ($session === null) {
        http_response_code(404);
        echo json_encode(['error' => 'Session not found']);
        exit;
    }

    echo json_encode(['session' => $session]);
    exit;
}

// ── POST /sessions/backfill ──────────────────────────────────────────────────

if ($method === 'POST' && $is_backfill) {
    $input        = \Field::jsonArray((string) file_get_contents('php://input'));
    $activity_id  = \Field::int($input, 'activity_id', 1);
    if (!new \ActivityTracking\Activity($pdo)->userMayUse($activity_id, $auth_user_id)) {
        http_response_code(404);
        echo json_encode(['error' => 'Activity not found or access denied']);
        exit;
    }
    $grant_verdict = $guards->isLimited($auth_actor)
        ? $guards->activity($auth_actor, $activity_id, $todo_grants->activityIds(\Field::int($auth_actor, 'aiu_id')))
        : null;
    if ($grant_verdict !== null) {
        http_response_code($grant_verdict['code']);
        echo json_encode(['error' => $grant_verdict['error']]);
        exit;
    }
    $timezone_str = trim(\Field::string($input, 'timezone', 'UTC'));
    $start_time   = trim(\Field::string($input, 'start_time'));
    $end_time     = trim(\Field::string($input, 'end_time'));

    if (!$start_time || !$end_time) {
        http_response_code(400);
        echo json_encode(['error' => 'start_time and end_time are required']);
        exit;
    }

    // Validate timezone
    try {
        $tz = new DateTimeZone($timezone_str);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid timezone: ' . $timezone_str]);
        exit;
    }

    // Parse start and end times
    try {
        $dtStart = new DateTime($start_time, $tz);
        $dtEnd   = new DateTime($end_time, $tz);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid datetime format: ' . $e->getMessage()]);
        exit;
    }

    $actual_sec = $dtEnd->getTimestamp() - $dtStart->getTimestamp();
    if ($actual_sec <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'end_time must be after start_time']);
        exit;
    }

    $start_local_dt = $dtStart->format('Y-m-d H:i:s');

    // A retried backfill returns the first session: no duplicate, no charge.
    $existing_ak_id = $activityHelper->findBackfill($auth_user_id, $activity_id, $start_local_dt, $actual_sec);
    if ($existing_ak_id !== null) {
        $existing_key = new \ActivityTracking\SessionKey($pdo)->keyFor($existing_ak_id);
        http_response_code(200);
        echo json_encode([
            'session' => array_filter([
                'ak_id'          => $existing_ak_id,
                'activity_id'    => $activity_id,
                'start_local_dt' => $start_local_dt,
                'timezone'       => $timezone_str,
                'actual_sec'     => $actual_sec,
                'is_active'      => false,
                'session_key'    => $existing_key,
            ], static fn(string|int|false|null $v): bool => $v !== null),
        ]);
        exit;
    }

    \Auth\ApiGate::requireCredit($pdo, $auth_user_id, $auth_key_id, $path, $auth_token_id);

    $timezoneHelper = new \ActivityTracking\Timezone($pdo);
    $timezone_id    = $timezoneHelper->getTimezoneId($timezone_str);

    // Create the session with start time
    $new_ak_id = $activityHelper->startActivity(
        $auth_user_id,
        $activity_id,
        null,
        $actual_sec,        // intended_sec = actual_sec for backfills
        $timezone_id,
        $start_local_dt
    );

    // Immediately stop it with the computed duration
    $activityHelper->stopActivity($new_ak_id, $auth_user_id, $actual_sec, 0);

    // Generate session key
    $sessionKeyHelper = new \ActivityTracking\SessionKey($pdo);
    $session_key = $sessionKeyHelper->createSessionKey($new_ak_id);

    http_response_code(201);
    echo json_encode([
        'session' => [
            'ak_id'          => $new_ak_id,
            'activity_id'    => $activity_id,
            'start_local_dt' => $start_local_dt,
            'timezone'       => $timezone_str,
            'actual_sec'     => $actual_sec,
            'is_active'      => false,
            'session_key'    => $session_key,
        ],
    ]);
    exit;
}

// ── POST /sessions ───────────────────────────────────────────────────────────

if ($method === 'POST' && $ak_id === null) {
    $input        = \Field::jsonArray((string) file_get_contents('php://input'));
    $activity_id  = \Field::int($input, 'activity_id', 1);
    if (!new \ActivityTracking\Activity($pdo)->userMayUse($activity_id, $auth_user_id)) {
        http_response_code(404);
        echo json_encode(['error' => 'Activity not found or access denied']);
        exit;
    }
    $grant_verdict = $guards->isLimited($auth_actor)
        ? $guards->activity($auth_actor, $activity_id, $todo_grants->activityIds(\Field::int($auth_actor, 'aiu_id')))
        : null;
    if ($grant_verdict !== null) {
        http_response_code($grant_verdict['code']);
        echo json_encode(['error' => $grant_verdict['error']]);
        exit;
    }
    $timezone_str = trim(\Field::string($input, 'timezone', 'UTC'));
    $intended_sec = \Field::int($input, 'intended_sec');

    // Validate timezone using PHP's DateTimeZone (handles America/New_York etc.)
    try {
        $tz             = new DateTimeZone($timezone_str);
        $dt             = new DateTime('now', $tz);
        $start_local_dt = $dt->format('Y-m-d H:i:s');
    } catch (Exception) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid timezone: ' . $timezone_str]);
        exit;
    }

    \Auth\ApiGate::requireCredit($pdo, $auth_user_id, $auth_key_id, $path, $auth_token_id);

    $timezoneHelper = new \ActivityTracking\Timezone($pdo);
    $timezone_id    = $timezoneHelper->getTimezoneId($timezone_str);

    $new_ak_id = $activityHelper->startActivity(
        $auth_user_id,
        $activity_id,
        null,           // todo_id: not applicable for agent use
        $intended_sec,
        $timezone_id,
        $start_local_dt
    );

    // Generate session key so the dashboard can link to /mg/{key}
    $sessionKeyHelper = new \ActivityTracking\SessionKey($pdo);
    $session_key = $sessionKeyHelper->createSessionKey($new_ak_id);

    http_response_code(201);
    echo json_encode([
        'session' => [
            'ak_id'          => $new_ak_id,
            'activity_id'    => $activity_id,
            'start_local_dt' => $start_local_dt,
            'timezone'       => $timezone_str,
            'intended_sec'   => $intended_sec,
            'is_active'      => true,
            'session_key'    => $session_key,
        ],
    ]);
    exit;
}

// ── PATCH /sessions/{ak_id}/stop ─────────────────────────────────────────────

if ($method === 'PATCH' && $ak_id !== null && $sub_action === 'stop') {
    // A limited actor may only stop sessions of an activity it was granted.
    // A session that isn't the user's has no activity here and falls through
    // to the 409 below.
    $stop_activity_id = $guards->isLimited($auth_actor)
        ? $activityHelper->activityIdOf($ak_id, $auth_user_id)
        : null;
    if ($stop_activity_id !== null) {
        $grant_verdict = $guards->activity(
            $auth_actor,
            $stop_activity_id,
            $todo_grants->activityIds(\Field::int($auth_actor, 'aiu_id'))
        );
        if ($grant_verdict !== null) {
            http_response_code($grant_verdict['code']);
            echo json_encode(['error' => $grant_verdict['error']]);
            exit;
        }
    }

    // Fetch elapsed seconds atomically — also confirms session is active
    $elapsed = new \ActivityTracking\ActivityKai($pdo)->elapsedSecOf($ak_id, $auth_user_id);

    if ($elapsed === null) {
        http_response_code(409);
        echo json_encode(['error' => 'Session not found, already stopped, or not yours']);
        exit;
    }

    $actual_sec = max(0, $elapsed);
    $activityHelper->stopActivity($ak_id, $auth_user_id, $actual_sec, 0);

    echo json_encode([
        'session' => [
            'ak_id'      => $ak_id,
            'actual_sec' => $actual_sec,
            'is_active'  => false,
        ],
    ]);
    exit;
}

// ── DELETE /sessions/{ak_id} ─────────────────────────────────────────────────

if ($method === 'DELETE' && $ak_id !== null && $sub_action === null) {
    if (!$activityHelper->verifyOwnership($ak_id, $auth_user_id)) {
        http_response_code(404);
        echo json_encode(['error' => 'Session not found']);
        exit;
    }

    $activityHelper->deleteActivity($ak_id, $auth_user_id);
    http_response_code(204);
    exit;
}

// ── Fallthrough ───────────────────────────────────────────────────────────────

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
