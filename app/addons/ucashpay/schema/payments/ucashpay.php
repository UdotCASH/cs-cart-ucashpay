<?php
/**
 * CS-Cart payment processor schema for U.CASH Pay.
 *
 * Registers the redirect-to-hosted-checkout payment processor and points the
 * "process payment" button at the addon's frontend controller (mode=redirect).
 * The webhook URL lives on the controller too (mode=webhook).
 */

defined('BOOTSTRAP') or die('Access denied');

$schema['ucashpay'] = array(
    // 'C' = redirect-to-processor (the buyer leaves the store to pay, then returns).
    'processor'          => 'U.CASH Pay',
    'processor_script'   => 'ucashpay.php',
    'admin_template'     => 'ucashpay.tpl',
    'callback'           => 'N', // we use our own controller URL for the webhook
    'type'               => 'P', // P = person-to-payment processor
    'processor_category' => 'third_party',
    'return'             => 'R', // return from the processor on success

    // Where the buyer is sent to start paying.
    'submit_url'         => fn_url('payment_notification.redirect?payment=ucashpay'),

    // Extra fields shown in the payment method config form. The merchant pastes
    // the store Cloud token + Webhook secret here. Settings also live in addon.xml.
);

return $schema;
