<?php

/**
 * Creates a Stripe Checkout Session and redirects the user to Stripe.
 * POST only — called by the pricing page form.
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

if (!$is_logged_in->isLoggedIn()) {
    header('Location: /login/');
    exit;
}

if ($mla_request->server['REQUEST_METHOD'] !== 'POST') {
    header('Location: /billing/');
    exit;
}

$plan = $mla_request->post['plan'] ?? '';
if (!in_array($plan, ['developer', 'growth'], true)) {
    header('Location: /billing/');
    exit;
}

$user_id  = $is_logged_in->loggedInID();
$price_id = ($plan === 'growth') ? $config->stripe_price_growth : $config->stripe_price_developer;
$base_url = 'https://' . $config->domain_name;

$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD        => $config->stripe_secret_key . ':',
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'mode'                                 => 'subscription',
        'line_items[0][price]'                 => $price_id,
        'line_items[0][quantity]'              => 1,
        'client_reference_id'                  => $user_id,
        // metadata on the session (for checkout.session.completed)
        'metadata[plan]'                       => $plan,
        // metadata on the subscription (for invoice.payment_succeeded renewals)
        'subscription_data[metadata][plan]'    => $plan,
        'subscription_data[metadata][user_id]' => $user_id,
        'success_url'                          => $base_url . '/billing/success.php',
        'cancel_url'                           => $base_url . '/billing/',
    ]),
]);

$result    = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

$session = \Field::jsonArray((string) $result);

if ($http_code !== 200 || empty($session['url'])) {
    $stripe_error_msg = \Field::string(\Field::array($session, 'error'), 'message', 'unknown error');
    error_log("Stripe checkout error HTTP $http_code: $stripe_error_msg | price_id=$price_id | raw=" . $result);
    header('Location: /billing/?stripe_error=1');
    exit;
}

header('Location: ' . \Field::string($session, 'url'));
exit;
