<?php

/**
 * Stripe webhook receiver.
 *
 * Called by Stripe's servers — do NOT include prepend.php (no session,
 * no cookie auth, no browser redirect logic).
 *
 * Register this URL in the Stripe dashboard:
 *   https://mg.robnugen.com/billing/webhook.php
 *
 * Events to enable:
 *   checkout.session.completed
 *   invoice.payment_succeeded
 */

declare(strict_types=1);

// Bootstrap without prepend.php (same pattern as login/register.php)
preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
$project_root = $matches[1];

include_once $project_root . '/classes/Mlaphp/Autoloader.php';
$autoloader = new \Mlaphp\Autoloader();
spl_autoload_register($autoloader->load(...));

// prepend.php makes the same check; this page runs without it. Below the
// floor Stripe gets a 503 and retries, which is the right outcome there.
\Version\Php::requireFloor();

// Errors go to the log, as in prepend.php. Only Stripe reads this response,
// so $display_errors is not consulted: an uncaught error is a logged line
// and a 500, which Stripe retries.
\Security\ErrorOutput::hide();

// A config that does not load is an uncaught EConfigInvalid: a logged line
// naming the key, and a 500, which Stripe retries.
$config = \Config\Loader::load($project_root);
$pdo    = \Database\Base::getPDO($config);
$mla_request = new \Mlaphp\Request();

// ── Verify signature before reading payload ───────────────────────────────────

$payload    = (string) file_get_contents('php://input');
$sig_header = \Field::string($mla_request->server, 'HTTP_STRIPE_SIGNATURE');

if (!\Billing\StripeWebhook::verifySignature($payload, $sig_header, $config->stripe_webhook_secret)) {
    http_response_code(400);
    exit;
}

// ── Parse and dispatch ────────────────────────────────────────────────────────

$event = \Field::jsonArray($payload);

if (!$event || !isset($event['type'])) {
    http_response_code(400);
    exit;
}

try {
    $handler = new \Billing\StripeWebhook($pdo);
    $handler->handle($event);
    http_response_code(200);
    echo json_encode(['received' => true]);
} catch (\Exception) {
    // Return 500 so Stripe retries the event
    http_response_code(500);
    exit;
}
