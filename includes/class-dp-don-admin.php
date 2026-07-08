<?php
defined( 'ABSPATH' ) || exit;

class DP_Don_Admin {

    public static function register(): void {
        add_action( 'admin_menu',   [ __CLASS__, 'menu' ] );
        add_action( 'admin_init',   [ __CLASS__, 'settings' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( DP_DON_DIR . 'digitalpaye-donations.php' ), [ __CLASS__, 'action_links' ] );
    }

    public static function action_links( $links ) {
        array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=dp-don-settings' ) . '">' . esc_html__( 'Settings', 'dp-don' ) . '</a>' );
        array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=dp-don-list' ) . '">' . esc_html__( 'Donations', 'dp-don' ) . '</a>' );
        return $links;
    }

    public static function enqueue( $hook ): void {
        if ( strpos( $hook, 'dp-don' ) === false ) return;
        wp_enqueue_style( 'dp-don-admin', DP_DON_URL . 'assets/css/admin.css', [], DP_DON_VERSION );
    }

    public static function menu(): void {
        $icon = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><rect width="20" height="20" rx="5" fill="#1d1e25"/><path d="M10 16s-6-3.5-6-7.5a4 4 0 0 1 6-3.4A4 4 0 0 1 16 8.5c0 4-6 7.5-6 7.5z" fill="#23ae87"/></svg>'
        );
        add_menu_page( 'DigitalPaye Donations', 'DigitalPaye Donations', 'manage_options', 'dp-don-dashboard', [ __CLASS__, 'page_dashboard' ], $icon, 30 );
        add_submenu_page( 'dp-don-dashboard', __( 'Dashboard', 'dp-don' ),   __( 'Dashboard', 'dp-don' ),   'manage_options', 'dp-don-dashboard', [ __CLASS__, 'page_dashboard' ] );
        add_submenu_page( 'dp-don-dashboard', __( 'All donations', 'dp-don' ), __( 'All donations', 'dp-don' ), 'manage_options', 'dp-don-list',      [ __CLASS__, 'page_list' ] );
        add_submenu_page( 'dp-don-dashboard', __( 'Settings', 'dp-don' ),    __( 'Settings', 'dp-don' ),    'manage_options', 'dp-don-settings',  [ __CLASS__, 'page_settings' ] );
    }

    public static function settings(): void {
        register_setting( 'dp_don_settings_group', 'dp_don_settings', [ __CLASS__, 'sanitize' ] );
    }

    public static function sanitize( $in ): array {
        return [
            'api_key'        => sanitize_text_field( $in['api_key']        ?? '' ), // public key
            'api_secret'     => sanitize_text_field( $in['api_secret']     ?? '' ),
            'webhook_secret' => sanitize_text_field( $in['webhook_secret'] ?? '' ),
            'sandbox'        => isset( $in['sandbox'] ) ? 'yes' : 'no',
            'admin_email'    => sanitize_email( $in['admin_email'] ?? '' ),
        ];
    }

    /* ── Dashboard ── */
    public static function page_dashboard(): void {
        $stats = DP_Don_DB::get_stats();
        ?>
        <div class="wrap dp-admin">
            <div class="dp-admin-hero">
                <div class="dp-hero-logo">
                    <div class="dp-hero-icon"><img src="<?php echo esc_url( DP_DON_URL . 'assets/images/digitalpaye-logo.png' ); ?>" alt="DigitalPaye"/></div>
                    <div>
                        <h1>DigitalPaye <span><?php esc_html_e( 'Online Donations', 'dp-don' ); ?></span></h1>
                        <p><?php esc_html_e( "Dashboard — Côte d'Ivoire", 'dp-don' ); ?></p>
                    </div>
                </div>
                <a href="<?php echo admin_url( 'admin.php?page=dp-don-settings' ); ?>" class="dp-hero-btn"><?php esc_html_e( 'Settings', 'dp-don' ); ?></a>
            </div>

            <div class="dp-stats">
                <div class="dp-stat dp-stat-1">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v2m0 8v2M8.5 9a3.5 3.5 0 0 1 7 0c0 2-3.5 3-3.5 5m0 0h.01"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_raised'], 0, ',', ' ' ); ?> <span><?php esc_html_e( 'F CFA', 'dp-don' ); ?></span></div>
                    <div class="dp-stat-lbl"><?php esc_html_e( 'Total raised', 'dp-don' ); ?></div>
                </div>
                <div class="dp-stat dp-stat-2">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M16 11l-4-4-4 4M12 7v10"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_completed'], 0, ',', ' ' ); ?></div>
                    <div class="dp-stat-lbl"><?php esc_html_e( 'Confirmed donations', 'dp-don' ); ?></div>
                </div>
                <div class="dp-stat dp-stat-3">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_pending'], 0, ',', ' ' ); ?></div>
                    <div class="dp-stat-lbl"><?php esc_html_e( 'Pending', 'dp-don' ); ?></div>
                </div>
                <div class="dp-stat dp-stat-4">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['today_raised'], 0, ',', ' ' ); ?> <span><?php esc_html_e( 'F CFA', 'dp-don' ); ?></span></div>
                    <div class="dp-stat-lbl"><?php esc_html_e( 'Today', 'dp-don' ); ?></div>
                </div>
            </div>

