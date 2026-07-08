<?php
/**
 * Plugin Name:       DigitalPaye — Online Donations
 * Plugin URI:        https://digitalpaye.com
 * Description:       Collect donations with DigitalPaye — Orange Money, MTN Mobile Money & Moov Money. Côte d'Ivoire (XOF / F CFA).
 * Version:           1.0.1
 * Author:            DigitalPaye Inc.
 * Author URI:        https://digitalpaye.com
 * License:           GPL-2.0+
 * Text Domain:       dp-don
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'DP_DON_VERSION', '1.3.0' );
define( 'DP_DON_DIR',     plugin_dir_path( __FILE__ ) );
define( 'DP_DON_URL',     plugin_dir_url( __FILE__ ) );

require_once DP_DON_DIR . 'includes/class-dp-don-api.php';
require_once DP_DON_DIR . 'includes/class-dp-don-db.php';
require_once DP_DON_DIR . 'includes/class-dp-don-admin.php';
require_once DP_DON_DIR . 'includes/class-dp-don-form.php';

add_action( 'init',               'dp_don_init' );
add_action( 'wp_enqueue_scripts', 'dp_don_enqueue' );

function dp_don_init(): void {
    load_plugin_textdomain( 'dp-don', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    DP_Don_Form::register();
    DP_Don_Admin::register();

    // Start a donation
    add_action( 'wp_ajax_dp_don_start',        'dp_don_ajax_start' );
    add_action( 'wp_ajax_nopriv_dp_don_start', 'dp_don_ajax_start' );

    // Check a transaction's status (client-side polling)
    add_action( 'wp_ajax_dp_don_check',        'dp_don_ajax_check' );
    add_action( 'wp_ajax_nopriv_dp_don_check', 'dp_don_ajax_check' );

    // DigitalPaye webhook
    add_action( 'wp_ajax_dp_don_webhook',        'dp_don_ajax_webhook' );
    add_action( 'wp_ajax_nopriv_dp_don_webhook', 'dp_don_ajax_webhook' );
}

function dp_don_enqueue(): void {
    wp_enqueue_style(  'dp-don-css', DP_DON_URL . 'assets/css/don.css', [], DP_DON_VERSION );
    wp_enqueue_script( 'dp-don-js',  DP_DON_URL . 'assets/js/don.js',  [ 'jquery' ], DP_DON_VERSION, true );
    wp_localize_script( 'dp-don-js', 'dpDon', [
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'dp_don_nonce' ),
        'i18n'     => [
            'amount_min'            => __( 'Minimum amount: 100 F CFA.', 'dp-don' ),
            'operator_required'     => __( 'Please choose your Mobile Money operator.', 'dp-don' ),
            'phone_invalid'         => __( 'Invalid Mobile Money number (min. 8 digits).', 'dp-don' ),
            'firstname_required'    => __( 'Please enter your first name.', 'dp-don' ),
            'lastname_required'     => __( 'Please enter your last name.', 'dp-don' ),
            'email_invalid'         => __( 'Invalid email address.', 'dp-don' ),
            'city_required'         => __( 'Please enter your city.', 'dp-don' ),
            'otp_required'          => __( 'OTP code required for Orange Money (dial #144*82#).', 'dp-don' ),
            'ref_label'             => __( 'Ref:', 'dp-don' ),
            'transaction_label'     => __( 'Transaction:', 'dp-don' ),
            'unexpected_response'   => __( 'Unexpected response from the server.', 'dp-don' ),
            'unexpected_error'      => __( 'Unexpected error. Please try again.', 'dp-don' ),
            'network_error'         => __( 'Network error. Please try again.', 'dp-don' ),
            'checking'              => __( 'Checking', 'dp-don' ),
            'timeout_message'       => __( 'The confirmation delay has expired. If you were charged, please contact DigitalPaye support.', 'dp-don' ),
            'default_failure_message' => __( "Your donation could not be processed. Please check your Mobile Money balance and try again.", 'dp-don' ),
        ],
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX: start a donation
   Payload: transactionId, customer{lastName,firstName,phone,email,address}, payer, amount, currency, operator
═══════════════════════════════════════════════════════════ */
function dp_don_ajax_start(): void {
    check_ajax_referer( 'dp_don_nonce', 'nonce' );

    $amount    = absint( $_POST['amount']    ?? 0 );
    $operator  = sanitize_text_field( $_POST['operator']  ?? '' );
    $phone     = preg_replace( '/\D/', '', sanitize_text_field( $_POST['phone']     ?? '' ) );
    $otp       = sanitize_text_field( $_POST['otp_code']  ?? '' );
    $anonymous = ! empty( $_POST['anonymous'] ) && $_POST['anonymous'] === '1';
    $firstname = sanitize_text_field( $_POST['firstname'] ?? '' );
    $lastname  = sanitize_text_field( $_POST['name']      ?? '' );
    $email     = sanitize_email(      $_POST['email']     ?? '' );
    $city      = sanitize_text_field( $_POST['city']      ?? '' );
    $cause     = sanitize_text_field( $_POST['cause']     ?? '' );
    $message   = sanitize_textarea_field( $_POST['message'] ?? '' );
    $form_id   = sanitize_key( $_POST['form_id'] ?? 'default' );

    $operators_ok = [ 'MTN_MONEY_CI', 'ORANGE_MONEY_CI', 'FLOOZ_MONEY_CI' ];

    if ( $amount < 100 )                                         wp_send_json_error( [ 'message' => __( 'Minimum amount: 100 F CFA.', 'dp-don' ), 'type' => 'validation' ] );
    if ( ! in_array( $operator, $operators_ok, true ) )          wp_send_json_error( [ 'message' => __( 'Invalid operator.', 'dp-don' ), 'type' => 'validation' ] );
    if ( strlen( $phone ) < 8 )                                  wp_send_json_error( [ 'message' => __( 'Invalid phone number.', 'dp-don' ), 'type' => 'validation' ] );
    if ( ! $anonymous && empty( $firstname ) )                   wp_send_json_error( [ 'message' => __( 'First name is required.', 'dp-don' ), 'type' => 'validation' ] );
    if ( ! $anonymous && empty( $lastname ) )                    wp_send_json_error( [ 'message' => __( 'Last name is required.', 'dp-don' ), 'type' => 'validation' ] );
    if ( ! $anonymous && ( empty( $email ) || ! is_email( $email ) ) ) wp_send_json_error( [ 'message' => __( 'Invalid email address.', 'dp-don' ), 'type' => 'validation' ] );
    if ( $operator === 'ORANGE_MONEY_CI' && empty( $otp ) )      wp_send_json_error( [ 'message' => __( 'OTP code required for Orange Money (dial #144*82#).', 'dp-don' ), 'type' => 'validation' ] );

    if ( empty( $city ) ) $city = 'Abidjan';

    // Normalize phone number → 10 digits
    if ( strlen( $phone ) === 8 ) $phone = '0' . $phone;
    if ( strlen( $phone ) === 9 ) $phone = '0' . $phone;

    $options        = get_option( 'dp_don_settings', [] );
    $api_key        = $options['api_key']    ?? '';
    $api_secret     = $options['api_secret'] ?? '';
    $sandbox        = ( $options['sandbox']  ?? 'yes' ) === 'yes';
    $transaction_id = 'DIGITAL-DON-' . strtoupper( wp_generate_password( 10, false ) ) . '-' . time();

    // Donor info — real if not anonymous, generic placeholders if anonymous
    $api_firstname = $anonymous ? 'Donor'        : $firstname;
    $api_lastname  = $anonymous ? 'Anonymous'    : $lastname;
    $api_email     = $anonymous ? 'don@noreply.ci' : $email;
    $api_city      = $anonymous ? 'Abidjan'      : ( $city ?: 'Abidjan' );

    $payload = [
        'transactionId' => $transaction_id,
        'customer'      => [
            'lastName'  => $api_lastname,
            'firstName' => $api_firstname,
            'phone'     => $phone,
            'email'     => $api_email,
            'address'   => [
                'countryCode'   => 'CI',
                'city'          => $api_city,
                'streetAddress' => "Cote d'Ivoire",
            ],
        ],
        'payer'    => $phone,
        'amount'   => (string) $amount,
        'currency' => 'XOF',
        'operator' => $operator,
    ];

    if ( $operator === 'ORANGE_MONEY_CI' && ! empty( $otp ) ) {
        $payload['otpCode'] = $otp;
    }

    $donation_id = DP_Don_DB::insert( [
        'transaction_id' => $transaction_id,
        'amount'         => $amount,
        'currency'       => 'XOF',
        'operator'       => $operator,
        'name'           => $firstname . ' ' . $lastname,
        'email'          => $email,
        'phone'          => $phone,
        'cause'          => $cause,
        'message'        => $message,
        'anonymous'      => $anonymous ? 1 : 0,
        'status'         => 'pending',
        'form_id'        => $form_id,
        'created_at'     => current_time( 'mysql' ),
    ] );

    $api    = new DP_Don_API( $api_key, $api_secret, $sandbox );
    $result = $api->create_collecte( $payload );

    if ( $result['success'] ) {
        $data      = $result['data'] ?? [];
        $status    = strtoupper( $data['status'] ?? '' );
        $ref       = $data['ref'] ?? '';

        if ( in_array( $status, [ 'SUCCESSFUL', 'SUCC' ], true ) ) {
            DP_Don_DB::update_status( $transaction_id, 'completed', $transaction_id );
            // Only send an email if the donation isn't anonymous and the address is valid
            $display_name = $anonymous ? __( 'Anonymous donor', 'dp-don' ) : ( $firstname . ' ' . $lastname );
            $email_to     = $anonymous ? '' : $email;
            dp_don_send_emails( $donation_id, $amount, $display_name, $email_to, $cause );
        }

        wp_send_json_success( [
            'status'         => strtolower( $status ) ?: 'pending',
            'transaction_id' => $transaction_id,
            'ref'            => $ref,
        ] );
    }

    // ── API failure (504, operator declined, etc.) ──
    $http_code = $result['http_code'] ?? 0;
    DP_Don_DB::update_status( $transaction_id, 'failed' );

    wp_send_json_error( [
        'message'   => $result['message'] ?? __( 'Payment declined. Please check your details and try again.', 'dp-don' ),
        'type'      => 'payment_failed',
        'http_code' => $http_code,
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX: check a transaction's status (client-side polling)
   Called by don.js every 10 seconds for 2 minutes
═══════════════════════════════════════════════════════════ */
function dp_don_ajax_check(): void {
    check_ajax_referer( 'dp_don_nonce', 'nonce' );

    $ref = sanitize_text_field( $_POST['ref'] ?? '' );
    if ( empty( $ref ) ) {
        wp_send_json_error( [ 'message' => __( 'Missing transaction reference.', 'dp-don' ) ] );
    }

    $options    = get_option( 'dp_don_settings', [] );
    $api_key    = $options['api_key']    ?? '';
    $api_secret = $options['api_secret'] ?? '';
    $sandbox    = ( $options['sandbox']  ?? 'yes' ) === 'yes';

    $api    = new DP_Don_API( $api_key, $api_secret, $sandbox );
    $result = $api->check_transaction( $ref );

    if ( $result['success'] ) {
        $data   = $result['data'] ?? [];
        $status = strtoupper( $data['status'] ?? '' );
        $tid    = sanitize_text_field( $data['transactionId'] ?? '' );

        // Update the DB on a final status
        if ( in_array( $status, [ 'SUCCESSFUL', 'SUCC' ], true ) ) {
            if ( $tid ) {
                DP_Don_DB::update_status( $tid, 'completed', $tid );
                // Send emails if we can retrieve the donation
                $donation = DP_Don_DB::get_by_transaction_id( $tid );
                if ( $donation ) {
                    dp_don_send_emails(
                        $donation->id, $donation->amount,
                        $donation->name, $donation->email,
                        $donation->cause
                    );
                }
            }
        } elseif ( in_array( $status, [ 'FAILED', 'FAIL', 'CANCELLED' ], true ) ) {
            if ( $tid ) {
                DP_Don_DB::update_status( $tid, 'failed' );
            }
        }

        wp_send_json_success( [
            'status' => strtolower( $status ),
            'ref'    => $ref,
        ] );
    }

    wp_send_json_error( [
        'message'   => $result['message'] ?? __( 'Verification failed.', 'dp-don' ),
        'http_code' => $result['http_code'] ?? 0,
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX: DigitalPaye webhook
═══════════════════════════════════════════════════════════ */
function dp_don_ajax_webhook(): void {
    $payload = file_get_contents( 'php://input' );

    // ── HMAC signature verification ──────────────────────────
    $options        = get_option( 'dp_don_settings', [] );
    $webhook_secret = $options['webhook_secret'] ?? '';

    if ( ! empty( $webhook_secret ) ) {
        // DigitalPaye sends the signature in X-DigitalPaye-Signature
        $signature_header = $_SERVER['HTTP_X_DIGITALPAYE_SIGNATURE']
                         ?? $_SERVER['HTTP_X_DP_SIGNATURE']
                         ?? '';

        if ( empty( $signature_header ) ) {
            wp_send_json( [ 'ok' => false, 'message' => 'Missing signature' ], 401 );
        }

        // Compute HMAC-SHA256
        $expected = 'sha256=' . hash_hmac( 'sha256', $payload, $webhook_secret );

        if ( ! hash_equals( $expected, $signature_header ) ) {
            wp_send_json( [ 'ok' => false, 'message' => 'Invalid signature' ], 401 );
        }
    }

    // ── Parse the payload ────────────────────────────────────
    $data = json_decode( $payload, true ) ?: [];

    /*
     * The DigitalPaye API sends several formats depending on context:
     *
     * Format 1 — collect via API:
     * { "event": "transaction.successful",
     *   "transaction": { "id": "...", "reference": "DP...", "status": "successful", ... } }
     *
     * Format 2 — checkout (order):
     * { "event": "order.paid",
     *   "data": { "reference": "ORD-...", "transaction": { "reference": "DP...", "external_ref": "..." } } }
     *
     * Format 3 — legacy format:
     * { "transactionId": "...", "status": "SUCCESSFUL" }
     */
    $event = sanitize_text_field( $data['event'] ?? '' );

    // Extract the transaction node depending on the format
    $tx_node = $data['transaction']           // Format 1: root
            ?? $data['data']['transaction']   // Format 2: nested in data
            ?? $data['data']                  // Format 2 fallback
            ?? [];

    $reference = sanitize_text_field(
        $tx_node['reference'] ?? $data['data']['reference'] ?? ''
    );
    $ext_ref   = sanitize_text_field(
        $tx_node['external_ref'] ?? ''
    );

    // Priority: external_ref (= plugin's internal transaction_id) > DP reference > legacy transactionId
    $tid = ! empty( $ext_ref )   ? $ext_ref
         : ( ! empty( $reference ) ? $reference
         : sanitize_text_field( $data['transactionId'] ?? '' ) );

    // Read the status depending on the format
    $raw_status   = $tx_node['status'] ?? $data['data']['status'] ?? $data['status'] ?? '';
    $status_value = strtolower( is_array( $raw_status ) ? ( $raw_status['value'] ?? '' ) : $raw_status );
    $status_upper = strtoupper( $status_value );

    // If event = order.paid, the status is implicitly successful
    if ( empty( $status_value ) && in_array( $event, [ 'order.paid', 'payment_link.paid' ] ) ) {
        $status_value = 'successful';
        $status_upper = 'SUCCESSFUL';
    }

    if ( ! $tid || ! $status_value ) {
        wp_send_json( [ 'ok' => false, 'message' => 'Invalid payload — tid=' . $tid . ' status=' . $status_value ], 400 );
    }

    // ── Map the status ─────────────────────────────────────
    $map = [
        'SUCCESSFUL' => 'completed',
        'SUCC'       => 'completed',
        'FAILED'     => 'failed',
        'FAIL'       => 'failed',
        'CANCELLED'  => 'cancelled',
        'CANCELED'   => 'cancelled',
        'PENDING'    => 'pending',
        'INITIATED'  => 'pending',
        'PROCESSING' => 'pending',
    ];
    $new_status = $map[ $status_upper ] ?? 'pending';

    // ── Update the DB ──────────────────────────────────────
    DP_Don_DB::update_status( $tid, $new_status, $tid );

    // ── Send emails if confirmed ────────────────────────────
    if ( $new_status === 'completed' ) {
        $donation = DP_Don_DB::get_by_transaction_id( $tid );
        if ( $donation ) {
            // Don't send if the donation is anonymous (email = don@noreply.ci)
            $email_to = ( $donation->anonymous || $donation->email === 'don@noreply.ci' )
                        ? '' : $donation->email;
            dp_don_send_emails(
                $donation->id, $donation->amount,
                $donation->name, $email_to,
                $donation->cause
            );
        }
    }

    wp_send_json( [ 'ok' => true, 'status' => $new_status ] );
}

/* ── Send emails ── */
function dp_don_send_emails( int $id, int $amount, string $name, string $email, string $cause ): void {
    $options   = get_option( 'dp_don_settings', [] );
    $site_name = get_bloginfo( 'name' );

    if ( $email ) {
        wp_mail(
            $email,
            sprintf(
                /* translators: %s: site name */
                __( 'Thank you for your donation — %s', 'dp-don' ),
                $site_name
            ),
            sprintf(
                /* translators: 1: donor name, 2: amount, 3: " for {cause}" or empty, 4: site name */
                __( "Hello %1\$s,\n\nThank you for your donation of %2\$s F CFA%3\$s.\n\nYour generosity makes a difference! 🇨🇮\n\n%4\$s", 'dp-don' ),
                $name,
                number_format( $amount, 0, ',', ' ' ),
                /* translators: %s: cause name */
                $cause ? ' ' . sprintf( __( 'for %s', 'dp-don' ), $cause ) : '',
                $site_name
            )
        );
    }

    $admin_mail = $options['admin_email'] ?? get_option( 'admin_email' );
    if ( $admin_mail ) {
        wp_mail(
            $admin_mail,
            sprintf(
                /* translators: 1: site name, 2: amount */
                __( '[%1$s] New donation: %2$s F CFA', 'dp-don' ),
                $site_name,
                number_format( $amount, 0, ',', ' ' )
            ),
            sprintf(
                /* translators: 1: donor name, 2: amount, 3: cause, 4: donation ID */
                __( "Donation received:\n- Donor: %1\$s\n- Amount: %2\$s F CFA\n- Cause: %3\$s\n- ID: #%4\$d", 'dp-don' ),
                $name,
                number_format( $amount, 0, ',', ' ' ),
                $cause ?: __( 'N/A', 'dp-don' ),
                $id
            )
        );
    }
}

/* ── Activation ── */
register_activation_hook( __FILE__, function () {
    DP_Don_DB::create_table();
    flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
