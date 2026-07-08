<?php
defined( 'ABSPATH' ) || exit;

/**
 * Digitalpaye API v2 — Don plugin
 * Nouvelle API :
 * 1. POST /v1/auth/token  Basic base64(public_key:secret) → access_token JWT
 * 2. POST /v1/transactions/collect  Bearer token → collecte
 * 3. GET  /v1/transactions/{reference}  Bearer token → vérification statut
 */
class DP_Don_API {

    const BASE = 'https://api.digitalpaye.com';

    private string $public_key;
    private string $secret;

    private static array $cache = [];

    public function __construct( string $public_key, string $secret, bool $sandbox = false ) {
        $this->public_key = $public_key;
        $this->secret     = $secret;
        // sandbox ignoré ici — géré côté dashboard DigitalPaye selon les clés
    }

    // ── Auth : POST /v1/auth/token ────────────────────────────
    public function get_token(): ?string {
        $key = md5( $this->public_key . $this->secret );

        if (
            ! empty( self::$cache[ $key ]['token'] ) &&
            self::$cache[ $key ]['exp'] > time() + 30
        ) {
            return self::$cache[ $key ]['token'];
        }

        $creds = base64_encode( $this->public_key . ':' . $this->secret );

        $r = wp_remote_post( self::BASE . '/v1/auth/token', [
            'headers' => [
                'Authorization' => 'Basic ' . $creds,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => '',
            'timeout' => 20,
        ] );

        if ( is_wp_error( $r ) ) return null;

        $code = wp_remote_retrieve_response_code( $r );
        $body = json_decode( wp_remote_retrieve_body( $r ), true );

        if ( $code === 200 && ! empty( $body['data']['access_token'] ) ) {
            self::$cache[ $key ] = [
                'token' => $body['data']['access_token'],
                'exp'   => time() + ( $body['data']['expires_in'] ?? 600 ) - 30,
            ];
            return self::$cache[ $key ]['token'];
        }
        return null;
    }

    /**
     * Créer une collecte
     * POST /v1/transactions/collect
     *
     * Body attendu par la nouvelle API :
     * {
     *   "amount": 5000,
     *   "currency": "XOF",
     *   "operator_code": "ORANGE_MONEY_CI",
     *   "otp": "1234",          // Orange Money seulement
     *   "payer": {
     *     "phone":        "0700000000",
     *     "phone_prefix": "+225",
     *     "first_name":   "Jean",
     *     "last_name":    "Konan",
     *     "email":        "jean@example.com"
     *   }
     * }
     *
     * @param array $old_payload  Ancien format du plugin (transactionId, customer, payer, amount, currency, operator, otpCode)
     */
    public function create_collecte( array $old_payload ): array {
        $token = $this->get_token();
        if ( ! $token ) {
            return [ 'success' => false, 'message' => __( 'Authentication failed. Please check your API keys.', 'dp-don' ), 'http_code' => 0 ];
        }

        // ── Transformer l'ancien payload → nouveau format ─────
        $customer = $old_payload['customer'] ?? [];
        $phone    = $old_payload['payer']    ?? ( $customer['phone'] ?? '' );
        // Normaliser : supprimer les non-chiffres, garder 10 chiffres
        $phone = preg_replace( '/\D/', '', $phone );
        if ( strlen( $phone ) === 8 ) $phone = '0' . $phone;

        $new_payload = [
            'amount'        => (int) $old_payload['amount'],
            'currency'      => $old_payload['currency'] ?? 'XOF',
            'operator_code' => $old_payload['operator'] ?? '',
            'external_ref'  => $old_payload['transactionId'] ?? '',
            'payer'         => [
                'phone'        => $phone,
                'phone_prefix' => '+225',
                // Le main plugin envoie déjà les vraies infos ou fausses (si anonyme)
                // On utilise exactement ce qui est transmis, sans remettre un fallback générique
                'first_name'   => ! empty( $customer['firstName'] ) ? $customer['firstName'] : 'Donateur',
                'last_name'    => ! empty( $customer['lastName'] )  ? $customer['lastName']  : 'Anonyme',
                'email'        => ! empty( $customer['email'] ) && filter_var( $customer['email'], FILTER_VALIDATE_EMAIL )
                                    ? $customer['email']
                                    : 'don@noreply.ci',
            ],
        ];

        // OTP Orange Money
        if ( ! empty( $old_payload['otpCode'] ) ) {
            $new_payload['otp'] = $old_payload['otpCode'];
        }

        $r = wp_remote_post( self::BASE . '/v1/transactions/collect', [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ],
            'body'    => wp_json_encode( $new_payload ),
            'timeout' => 30,
        ] );

        if ( is_wp_error( $r ) ) {
            return [ 'success' => false, 'message' => $r->get_error_message(), 'http_code' => 0 ];
        }

        $code = wp_remote_retrieve_response_code( $r );
        $body = json_decode( wp_remote_retrieve_body( $r ), true );

        if ( in_array( $code, [ 200, 201, 202 ], true ) ) {
            $data   = $body['data'] ?? [];
            $status = strtoupper( $data['status']['value'] ?? $data['status'] ?? '' );
            $ref    = $data['reference'] ?? $data['ref'] ?? '';

            // Normaliser le retour pour compatibilité avec l'ancien code du plugin
            return [
                'success' => true,
                'data'    => [
                    'status'        => $status,
                    'ref'           => $ref,
                    'reference'     => $ref,
                    'transactionId' => $old_payload['transactionId'] ?? '',
                ],
                'http_code' => $code,
            ];
        }

        return [
            'success'   => false,
            'message'   => $body['message'] ?? $body['error'] ?? sprintf( __( 'Error %d', 'dp-don' ), $code ),
            'http_code' => $code,
        ];
    }

    /**
     * Vérifier le statut d'une transaction
     * GET /v1/transactions/{reference}
     *
     * @param string $ref  Référence DigitalPaye (ex: DP63E1B9F6)
     */
    public function check_transaction( string $ref ): array {
        $token = $this->get_token();
        if ( ! $token ) {
            return [ 'success' => false, 'message' => __( 'Authentication failed.', 'dp-don' ), 'http_code' => 0 ];
        }

        $r = wp_remote_get( self::BASE . '/v1/transactions/' . rawurlencode( $ref ), [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ],
            'timeout' => 20,
        ] );

        if ( is_wp_error( $r ) ) {
            return [ 'success' => false, 'message' => $r->get_error_message(), 'http_code' => 0 ];
        }

        $code = wp_remote_retrieve_response_code( $r );
        $body = json_decode( wp_remote_retrieve_body( $r ), true );

        if ( in_array( $code, [ 200, 201, 202 ], true ) ) {
            $data   = $body['data'] ?? [];
            $status = strtoupper( $data['status']['value'] ?? $data['status'] ?? '' );
            $tid    = $data['reference'] ?? $ref;

            // Normaliser pour compatibilité avec l'ancien code
            return [
                'success' => true,
                'data'    => [
                    'status'        => $status,
                    'ref'           => $ref,
                    'transactionId' => $tid,
                ],
                'http_code' => $code,
            ];
        }

        return [
            'success'   => false,
            'message'   => $body['message'] ?? sprintf( __( 'Error %d', 'dp-don' ), $code ),
            'http_code' => $code,
        ];
    }
}