            <div class="dp-shortcodes-panel">
                <h2><?php esc_html_e( 'Embed a donation form', 'dp-don' ); ?></h2>
                <div class="dp-sc-list">
                    <div class="dp-sc-row">
                        <span class="dp-sc-label"><?php esc_html_e( 'Basic form', 'dp-don' ); ?></span>
                        <code>[digitalpaye_don]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label"><?php esc_html_e( 'With title and amounts', 'dp-don' ); ?></span>
                        <code>[digitalpaye_don title="Help us" amounts="1000,5000,10000" default_amount="5000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label"><?php esc_html_e( 'With a fundraising goal', 'dp-don' ); ?></span>
                        <code>[digitalpaye_don cause="school" show_objectif="yes" objectif="500000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label"><?php esc_html_e( 'Progress bar only', 'dp-don' ); ?></span>
                        <code>[dp_don_objectif cause="school" objectif="500000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label"><?php esc_html_e( 'Recent donors', 'dp-don' ); ?></span>
                        <code>[dp_don_recents cause="school" limite="5"]</code>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /* ── Donations list ── */
    public static function page_list(): void {
        $status_filter = sanitize_key( $_GET['dp_status'] ?? '' );
        $page          = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $per_page      = 25;

        $args = [ 'per_page' => $per_page, 'page' => $page ];
        if ( $status_filter ) $args['status'] = $status_filter;

        $rows  = DP_Don_DB::get_donations( $args );
        $total = DP_Don_DB::count( $status_filter );
        $pages = ceil( $total / $per_page );

        $badges = [
            'completed' => '<span class="dp-badge dp-badge-ok">' . esc_html__( 'Confirmed', 'dp-don' ) . '</span>',
            'pending'   => '<span class="dp-badge dp-badge-wait">' . esc_html__( 'Pending', 'dp-don' ) . '</span>',
            'failed'    => '<span class="dp-badge dp-badge-fail">' . esc_html__( 'Failed', 'dp-don' ) . '</span>',
            'cancelled' => '<span class="dp-badge dp-badge-off">' . esc_html__( 'Cancelled', 'dp-don' ) . '</span>',
        ];

        $ops = [ 'MTN_MONEY_CI' => 'MTN Mobile Money', 'ORANGE_MONEY_CI' => 'Orange Money', 'MOOV_MONEY_CI' => 'Flooz Money' ];
        ?>
        <div class="wrap dp-admin">
            <h1 class="dp-page-title"><?php esc_html_e( 'All donations', 'dp-don' ); ?></h1>

            <div class="dp-filters">
                <?php
                $filter_items = [
                    ''          => __( 'All', 'dp-don' ),
                    'completed' => __( 'Confirmed', 'dp-don' ),
                    'pending'   => __( 'Pending', 'dp-don' ),
                    'failed'    => __( 'Failed', 'dp-don' ),
                ];
                foreach ( $filter_items as $val => $lbl ) {
                    $url = admin_url( 'admin.php?page=dp-don-list' . ( $val ? '&dp_status=' . $val : '' ) );
                    $active = $status_filter === $val ? ' dp-filter-active' : '';
                    echo '<a href="' . esc_url( $url ) . '" class="dp-filter' . $active . '">' . esc_html( $lbl ) . '</a>';
                }
                ?>
            </div>

            <table class="widefat dp-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Transaction ID', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Donor', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Operator', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Cause', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Amount', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'dp-don' ); ?></th>
                        <th><?php esc_html_e( 'Date', 'dp-don' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                    <tr><td colspan="7" class="dp-empty"><?php esc_html_e( 'No donations found.', 'dp-don' ); ?></td></tr>
                    <?php else : foreach ( $rows as $d ) : ?>
                    <tr>
                        <td><code class="dp-code"><?php echo esc_html( $d->transaction_id ); ?></code></td>
                        <td>
                            <?php echo $d->anonymous ? '<em>' . esc_html__( 'Anonymous', 'dp-don' ) . '</em>' : esc_html( $d->name ); ?>
                            <?php if ( $d->email ) echo '<br><small>' . esc_html( $d->email ) . '</small>'; ?>
                        </td>
                        <td><?php echo esc_html( $ops[ $d->operator ] ?? $d->operator ); ?></td>
                        <td><?php echo $d->cause ? esc_html( $d->cause ) : '—'; ?></td>
                        <td class="dp-amount-cell"><strong><?php echo number_format( $d->amount, 0, ',', ' ' ); ?></strong> <?php esc_html_e( 'F CFA', 'dp-don' ); ?></td>
                        <td><?php echo $badges[ $d->status ] ?? esc_html( $d->status ); ?></td>
                        <td><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( $d->created_at ) ) ); ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>

            <?php if ( $pages > 1 ) : ?>
            <div class="dp-pagination">
                <?php for ( $i = 1; $i <= $pages; $i++ ) :
                    $url = admin_url( 'admin.php?page=dp-don-list&paged=' . $i . ( $status_filter ? '&dp_status=' . $status_filter : '' ) );
                    echo '<a href="' . esc_url( $url ) . '" class="dp-page' . ( $i === $page ? ' active' : '' ) . '">' . $i . '</a>';
                endfor; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /* ── Settings ── */
    public static function page_settings(): void {
        $opts    = get_option( 'dp_don_settings', [] );
        $sandbox = ( $opts['sandbox'] ?? 'yes' ) === 'yes';
        ?>
        <div class="wrap dp-admin">
            <div class="dp-admin-hero">
                <div class="dp-hero-logo">
                    <div class="dp-hero-icon"><img src="<?php echo esc_url( DP_DON_URL . 'assets/images/digitalpaye-logo.png' ); ?>" alt="DigitalPaye"/></div>
                    <div><h1><?php esc_html_e( 'Settings', 'dp-don' ); ?> <span>DigitalPaye Donations</span></h1></div>
                </div>
            </div>

            <?php settings_errors( 'dp_don_settings_group' ); ?>

            <form method="post" action="options.php" class="dp-settings-form">
                <?php settings_fields( 'dp_don_settings_group' ); ?>

                <div class="dp-settings-card">
                    <h2><?php esc_html_e( 'DigitalPaye API credentials', 'dp-don' ); ?></h2>
                    <div class="dp-mode-badge <?php echo $sandbox ? 'mode-sandbox' : 'mode-live'; ?>">
                        <?php echo $sandbox ? esc_html__( 'Sandbox mode (test)', 'dp-don' ) : esc_html__( 'Production mode', 'dp-don' ); ?>
                    </div>

                    <div class="dp-sfield">
                        <label><?php esc_html_e( 'API Key', 'dp-don' ); ?></label>
                        <input type="text" name="dp_don_settings[api_key]"
                               value="<?php echo esc_attr( $opts['api_key'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="live_digitalpayeXXXXXX"/>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: example API key */
                                esc_html__( 'Your DigitalPaye API key. Example: %s', 'dp-don' ),
                                '<code>live_digitalpaye129923061</code>'
                            );
                            ?>
                        </p>
                    </div>
                    <div class="dp-sfield">
                        <label><?php esc_html_e( 'API Secret', 'dp-don' ); ?></label>
                        <input type="password" name="dp_don_settings[api_secret]"
                               value="<?php echo esc_attr( $opts['api_secret'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"/>
                        <p class="description"><?php esc_html_e( 'Your secret key. Never share it.', 'dp-don' ); ?></p>
                    </div>
                    <div class="dp-sfield">
                        <label><?php esc_html_e( 'Webhook Secret', 'dp-don' ); ?></label>
                        <input type="password" name="dp_don_settings[webhook_secret]"
                               value="<?php echo esc_attr( $opts['webhook_secret'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="whsec_..."/>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: 1: "DigitalPaye", 2: "API Keys", 3: "Your key", 4: "Webhook secret" — menu path */
                                esc_html__( 'Copy the webhook secret from %1$s → %2$s → %3$s → %4$s.', 'dp-don' ),
                                '<strong>DigitalPaye</strong>',
                                '<strong>' . esc_html__( 'API Keys', 'dp-don' ) . '</strong>',
                                '<strong>' . esc_html__( 'Your key', 'dp-don' ) . '</strong>',
                                '<strong>' . esc_html__( 'Webhook secret', 'dp-don' ) . '</strong>'
                            );
                            ?>
                            <br><?php esc_html_e( 'Used to verify the authenticity of incoming notifications.', 'dp-don' ); ?>
                        </p>
                    </div>

                    <div class="dp-sfield dp-sfield-check">
                        <label>
                            <input type="checkbox" name="dp_don_settings[sandbox]" value="yes"
                                   <?php checked( $opts['sandbox'] ?? 'yes', 'yes' ); ?>/>
                            <?php esc_html_e( 'Enable Sandbox mode (test)', 'dp-don' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Turn this off to switch to real production payments.', 'dp-don' ); ?></p>
                    </div>
                </div>

                <div class="dp-settings-card dp-webhook-card">
                    <h2><?php esc_html_e( 'Webhook URL (register it with DigitalPaye)', 'dp-don' ); ?></h2>
                    <p class="dp-webhook-intro">
                        <?php esc_html_e( 'DigitalPaye sends a notification (webhook) to your site whenever a transaction changes status.', 'dp-don' ); ?><br>
                        <strong><?php esc_html_e( 'Copy this URL and paste it into your DigitalPaye dashboard → Webhooks / Callback URL.', 'dp-don' ); ?></strong>
                    </p>
                    <?php
                    $webhook_url = add_query_arg( 'action', 'dp_don_webhook', admin_url( 'admin-ajax.php' ) );
                    ?>
                    <div class="dp-webhook-url-wrap">
                        <input type="text"
                               id="dp-webhook-url"
                               class="regular-text dp-mono dp-webhook-url"
                               value="<?php echo esc_url( $webhook_url ); ?>"
                               readonly="readonly" aria-readonly="true"/>
                        <button type="button" id="dp-copy-btn" class="button dp-copy-btn">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;vertical-align:-2px;margin-right:4px;">
                                <rect x="9" y="9" width="13" height="13" rx="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg><span id="dp-copy-label"><?php esc_html_e( 'Copy', 'dp-don' ); ?></span>
                        </button>
                    </div>
                    <script>
                    (function () {
                        var btn = document.getElementById('dp-copy-btn');
                        if (!btn) return;
                        btn.addEventListener('click', function () {
                            var input = document.getElementById('dp-webhook-url');
                            var label = document.getElementById('dp-copy-label');
                            var originalLabel = label.textContent;
                            var fallbackCopy = function () {
                                input.select();
                                input.setSelectionRange(0, 99999);
                                try { document.execCommand('copy'); } catch (err) { /* noop */ }
                            };
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(input.value).catch(fallbackCopy);
                            } else {
                                fallbackCopy();
                            }
                            label.textContent = <?php echo wp_json_encode( __( 'Copied!', 'dp-don' ) ); ?>;
                            setTimeout(function () { label.textContent = originalLabel; }, 1500);
                        });
                    })();
                    </script>
                    <div class="dp-webhook-steps">
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">1</span>
                            <?php esc_html_e( 'Copy the URL above', 'dp-don' ); ?>
                        </div>
                        <div class="dp-ws-arrow">→</div>
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">2</span>
                            <?php
                            printf(
                                /* translators: %s: digitalpaye.com link */
                                esc_html__( 'Log in to %s', 'dp-don' ),
                                '<a href="https://digitalpaye.com" target="_blank" rel="noopener">digitalpaye.com</a>'
                            );
                            ?>
                        </div>
                        <div class="dp-ws-arrow">→</div>
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">3</span>
                            <?php
                            printf(
                                /* translators: %s: "Settings → Webhook" menu path */
                                esc_html__( 'Go to %s and paste the URL', 'dp-don' ),
                                '<strong>' . esc_html__( 'Settings → Webhook', 'dp-don' ) . '</strong>'
                            );
                            ?>
                        </div>
                    </div>
                    <div class="dp-webhook-note">
                        <strong><?php esc_html_e( 'Note:', 'dp-don' ); ?></strong>
                        <?php esc_html_e( 'The plugin also works without a webhook, thanks to the automatic check (polling) started from the donor\'s browser. The webhook remains the recommended method for reliable server-side updates.', 'dp-don' ); ?>
                    </div>
                </div>

                <div class="dp-settings-card">
                    <h2><?php esc_html_e( 'Notifications', 'dp-don' ); ?></h2>
                    <div class="dp-sfield">
                        <label><?php esc_html_e( 'Administrator email', 'dp-don' ); ?></label>
                        <input type="email" name="dp_don_settings[admin_email]"
                               value="<?php echo esc_attr( $opts['admin_email'] ?? get_option( 'admin_email' ) ); ?>"
                               class="regular-text"/>
                        <p class="description"><?php esc_html_e( 'Receives a notification for every confirmed donation.', 'dp-don' ); ?></p>
                    </div>
                </div>

                <?php submit_button( __( 'Save settings', 'dp-don' ), 'primary dp-save-btn' ); ?>
            </form>
        </div>
        <?php
    }
}
