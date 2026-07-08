<?php
/**
 * Plugin Name:       Digitalpaye — Don en ligne
 * Plugin URI:        https://digitalpaye.com
 * Description:       Collectez des dons avec Digitalpaye — Orange Money, MTN Mobile Money & Moov Money. Côte d'Ivoire (XOF / F CFA).
 * Version:           1.2.1
 * Author:            Digitalpaye Inc.
 * Author URI:        https://digitalpaye.com
 * License:           GPL-2.0+
 * Text Domain:       dp-don
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'DP_DON_VERSION', '1.2.1' );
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

    // Initier un don
    add_action( 'wp_ajax_dp_don_start',        'dp_don_ajax_start' );
    add_action( 'wp_ajax_nopriv_dp_don_start', 'dp_don_ajax_start' );

    // Vérifier le statut d'une transaction (polling)
    add_action( 'wp_ajax_dp_don_check',        'dp_don_ajax_check' );
    add_action( 'wp_ajax_nopriv_dp_don_check', 'dp_don_ajax_check' );

    // Webhook Digitalpaye
    add_action( 'wp_ajax_dp_don_webhook',        'dp_don_ajax_webhook' );
    add_action( 'wp_ajax_nopriv_dp_don_webhook', 'dp_don_ajax_webhook' );
}

function dp_don_enqueue(): void {
    wp_enqueue_style(  'dp-don-css', DP_DON_URL . 'assets/css/don.css', [], DP_DON_VERSION );
    wp_enqueue_script( 'dp-don-js',  DP_DON_URL . 'assets/js/don.js',  [ 'jquery' ], DP_DON_VERSION, true );
    wp_localize_script( 'dp-don-js', 'dpDon', [
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'dp_don_nonce' ),
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX : initier un don
   Payload : transactionId, customer{lastName,firstName,phone,email,address}, payer, amount, currency, operator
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

    if ( $amount < 100 )                                         wp_send_json_error( [ 'message' => 'Montant minimum : 100 F CFA.', 'type' => 'validation' ] );
    if ( ! in_array( $operator, $operators_ok, true ) )          wp_send_json_error( [ 'message' => 'Opérateur invalide.', 'type' => 'validation' ] );
    if ( strlen( $phone ) < 8 )                                  wp_send_json_error( [ 'message' => 'Numéro de téléphone invalide.', 'type' => 'validation' ] );
    if ( ! $anonymous && empty( $firstname ) )                   wp_send_json_error( [ 'message' => 'Le prénom est requis.', 'type' => 'validation' ] );
    if ( ! $anonymous && empty( $lastname ) )                    wp_send_json_error( [ 'message' => 'Le nom est requis.', 'type' => 'validation' ] );
    if ( ! $anonymous && ( empty( $email ) || ! is_email( $email ) ) ) wp_send_json_error( [ 'message' => 'Adresse e-mail invalide.', 'type' => 'validation' ] );
    if ( $operator === 'ORANGE_MONEY_CI' && empty( $otp ) )      wp_send_json_error( [ 'message' => 'Code OTP requis pour Orange Money (composez #144*82#).', 'type' => 'validation' ] );

    if ( empty( $city ) ) $city = 'Abidjan';

    // Normalisation téléphone → 10 chiffres
    if ( strlen( $phone ) === 8 ) $phone = '0' . $phone;
    if ( strlen( $phone ) === 9 ) $phone = '0' . $phone;

    $options        = get_option( 'dp_don_settings', [] );
    $api_key        = $options['api_key']    ?? '';
    $api_secret     = $options['api_secret'] ?? '';
    $sandbox        = ( $options['sandbox']  ?? 'yes' ) === 'yes';
    $transaction_id = 'DIGITAL-DON-' . strtoupper( wp_generate_password( 10, false ) ) . '-' . time();

    // Infos donateur — vraies si non anonyme, fausses si anonyme
    $api_firstname = $anonymous ? 'Donateur'     : $firstname;
    $api_lastname  = $anonymous ? 'Anonyme'      : $lastname;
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
                'streetAddress' => 'Cote d\'Ivoire',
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
            // Envoyer email uniquement si non anonyme et email valide
            $display_name = $anonymous ? 'Donateur anonyme' : ( $firstname . ' ' . $lastname );
            $email_to     = $anonymous ? '' : $email;
            dp_don_send_emails( $donation_id, $amount, $display_name, $email_to, $cause );
        }

        wp_send_json_success( [
            'status'         => strtolower( $status ) ?: 'pending',
            'transaction_id' => $transaction_id,
            'ref'            => $ref,
        ] );
    }

    // ── Échec API (504, refus opérateur, etc.) ──
    $http_code = $result['http_code'] ?? 0;
    DP_Don_DB::update_status( $transaction_id, 'failed' );

    wp_send_json_error( [
        'message'   => $result['message'] ?? 'Paiement refusé. Vérifiez vos informations et réessayez.',
        'type'      => 'payment_failed',
        'http_code' => $http_code,
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX : vérifier le statut d'une transaction (polling côté client)
   Appelé par don.js toutes les 10 secondes pendant 2 minutes
═══════════════════════════════════════════════════════════ */
function dp_don_ajax_check(): void {
    check_ajax_referer( 'dp_don_nonce', 'nonce' );

    $ref = sanitize_text_field( $_POST['ref'] ?? '' );
    if ( empty( $ref ) ) {
        wp_send_json_error( [ 'message' => 'Référence de transaction manquante.' ] );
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

        // Mettre à jour la BDD si statut final
        if ( in_array( $status, [ 'SUCCESSFUL', 'SUCC' ], true ) ) {
            if ( $tid ) {
                DP_Don_DB::update_status( $tid, 'completed', $tid );
                // Envoi e-mails si on peut récupérer le don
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
        'message'   => $result['message'] ?? 'Vérification impossible.',
        'http_code' => $result['http_code'] ?? 0,
    ] );
}

/* ═══════════════════════════════════════════════════════════
   AJAX : Webhook Digitalpaye
═══════════════════════════════════════════════════════════ */
function dp_don_ajax_webhook(): void {
    $payload = file_get_contents( 'php://input' );

    // ── Vérification signature HMAC ──────────────────────────
    $options        = get_option( 'dp_don_settings', [] );
    $webhook_secret = $options['webhook_secret'] ?? '';

    if ( ! empty( $webhook_secret ) ) {
        // DigitalPaye envoie la signature dans X-DigitalPaye-Signature
        $signature_header = $_SERVER['HTTP_X_DIGITALPAYE_SIGNATURE']
                         ?? $_SERVER['HTTP_X_DP_SIGNATURE']
                         ?? '';

        if ( empty( $signature_header ) ) {
            wp_send_json( [ 'ok' => false, 'message' => 'Signature manquante' ], 401 );
        }

        // Calculer HMAC-SHA256
        $expected = 'sha256=' . hash_hmac( 'sha256', $payload, $webhook_secret );

        if ( ! hash_equals( $expected, $signature_header ) ) {
            wp_send_json( [ 'ok' => false, 'message' => 'Signature invalide' ], 401 );
        }
    }

    // ── Parser le payload ────────────────────────────────────
    $data = json_decode( $payload, true ) ?: [];

    /*
     * L'API DigitalPaye envoie plusieurs formats selon le contexte :
     *
     * Format 1 — collect via API :
     * { "event": "transaction.successful",
     *   "transaction": { "id": "...", "reference": "DP...", "status": "successful", ... } }
     *
     * Format 2 — checkout (order) :
     * { "event": "order.paid",
     *   "data": { "reference": "ORD-...", "transaction": { "reference": "DP...", "external_ref": "..." } } }
     *
     * Format 3 — ancien format :
     * { "transactionId": "...", "status": "SUCCESSFUL" }
     */
    $event = sanitize_text_field( $data['event'] ?? '' );

    // Extraire la transaction selon le format
    $tx_node = $data['transaction']           // Format 1 : racine
            ?? $data['data']['transaction']   // Format 2 : dans data
            ?? $data['data']                  // Format 2 fallback
            ?? [];

    $reference = sanitize_text_field(
        $tx_node['reference'] ?? $data['data']['reference'] ?? ''
    );
    $ext_ref   = sanitize_text_field(
        $tx_node['external_ref'] ?? ''
    );

    // Priorité : external_ref (= transaction_id interne plugin) > reference DP > ancien transactionId
    $tid = ! empty( $ext_ref )   ? $ext_ref
         : ( ! empty( $reference ) ? $reference
         : sanitize_text_field( $data['transactionId'] ?? '' ) );

    // Lire le statut selon le format
    $raw_status   = $tx_node['status'] ?? $data['data']['status'] ?? $data['status'] ?? '';
    $status_value = strtolower( is_array( $raw_status ) ? ( $raw_status['value'] ?? '' ) : $raw_status );
    $status_upper = strtoupper( $status_value );

    // Si event = order.paid, statut implicitement successful
    if ( empty( $status_value ) && in_array( $event, [ 'order.paid', 'payment_link.paid' ] ) ) {
        $status_value = 'successful';
        $status_upper = 'SUCCESSFUL';
    }

    if ( ! $tid || ! $status_value ) {
        wp_send_json( [ 'ok' => false, 'message' => 'Payload invalide — tid=' . $tid . ' status=' . $status_value ], 400 );
    }

    // ── Mapper le statut ─────────────────────────────────────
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

    // ── Mettre à jour la DB ──────────────────────────────────
    DP_Don_DB::update_status( $tid, $new_status, $tid );

    // ── Emails si confirmé ───────────────────────────────────
    if ( $new_status === 'completed' ) {
        $donation = DP_Don_DB::get_by_transaction_id( $tid );
        if ( $donation ) {
            // Ne pas envoyer si don anonyme (email = don@noreply.ci)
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

/* ── Envoi e-mails ── */
function dp_don_send_emails( int $id, int $amount, string $name, string $email, string $cause ): void {
    $options   = get_option( 'dp_don_settings', [] );
    $site_name = get_bloginfo( 'name' );

    if ( $email ) {
        wp_mail(
            $email,
            sprintf( 'Merci pour votre don — %s', $site_name ),
            sprintf(
                "Bonjour %s,\n\nMerci pour votre don de %s F CFA%s.\n\nVotre générosité fait la différence ! 🇨🇮\n\n%s",
                $name,
                number_format( $amount, 0, ',', ' ' ),
                $cause ? ' pour ' . $cause : '',
                $site_name
            )
        );
    }

    $admin_mail = $options['admin_email'] ?? get_option( 'admin_email' );
    if ( $admin_mail ) {
        wp_mail(
            $admin_mail,
            sprintf( '[%s] Nouveau don : %s F CFA', $site_name, number_format( $amount, 0, ',', ' ' ) ),
            sprintf(
                "Don reçu :\n- Donateur : %s\n- Montant : %s F CFA\n- Cause : %s\n- ID : #%d",
                $name,
                number_format( $amount, 0, ',', ' ' ),
                $cause ?: 'N/A',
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
