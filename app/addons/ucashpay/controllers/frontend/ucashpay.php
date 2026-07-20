<?php
/**
 * U.CASH Pay for CS-Cart payment flow controller.
 *
 * Three modes:
 *   - mode=redirect : create a pay.u.cash checkout via the SDK and redirect the buyer.
 *   - mode=return   : the buyer comes back from pay.u.cash after paying.
 *   - mode=webhook  : verify the signed settlement webhook and mark the order Complete.
 *
 * The plugin reads its settings (cloud_token, webhook_secret, base_url) from
 * Tygh::$app['addons']['ucashpay'] and looks the order up via fn_get_order_data().
 */

use Tygh\Registry;
use Tygh\Tygh;

defined('BOOTSTRAP') or die('Access denied');

require_once __DIR__ . '/../PayUCashIntegration.php';

/** @var string $mode CS-Cart dispatch mode (redirect | return | webhook). */
$mode = isset($_REQUEST['mode']) ? $_REQUEST['mode'] : 'redirect';

/** Read addon settings (cloud_token, webhook_secret, base_url, debug). */
$settings        = Registry::ifGet('addons.ucashpay', array());
$cloud_token     = isset($settings['cloud_token'])     ? trim($settings['cloud_token'])     : '';
$webhook_secret  = isset($settings['webhook_secret'])  ? trim($settings['webhook_secret'])  : '';
$base_url        = isset($settings['base_url'])        ? trim($settings['base_url'])        : 'https://pay.u.cash';
$ucashpay_debug  = !empty($settings['debug']) && $settings['debug'] !== 'N';

/**
 * Settings fallback: the webhook callback runs with no cart session, so the
 * addon settings array may be empty. Pull the rows directly from ?:settings_objects.
 */
if ($cloud_token === '') {
    $cloud_token    = (string) db_get_field("SELECT value FROM ?:settings_objects WHERE name = 'cloud_token' AND section_id IN (SELECT section_id FROM ?:settings_sections WHERE name = 'ucashpay')");
    $webhook_secret = (string) db_get_field("SELECT value FROM ?:settings_objects WHERE name = 'webhook_secret' AND section_id IN (SELECT section_id FROM ?:settings_sections WHERE name = 'ucashpay')");
    $base_url       = (string) db_get_field("SELECT value FROM ?:settings_objects WHERE name = 'base_url' AND section_id IN (SELECT section_id FROM ?:settings_sections WHERE name = 'ucashpay')");
    if ($base_url === '') { $base_url = 'https://pay.u.cash'; }
}

/** Helper: write to a debug file next to the controller when debug is on. */
function ucashpay_log($message, $enabled) {
    if (!$enabled) { return; }
    $line = date('c') . ' ' . (is_string($message) ? $message : json_encode($message));
    @file_put_contents(__DIR__ . '/ucashpay_debug.txt', $line . PHP_EOL, FILE_APPEND);
}

/** Normalize the admin URL into a scheme + host (strip /admin.php etc.). */
function ucashpay_normalize_url($raw) {
    $url = rtrim(trim((string) $raw), '/');
    $url = preg_replace('#/(admin|ajax|api)\.php$#i', '', $url);
    return $url !== '' ? $url : 'https://pay.u.cash';
}

// ============================================================================
// mode=redirect : create checkout + send the buyer to the hosted pay.u.cash page.
// ============================================================================
if ($mode === 'redirect') {
    $order_id = isset($_REQUEST['order_id']) ? (int) $_REQUEST['order_id'] : 0;
    if ($order_id <= 0) {
        die('U.CASH Pay: missing order_id.');
    }
    $order = fn_get_order_data($order_id, Tygh::$app['session']['auth']);
    if (empty($order)) {
        die('U.CASH Pay: order not found.');
    }

    $amount   = isset($order['total']) ? $order['total'] : 0;
    $currency = isset($order['secondary_currency']) ? $order['secondary_currency'] : (Registry::get('settings.Appearance.cart_currency') ?: CART_PRIMARY_CURRENCY);

    $sdk = new PayUCashIntegration($cloud_token, ucashpay_normalize_url($base_url));

    $return_url = fn_url('payment_notification.return?payment=ucashpay&order_id=' . $order_id, 'C', 'current');
    $r = $sdk->createCheckout(
        (string) $amount,
        (string) $currency,
        (string) $order_id,
        'Order #' . $order_id,
        $return_url
    );

    ucashpay_log(['createCheckout' => $r, 'order_id' => $order_id], $ucashpay_debug);
    if (!$r['ok']) {
        die('U.CASH Pay: could not create the checkout. ' . $r['error']);
    }

    // Remember the pay.u.cash transaction id against the order for reconciliation.
    if (!empty($r['transaction_id'])) {
        db_query('UPDATE ?:orders SET payment_details = ?s WHERE order_id = ?i', (string) $r['transaction_id'], $order_id);
    }

    fn_redirect($r['payment_url'], true);
}

