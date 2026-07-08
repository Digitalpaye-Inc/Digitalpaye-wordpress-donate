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
        array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=dp-don-settings' ) . '">Paramètres</a>' );
        array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=dp-don-list' ) . '">Dons</a>' );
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
        add_menu_page( 'Digitalpaye Don', 'Digitalpaye Don', 'manage_options', 'dp-don-dashboard', [ __CLASS__, 'page_dashboard' ], $icon, 30 );
        add_submenu_page( 'dp-don-dashboard', 'Tableau de bord', 'Tableau de bord', 'manage_options', 'dp-don-dashboard', [ __CLASS__, 'page_dashboard' ] );
        add_submenu_page( 'dp-don-dashboard', 'Tous les dons',   'Tous les dons',   'manage_options', 'dp-don-list',      [ __CLASS__, 'page_list' ] );
        add_submenu_page( 'dp-don-dashboard', 'Paramètres',      'Paramètres',      'manage_options', 'dp-don-settings',  [ __CLASS__, 'page_settings' ] );
    }

    public static function settings(): void {
        register_setting( 'dp_don_settings_group', 'dp_don_settings', [ __CLASS__, 'sanitize' ] );
    }

    public static function sanitize( $in ): array {
        return [
            'api_key'     => sanitize_text_field( $in['api_key']     ?? '' ),  // clé publique
            'api_secret'  => sanitize_text_field( $in['api_secret']  ?? '' ),
            'sandbox'     => isset( $in['sandbox'] ) ? 'yes' : 'no',
            'admin_email' => sanitize_email( $in['admin_email'] ?? '' ),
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
                        <h1>Digitalpaye <span>Don en ligne</span></h1>
                        <p>Tableau de bord — Côte d'Ivoire</p>
                    </div>
                </div>
                <a href="<?php echo admin_url( 'admin.php?page=dp-don-settings' ); ?>" class="dp-hero-btn">Paramètres</a>
            </div>

            <div class="dp-stats">
                <div class="dp-stat dp-stat-1">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v2m0 8v2M8.5 9a3.5 3.5 0 0 1 7 0c0 2-3.5 3-3.5 5m0 0h.01"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_raised'], 0, ',', ' ' ); ?> <span>F CFA</span></div>
                    <div class="dp-stat-lbl">Total collecté</div>
                </div>
                <div class="dp-stat dp-stat-2">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M16 11l-4-4-4 4M12 7v10"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_completed'], 0, ',', ' ' ); ?></div>
                    <div class="dp-stat-lbl">Dons confirmés</div>
                </div>
                <div class="dp-stat dp-stat-3">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['total_pending'], 0, ',', ' ' ); ?></div>
                    <div class="dp-stat-lbl">En attente</div>
                </div>
                <div class="dp-stat dp-stat-4">
                    <div class="dp-stat-ico"><svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></div>
                    <div class="dp-stat-val"><?php echo number_format( $stats['today_raised'], 0, ',', ' ' ); ?> <span>F CFA</span></div>
                    <div class="dp-stat-lbl">Aujourd'hui</div>
                </div>
            </div>

            <div class="dp-shortcodes-panel">
                <h2>Intégrer un formulaire de don</h2>
                <div class="dp-sc-list">
                    <div class="dp-sc-row">
                        <span class="dp-sc-label">Formulaire basique</span>
                        <code>[digitalpaye_don]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label">Avec titre et montants</span>
                        <code>[digitalpaye_don title="Aidez-nous" amounts="1000,5000,10000" default_amount="5000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label">Avec objectif</span>
                        <code>[digitalpaye_don cause="ecole" show_objectif="yes" objectif="500000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label">Thermomètre seul</span>
                        <code>[dp_don_objectif cause="ecole" objectif="500000"]</code>
                    </div>
                    <div class="dp-sc-row">
                        <span class="dp-sc-label">Donateurs récents</span>
                        <code>[dp_don_recents cause="ecole" limite="5"]</code>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /* ── Liste des dons ── */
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
            'completed' => '<span class="dp-badge dp-badge-ok">Confirmé</span>',
            'pending'   => '<span class="dp-badge dp-badge-wait">En attente</span>',
            'failed'    => '<span class="dp-badge dp-badge-fail">Échoué</span>',
            'cancelled' => '<span class="dp-badge dp-badge-off">Annulé</span>',
        ];

        $ops = [ 'MTN_MONEY_CI' => 'MTN Mobile Money', 'ORANGE_MONEY_CI' => 'Orange Money', 'MOOV_MONEY_CI' => 'Flooz Money' ];
        ?>
        <div class="wrap dp-admin">
            <h1 class="dp-page-title">Tous les dons</h1>

            <div class="dp-filters">
                <?php
                $filter_items = [ '' => 'Tous', 'completed' => 'Confirmés', 'pending' => 'En attente', 'failed' => 'Échoués' ];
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
                        <th>#ID Transaction</th>
                        <th>Donateur</th>
                        <th>Opérateur</th>
                        <th>Cause</th>
                        <th>Montant</th>
                        <th>Statut</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                    <tr><td colspan="7" class="dp-empty">Aucun don trouvé.</td></tr>
                    <?php else : foreach ( $rows as $d ) : ?>
                    <tr>
                        <td><code class="dp-code"><?php echo esc_html( $d->transaction_id ); ?></code></td>
                        <td>
                            <?php echo $d->anonymous ? '<em>Anonyme</em>' : esc_html( $d->name ); ?>
                            <?php if ( $d->email ) echo '<br><small>' . esc_html( $d->email ) . '</small>'; ?>
                        </td>
                        <td><?php echo esc_html( $ops[ $d->operator ] ?? $d->operator ); ?></td>
                        <td><?php echo $d->cause ? esc_html( $d->cause ) : '—'; ?></td>
                        <td class="dp-amount-cell"><strong><?php echo number_format( $d->amount, 0, ',', ' ' ); ?></strong> F CFA</td>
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

    /* ── Paramètres ── */
    public static function page_settings(): void {
        $opts    = get_option( 'dp_don_settings', [] );
        $sandbox = ( $opts['sandbox'] ?? 'yes' ) === 'yes';
        ?>
        <div class="wrap dp-admin">
            <div class="dp-admin-hero">
                <div class="dp-hero-logo">
                    <div class="dp-hero-icon"><img src="<?php echo esc_url( DP_DON_URL . 'assets/images/digitalpaye-logo.png' ); ?>" alt="DigitalPaye"/></div>
                    <div><h1>Paramètres <span>Digitalpaye Don</span></h1></div>
                </div>
            </div>

            <?php settings_errors( 'dp_don_settings_group' ); ?>

            <form method="post" action="options.php" class="dp-settings-form">
                <?php settings_fields( 'dp_don_settings_group' ); ?>

                <div class="dp-settings-card">
                    <h2>Identifiants API Digitalpaye</h2>
                    <div class="dp-mode-badge <?php echo $sandbox ? 'mode-sandbox' : 'mode-live'; ?>">
                        <?php echo $sandbox ? 'Mode Sandbox (Test)' : 'Mode Production'; ?>
                    </div>

                    <div class="dp-sfield">
                        <label>API Key</label>
                        <input type="text" name="dp_don_settings[api_key]"
                               value="<?php echo esc_attr( $opts['api_key'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="live_digitalpayeXXXXXX"/>
                        <p class="description">Votre clé API Digitalpaye. Exemple : <code>live_digitalpaye129923061</code></p>
                    </div>
                    <div class="dp-sfield">
                        <label>API Secret</label>
                        <input type="password" name="dp_don_settings[api_secret]"
                               value="<?php echo esc_attr( $opts['api_secret'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"/>
                        <p class="description">Votre clé secrète. Ne jamais partager.</p>
                    </div>
                    <div class="dp-sfield">
                        <label>Secret Webhook</label>
                        <input type="password" name="dp_don_settings[webhook_secret]"
                               value="<?php echo esc_attr( $opts['webhook_secret'] ?? '' ); ?>"
                               class="regular-text dp-mono" placeholder="whsec_..."/>
                        <p class="description">
                            Copiez le secret webhook depuis <strong>DigitalPaye → Clés API → Votre clé → Webhook secret</strong>.<br>
                            Utilisé pour vérifier l'authenticité des notifications reçues.
                        </p>
                    </div>

                    <div class="dp-sfield dp-sfield-check">
                        <label>
                            <input type="checkbox" name="dp_don_settings[sandbox]" value="yes"
                                   <?php checked( $opts['sandbox'] ?? 'yes', 'yes' ); ?>/>
                            Activer le mode Sandbox (test)
                        </label>
                        <p class="description">Désactivez pour passer en production réelle.</p>
                    </div>
                </div>

                <div class="dp-settings-card dp-webhook-card">
                    <h2>URL Webhook (à enregistrer chez Digitalpaye)</h2>
                    <p class="dp-webhook-intro">
                        Digitalpaye envoie une notification (webhook) à votre site lorsqu'une transaction change de statut.<br>
                        <strong>Copiez cette URL et collez-la dans votre tableau de bord Digitalpaye → <em>Webhooks / Callback URL</em>.</strong>
                    </p>
                    <?php
                    $webhook_url = add_query_arg( 'action', 'dp_don_webhook', admin_url( 'admin-ajax.php' ) );
                    ?>
                    <div class="dp-webhook-url-wrap">
                        <input type="text"
                               id="dp-webhook-url"
                               class="regular-text dp-mono dp-webhook-url"
                               value="<?php echo esc_url( $webhook_url ); ?>"
                               readonly
                               onclick="this.select()"/>
                        <button type="button"
                                class="button dp-copy-btn"
                                data-clipboard-target="#dp-webhook-url"
                                onclick="
                                    var el = document.getElementById('dp-webhook-url');
                                    el.select();
                                    document.execCommand('copy');
                                    this.textContent = 'Copié !';
                                    var btn = this;
                                    setTimeout(function(){ btn.textContent = 'Copier'; }, 2000);
                                ">
                            Copier
                        </button>
                    </div>
                    <div class="dp-webhook-steps">
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">1</span>
                            Copiez l'URL ci-dessus
                        </div>
                        <div class="dp-ws-arrow">→</div>
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">2</span>
                            Connectez-vous à <a href="https://digitalpaye.com" target="_blank">digitalpaye.com</a>
                        </div>
                        <div class="dp-ws-arrow">→</div>
                        <div class="dp-ws-step">
                            <span class="dp-ws-num">3</span>
                            Allez dans <strong>Paramètres → Webhook</strong> et collez l'URL
                        </div>
                    </div>
                    <div class="dp-webhook-note">
                        <strong>Note :</strong> Le plugin fonctionne aussi <em>sans</em> webhook grâce à la vérification automatique (polling) lancée depuis le navigateur du donateur. Le webhook est la méthode recommandée pour une mise à jour fiable côté serveur.
                    </div>
                </div>

                <div class="dp-settings-card">
                    <h2>Notifications</h2>
                    <div class="dp-sfield">
                        <label>E-mail administrateur</label>
                        <input type="email" name="dp_don_settings[admin_email]"
                               value="<?php echo esc_attr( $opts['admin_email'] ?? get_option( 'admin_email' ) ); ?>"
                               class="regular-text"/>
                        <p class="description">Reçoit une notification à chaque don confirmé.</p>
                    </div>
                </div>

                <?php submit_button( 'Enregistrer les paramètres', 'primary dp-save-btn' ); ?>
            </form>
        </div>
        <?php
    }
}
