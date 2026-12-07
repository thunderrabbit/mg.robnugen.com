<?php

declare(strict_types=1);

preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/prepend.php';

/**
 * Set up by prepend.php.
 *
 * @var \Config\Settings $config
 * @var \Auth\IsLoggedIn $is_logged_in
 * @var \PDO $mla_database
 * @var \Security\CSRFProtectaroo $csrfProtect
 * @var int $admin_count
 * @var \Mlaphp\Request $mla_request
 */

if (!$is_logged_in->isLoggedIn()) {
    $mla_request->session['return_url'] = '/settings/';
    header('Location: /login/');
    exit;
}

$user_id      = $is_logged_in->loggedInID();
$error_message   = '';
$success_message = '';
$new_api_key     = '';

if ($mla_request->server['REQUEST_METHOD'] === 'POST' && isset($mla_request->post['api_key_action'])) {
    $apiKeyHelper = new \Auth\ApiKey($mla_database);
    $errors = [];

    if ($mla_request->post['api_key_action'] === 'generate') {
        $label       = trim(\Field::string($mla_request->post, 'api_key_label'));
        $aiu_id      = \Field::int($mla_request->post, 'aiu_id') ?: null;
        try {
            $new_api_key = $apiKeyHelper->generateKey($user_id, $label, $aiu_id);
            $success_message = 'API key generated. Copy it now — it will not be shown again.';
        } catch (\RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    } elseif ($mla_request->post['api_key_action'] === 'create_agent') {
        $name = trim(\Field::string($mla_request->post, 'agent_name'));
        $description = trim(\Field::string($mla_request->post, 'agent_description'));
        if ($name === '') {
            $errors[] = 'Agent name is required.';
        } else {
            $perms = [];
            foreach (['can_read_inbox','can_write_inbox','can_read_todos','can_write_todos','can_read_sessions','can_write_sessions','can_read_emotions','can_write_emotions','can_ping_phone'] as $p) {
                $perms[$p] = isset($mla_request->post[$p]) ? 1 : 0;
            }
            // Pings go to Rob's own phone, so only an admin may grant them.
            if (!$is_logged_in->isAdmin()) {
                $perms['can_ping_phone'] = 0;
            }
            // This form offers no project permissions: an agent made here has none.
            $perms['can_read_project'] = 0;
            $perms['can_write_project'] = 0;
            $new_aiu_id = new \Auth\Actors($mla_database)->addAgent($user_id, $name, $description ?: null, $perms);

            // Auto-create self-referencing visibility row (can read own messages)
            $visibility = new \Inbox\Visibility($mla_database);
            $visibility->addOwnRow($new_aiu_id);

            // Create send-to visibility rows for selected actors
            $send_to = \Field::array($mla_request->post, 'can_send_to');
            if (!empty($send_to)) {
                foreach ($send_to as $peer_aiu_id) {
                    $peer_aiu_id = \Field::toInt($peer_aiu_id);
                    if (
                        $peer_aiu_id > 0
                        && $peer_aiu_id !== $new_aiu_id
                        && $apiKeyHelper->aiuBelongsToUser($peer_aiu_id, $user_id)
                    ) {
                        $visibility->addSendRow($new_aiu_id, $peer_aiu_id);
                    }
                }
            }

            $success_message = "Agent '$name' created (ID: $new_aiu_id).";
        }
    } elseif ($mla_request->post['api_key_action'] === 'assign_actor') {
        $key_id = \Field::int($mla_request->post, 'key_id');
        $aiu_id = \Field::int($mla_request->post, 'aiu_id');
        if ($key_id > 0 && $aiu_id > 0 && !$apiKeyHelper->aiuBelongsToUser($aiu_id, $user_id)) {
            $errors[] = 'That agent is not one of yours.';
        } elseif ($key_id > 0 && $aiu_id > 0) {
            $apiKeyHelper->assignActor($key_id, $user_id, $aiu_id);
            $success_message = 'Actor assigned to key.';
        }
    } elseif ($mla_request->post['api_key_action'] === 'revoke_connection') {
        $token_id = \Field::int($mla_request->post, 'token_id');
        if ($token_id > 0 && new \Auth\ConnectedApps($mla_database)->revoke($user_id, $token_id)) {
            $success_message = 'Connection revoked. That app must be authorized again.';
        } else {
            $errors[] = 'Could not revoke that connection.';
        }
    } elseif ($mla_request->post['api_key_action'] === 'revoke') {
        $key_id = \Field::int($mla_request->post, 'key_id');
        if ($key_id > 0 && $apiKeyHelper->revokeKey($key_id, $user_id)) {
            $success_message = 'API key revoked.';
        } else {
            $errors[] = 'Could not revoke key.';
        }
    }

    if (!empty($errors)) {
        $error_message = implode('<br>', array_map(htmlspecialchars(...), $errors));
    }
}

$apiKeyHelper     = new \Auth\ApiKey($mla_database);
$api_keys         = $apiKeyHelper->getKeysForUser($user_id);
$connected_apps   = new \Auth\ConnectedApps($mla_database)->listForUser($user_id);

// Fetch actors for this user (for agent management + key assignment dropdowns)
$actors = new \Auth\Actors($mla_database)->getActorRowsOldestFirst($user_id);

$credits_remaining = new \Billing\Credits($mla_database)->getRemaining($user_id);

$page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
$page->setTemplate('settings/index.tpl.php');
$page->set('error_message', $error_message);
$page->set('success_message', $success_message);
$page->set('new_api_key', $new_api_key);
$page->set('api_keys', $api_keys);
$page->set('connected_apps', $connected_apps);
$page->set('credits_remaining', $credits_remaining);
$page->set('actors', $actors);
$inner = $page->grabTheGoods();

$layout = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: $admin_count);
$layout->setTemplate('layout/base.tpl.php');
$layout->set('page_title', 'Settings - Meiso Gambare');
$layout->set('page_content', $inner);
$layout->echoToScreen();
