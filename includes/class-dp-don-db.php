<?php
defined( 'ABSPATH' ) || exit;

class DP_Don_DB {

    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dp_donations';
    }

    public static function create_table(): void {
        global $wpdb;
        $t   = self::table();
        $col = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS $t (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            transaction_id VARCHAR(120)    NOT NULL UNIQUE,
            amount         BIGINT UNSIGNED NOT NULL,
            currency       VARCHAR(10)     NOT NULL DEFAULT 'XOF',
            operator       VARCHAR(40)     NOT NULL DEFAULT '',
            name           VARCHAR(200)    NOT NULL DEFAULT '',
            email          VARCHAR(200)    NOT NULL DEFAULT '',
            phone          VARCHAR(30)     NOT NULL DEFAULT '',
            cause          VARCHAR(300)    NOT NULL DEFAULT '',
            message        TEXT,
            anonymous      TINYINT(1)      NOT NULL DEFAULT 0,
            status         VARCHAR(20)     NOT NULL DEFAULT 'pending',
            form_id        VARCHAR(80)     NOT NULL DEFAULT 'default',
            created_at     DATETIME        NOT NULL,
            updated_at     DATETIME,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_created (created_at)
        ) $col;";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    public static function insert( array $data ): int {
        global $wpdb;
        $wpdb->insert( self::table(), $data );
        return (int) $wpdb->insert_id;
    }

    public static function update_status( string $transaction_id, string $status, string $txid = '' ): void {
        global $wpdb;
        $update = [ 'status' => $status, 'updated_at' => current_time( 'mysql' ) ];
        if ( $txid ) $update['transaction_id'] = $txid;
        $wpdb->update( self::table(), $update, [ 'transaction_id' => $transaction_id ] );
    }

    public static function get_by_transaction_id( string $tid ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE transaction_id = %s', $tid ) ) ?: null;
    }

    public static function get_stats(): array {
        global $wpdb;
        $t = self::table();
        return [
            'total_raised'    => (int) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='completed'" ),
            'total_completed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE status='completed'" ),
            'total_pending'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE status='pending'" ),
            'today_raised'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='completed' AND DATE(created_at)=%s", current_time( 'Y-m-d' ) ) ),
        ];
    }

    public static function get_donations( array $args = [] ): array {
        global $wpdb;
        $t      = self::table();
        $limit  = absint( $args['per_page'] ?? 20 );
        $offset = (int) ( ( ( $args['page'] ?? 1 ) - 1 ) * $limit );
        $where  = '1=1';
        $params = [];

        if ( ! empty( $args['status'] ) ) {
            $where    .= ' AND status = %s';
            $params[]  = $args['status'];
        }
        if ( ! empty( $args['cause'] ) ) {
            $where    .= ' AND cause = %s';
            $params[]  = $args['cause'];
        }

        $sql = "SELECT * FROM $t WHERE $where ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        return $wpdb->get_results( empty( $params ) ? $sql : $wpdb->prepare( $sql, ...$params ) ) ?: [];
    }

    public static function count( string $status = '' ): int {
        global $wpdb;
        $t = self::table();
        if ( $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE status=%s", $status ) );
        }
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
    }

    public static function get_raised_for( string $cause_or_form ): int {
        global $wpdb;
        $t = self::table();
        if ( $cause_or_form && $cause_or_form !== 'default' ) {
            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='completed' AND (cause=%s OR form_id=%s)",
                $cause_or_form, $cause_or_form
            ) );
        }
        return (int) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='completed'" );
    }
}