// ============================================================================
// mode=return : the buyer is sent back here by pay.u.cash. Show the order receipt;
// the real payment confirmation lands on mode=webhook.
// ============================================================================
if ($mode === 'return') {
    $order_id = isset($_REQUEST['order_id']) ? (int) $_REQUEST['order_id'] : 0;
    if (fn_check_payment_script('ucashpay.php', $order_id, $area) || $order_id > 0) {
        fn_order_placement_routines('route', $order_id);
    }
    fn_redirect(fn_url('checkout.checkout'), true);
}

// ============================================================================
// mode=webhook : verify the signed settlement webhook, then mark the order paid.
// ============================================================================
if ($mode === 'webhook') {
    $raw        = file_get_contents('php://input');
    $sig_header = isset($_SERVER['HTTP_X_WEBHOOK_SIGNATURE']) ? $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] : '';

    $sdk = new PayUCashIntegration($cloud_token, ucashpay_normalize_url($base_url));
    $r   = $sdk->verifyWebhook($raw, $sig_header, $webhook_secret);

    if (!$r['verified']) {
        ucashpay_log(['webhook_failed' => $r['error']], $ucashpay_debug);
        fn_echo('Invalid webhook signature');
        die(400); // CS-Cart: a non-zero exit + echo to the response.
    }

    $txn        = isset($r['transaction']) ? $r['transaction'] : array();
    $order_id   = isset($txn['external_reference']) ? (int) $txn['external_reference'] : 0;
    $txn_id     = isset($txn['id']) ? (int) $txn['id'] : 0;
    $amount     = isset($txn['amount_fiat']) ? (float) $txn['amount_fiat'] : 0;
    $currency   = isset($txn['currency']) ? strtoupper((string) $txn['currency']) : '';

    if ($order_id <= 0) {
        ucashpay_log(['webhook_bad_external_reference' => $txn], $ucashpay_debug);
        fn_echo('Missing order reference');
        return;
    }

    $order = fn_get_order_data($order_id, Tygh::$app['session']['auth']);
    if (empty($order)) {
        ucashpay_log(['webhook_order_missing' => $order_id], $ucashpay_debug);
        fn_echo('Order not found');
        return;
    }

    // Reconciliation: currency + amount must match the stored order.
    $order_currency = isset($order['secondary_currency']) ? strtoupper((string) $order['secondary_currency']) : '';
    if ($currency !== '' && $order_currency !== '' && $currency !== $order_currency) {
        ucashpay_log(['webhook_currency_mismatch' => [$order_currency, $currency]], $ucashpay_debug);
        fn_echo('Currency mismatch');
        return;
    }
    if ((float) $order['total'] > $amount + 0.01) {
        ucashpay_log(['webhook_amount_low' => [$order['total'], $amount]], $ucashpay_debug);
        fn_echo('Amount below order total');
        return;
    }

    // Idempotency: a webhook replay must not double-credit. The order is already Complete.
    if (isset($order['status']) && $order['status'] === STATUS_COMPLETED) {
        ucashpay_log(['webhook_already_complete' => $order_id], $ucashpay_debug);
        fn_echo('OK'); // 200 so pay.u.cash does not retry.
        return;
    }

    fn_change_order_status($order_id, STATUS_COMPLETED);
    fn_update_order_payment_info($order_id, array(
        'U.CASH Pay transaction' => (string) $txn_id,
    ));

    ucashpay_log(['webhook_marked_complete' => $order_id], $ucashpay_debug);
    fn_echo('OK');
    return;
}

// Fallback (no mode): go home.
fn_redirect(fn_url(''), true);
