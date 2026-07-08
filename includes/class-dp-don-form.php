<?php
defined( 'ABSPATH' ) || exit;

class DP_Don_Form {

    const OPERATORS = [
        'MTN_MONEY_CI'    => [ 'label' => 'MTN Mobile Money', 'img' => 'mtn-money.png' ],
        'ORANGE_MONEY_CI' => [ 'label' => 'Orange Money',      'img' => 'orange-money.png' ],
        'FLOOZ_MONEY_CI'  => [ 'label' => 'Moov Money',        'img' => 'moov-money.png' ],
    ];

    public static function register(): void {
        add_shortcode( 'digitalpaye_don', [ __CLASS__, 'render' ] );
        add_shortcode( 'dp_don',          [ __CLASS__, 'render' ] );
        add_shortcode( 'dp_don_objectif', [ __CLASS__, 'render_objectif' ] );
        add_shortcode( 'dp_don_recents',  [ __CLASS__, 'render_recents' ] );
    }

    /* ────────────────────────────────────────────
       Formulaire principal
    ──────────────────────────────────────────── */
    public static function render( $atts ): string {
        $a = shortcode_atts( [
            'id'             => 'default',
            'title'          => 'Faire un Don',
            'subtitle'       => 'Votre générosité fait la différence',
            'cause'          => '',
            'amounts'        => '500,1000,2500,5000,10000,25000',
            'default_amount' => '2500',
            'allow_custom'   => 'yes',
            'min_amount'     => '100',
            'show_objectif'  => 'no',
            'objectif'       => '',
            'button_text'    => 'Faire mon Don',
        ], $atts, 'digitalpaye_don' );

        $amounts        = array_filter( array_map( 'absint', explode( ',', $a['amounts'] ) ) );
        $default_amount = absint( $a['default_amount'] );
        $uid            = 'dp-form-' . $a['id'] . '-' . wp_rand( 1000, 9999 );

        /* Objectif */
        $raised = 0; $pct = 0;
        if ( $a['show_objectif'] === 'yes' && $a['objectif'] ) {
            $raised = DP_Don_DB::get_raised_for( $a['cause'] ?: $a['id'] );
            $goal   = absint( $a['objectif'] );
            $pct    = $goal > 0 ? min( 100, round( ( $raised / $goal ) * 100 ) ) : 0;
        }

        ob_start(); ?>
        <div class="dp-don-wrapper" id="<?php echo esc_attr( $uid ); ?>" data-form-id="<?php echo esc_attr( $a['id'] ); ?>">

            <!-- En-tête -->
            <div class="dp-don-head">
                <div class="dp-don-head-icon">
                    <img src="<?php echo esc_url( DP_DON_URL . 'assets/images/digitalpaye-logo.png' ); ?>"
                         alt="DigitalPaye"
                         class="dp-don-head-logo"/>
                </div>
                <div class="dp-don-head-text">
                    <h3 class="dp-don-title"><?php echo esc_html( $a['title'] ); ?></h3>
                    <p class="dp-don-subtitle"><?php echo esc_html( $a['subtitle'] ); ?></p>
                </div>
                <?php
                $opts    = get_option( 'dp_don_settings', [] );
                $sandbox = ( $opts['sandbox'] ?? 'yes' ) === 'yes';
                if ( $sandbox ) : ?>
                <div class="dp-sandbox-badge">
                    <svg width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                    Mode Test
                </div>
                <?php endif; ?>
            </div>

            <!-- Objectif -->
            <?php if ( $a['show_objectif'] === 'yes' && $a['objectif'] ) : ?>
            <div class="dp-don-objectif">
                <div class="dp-obj-row">
                    <div class="dp-obj-raised">
                        <strong><?php echo number_format( $raised, 0, ',', ' ' ); ?></strong> F CFA
                        <span>collectés</span>
                    </div>
                    <div class="dp-obj-pct"><?php echo $pct; ?>%</div>
                </div>
                <div class="dp-obj-track">
                    <div class="dp-obj-bar" style="width:<?php echo esc_attr( $pct ); ?>%"></div>
                </div>
                <div class="dp-obj-goal">
                    Objectif : <strong><?php echo number_format( absint( $a['objectif'] ), 0, ',', ' ' ); ?></strong> F CFA
                </div>
            </div>
            <?php endif; ?>

            <!-- Corps du formulaire -->
            <div class="dp-don-body">

                <!-- ① Montant -->
                <div class="dp-don-step">
                    <div class="dp-step-head">
                        <span class="dp-step-num">1</span>
                        Choisissez un montant
                    </div>
                    <div class="dp-amounts-grid">
                        <?php foreach ( $amounts as $amt ) : ?>
                        <button type="button"
                                class="dp-amt-btn <?php echo $amt === $default_amount ? 'dp-amt-active' : ''; ?>"
                                data-amount="<?php echo esc_attr( $amt ); ?>">
                            <?php echo number_format( $amt, 0, ',', ' ' ); ?>
                            <span>F</span>
                        </button>
                        <?php endforeach; ?>
                        <?php if ( $a['allow_custom'] === 'yes' ) : ?>
                        <button type="button" class="dp-amt-btn dp-amt-custom" data-custom="1">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>
                            Autre
                        </button>
                        <?php endif; ?>
                    </div>
                    <?php if ( $a['allow_custom'] === 'yes' ) : ?>
                    <div class="dp-custom-wrap" style="display:none;">
                        <div class="dp-input-row">
                            <input type="number" class="dp-custom-input"
                                   placeholder="Ex. : 3 500"
                                   min="<?php echo esc_attr( $a['min_amount'] ); ?>"
                                   step="100" inputmode="numeric"/>
                            <span class="dp-input-unit">F CFA</span>
                        </div>
                    </div>
                    <?php endif; ?>
                    <input type="hidden" name="dp_amount" class="dp-amount-val" value="<?php echo esc_attr( $default_amount ); ?>"/>
                </div>

                <!-- ② Opérateur -->
                <div class="dp-don-step">
                    <div class="dp-step-head">
                        <span class="dp-step-num">2</span>
                        Choisissez votre opérateur
                    </div>
                    <div class="dp-ops-grid">
                        <?php foreach ( self::OPERATORS as $code => $op ) :
                            $img_url = DP_DON_URL . 'assets/images/' . $op['img'];
                        ?>
                        <label class="dp-op-card" data-op="<?php echo esc_attr( $code ); ?>">
                            <input type="radio" name="dp_don_op_<?php echo esc_attr( $uid ); ?>"
                                   value="<?php echo esc_attr( $code ); ?>" class="dp-op-radio"/>
                            <div class="dp-op-inner">
                                <img src="<?php echo esc_url( $img_url ); ?>"
                                     alt="<?php echo esc_attr( $op['label'] ); ?>"
                                     class="dp-op-img"/>
                                <span class="dp-op-name"><?php echo esc_html( $op['label'] ); ?></span>
                                <span class="dp-op-check">✓</span>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- ③ Numéro + OTP -->
                <div class="dp-don-step">
                    <div class="dp-step-head">
                        <span class="dp-step-num">3</span>
                        Vos coordonnées
                    </div>

                    <div class="dp-field-row">
                        <label class="dp-field-label">Numéro Mobile Money *</label>
                        <div class="dp-phone-row">
                            <span class="dp-phone-flag">🇨🇮 +225</span>
                            <input type="tel"
                                   name="dp_phone"
                                   class="dp-don-phone"
                                   placeholder="07XXXXXXXX"
                                   maxlength="10"
                                   inputmode="numeric"
                                   autocomplete="tel-national"/>
                        </div>
                    </div>

                    <div class="dp-otp-row dp-otp-section" style="display:none;">
                        <label class="dp-field-label">
                            Code OTP Orange Money *
                            <span class="dp-otp-tip">Composez <strong>#144*82#</strong> pour l'obtenir</span>
                        </label>
                        <input type="text" name="dp_otp" class="dp-don-otp dp-otp-input" placeholder="· · · ·" maxlength="4" minlength="4" inputmode="numeric" pattern="[0-9]{4}"/>
                    </div>

                    <!-- Toggle don anonyme -->
                    <div class="dp-anon-toggle-wrap">
                        <label class="dp-anon-toggle" for="dp-anon-<?php echo esc_attr( $uid ); ?>">
                            <input type="checkbox"
                                   id="dp-anon-<?php echo esc_attr( $uid ); ?>"
                                   name="dp_anonymous"
                                   class="dp-anon-checkbox"
                                   value="1"/>
                            <span class="dp-anon-switch"></span>
                            <div class="dp-anon-text">
                                <span class="dp-anon-label">Don anonyme</span>
                                <span class="dp-anon-sublabel">Vos informations ne seront pas associées au don</span>
                            </div>
                        </label>
                    </div>

                    <!-- Informations du donateur (masqué si anonyme) -->
                    <div class="dp-donor-info">
                        <div class="dp-field-2col">
                            <div class="dp-field-row">
                                <label class="dp-field-label">Prénom *</label>
                                <input type="text"
                                       name="dp_firstname"
                                       class="dp-don-firstname"
                                       placeholder="Votre prénom"
                                       autocomplete="given-name"/>
                            </div>
                            <div class="dp-field-row">
                                <label class="dp-field-label">Nom *</label>
                                <input type="text"
                                       name="dp_lastname"
                                       class="dp-don-name"
                                       placeholder="Votre nom de famille"
                                       autocomplete="family-name"/>
                            </div>
                        </div>
                        <div class="dp-field-2col">
                            <div class="dp-field-row">
                                <label class="dp-field-label">E-mail *</label>
                                <input type="email"
                                       name="dp_email"
                                       class="dp-don-email"
                                       placeholder="email@exemple.ci"
                                       autocomplete="email"/>
                            </div>
                            <div class="dp-field-row">
                                <label class="dp-field-label">Ville *</label>
                                <input type="text"
                                       name="dp_city"
                                       class="dp-don-city"
                                       placeholder="Abidjan"
                                       autocomplete="address-level2"/>
                            </div>
                        </div>
                        <?php if ( ! $a['cause'] ) : ?>
                        <div class="dp-field-row">
                            <label class="dp-field-label">Cause / Destination (optionnel)</label>
                            <input type="text"
                                   name="dp_cause"
                                   class="dp-don-cause"
                                   placeholder="Ex. : Éducation, Santé…"/>
                        </div>
                        <?php else : ?>
                        <input type="hidden" name="dp_cause" class="dp-don-cause" value="<?php echo esc_attr( $a['cause'] ); ?>"/>
                        <?php endif; ?>
                        <div class="dp-field-row">
                            <label class="dp-field-label">Message (optionnel)</label>
                            <textarea name="dp_message"
                                      class="dp-don-message"
                                      rows="2"
                                      placeholder="Un mot de soutien…"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Erreur -->
                <div class="dp-don-error" style="display:none;"></div>

                <!-- Bouton -->
                <button type="button"
                        class="dp-don-btn"
                        data-cause="<?php echo esc_attr( $a['cause'] ); ?>"
                        data-form-id="<?php echo esc_attr( $a['id'] ); ?>">
                    <span class="dp-btn-content">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 2L3 7v5c0 5.5 3.8 10.7 9 12 5.2-1.3 9-6.5 9-12V7L12 2z" fill="white" opacity=".3"/><path d="M9 12l2 2 4-4" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="dp-btn-txt"><?php echo esc_html( $a['button_text'] ); ?></span>
                    </span>
                    <svg class="dp-btn-spin" width="20" height="20" viewBox="0 0 24 24" fill="none" style="display:none;"><circle cx="12" cy="12" r="10" stroke="rgba(255,255,255,.3)" stroke-width="3"/><path d="M12 2a10 10 0 0 1 10 10" stroke="white" stroke-width="3" stroke-linecap="round"/></svg>
                </button>

                <!-- Pied de formulaire -->
                <div class="dp-don-foot">
                    <div class="dp-foot-secure">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none"><path d="M12 2L3 7v5c0 5.5 3.8 10.7 9 12 5.2-1.3 9-6.5 9-12V7L12 2z" fill="#23ae87"/></svg>
                        Transaction sécurisée SSL
                    </div>
                    <div class="dp-foot-ops">
                        <span>Orange Money</span>
                        <span>MTN Mobile Money</span>
                        <span>Flooz Money</span>
                    </div>
                    <div class="dp-foot-brand">Propulsé par <strong>Digitalpaye Inc.</strong></div>
                </div>

            </div><!-- .dp-don-body -->

            <!-- État succès -->
            <div class="dp-don-success" style="display:none;">
                <div class="dp-success-anim">
                    <svg viewBox="0 0 80 80" xmlns="http://www.w3.org/2000/svg" width="80" height="80">
                        <circle cx="40" cy="40" r="40" fill="#1d1e25"/>
                        <path d="M24 40l12 12 20-24" stroke="#23ae87" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                    </svg>
                </div>
                <h3>Merci pour votre don !</h3>
                <p class="dp-suc-amount"></p>
                <p class="dp-suc-ref"></p>
                <p class="dp-suc-msg">Votre générosité contribue à un avenir meilleur.</p>
                <div class="dp-state-actions">
                    <button type="button" class="dp-action-btn dp-action-redo">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path d="M23 4v6h-6"/>
                            <path d="M20.49 15a9 9 0 11-2.12-9.36L23 10"/>
                        </svg>
                        Refaire un don
                    </button>
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="dp-action-btn dp-action-home">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                            <polyline points="9 22 9 12 15 12 15 22"/>
                        </svg>
                        Retour à l'accueil
                    </a>
                </div>
            </div>

            <!-- État en attente -->
            <div class="dp-don-pending" style="display:none;">
                <div class="dp-pending-anim">
                    <svg viewBox="0 0 80 80" xmlns="http://www.w3.org/2000/svg" width="80" height="80">
                        <circle cx="40" cy="40" r="40" fill="#1d1e25"/>
                        <text x="40" y="52" text-anchor="middle" font-size="32">⏳</text>
                    </svg>
                </div>
                <h3>Paiement en attente</h3>
                <p class="dp-pend-instructions">Vérifiez votre téléphone et <strong>confirmez la transaction</strong> pour finaliser votre don.</p>
                <p class="dp-pend-ref"></p>
                <div class="dp-pend-timer-wrap">
                    <div class="dp-pend-timer-bar"><div class="dp-pend-timer-fill"></div></div>
                    <div class="dp-pend-timer-info">
                        <span class="dp-pend-poll-status">🔄 Vérification en cours…</span>
                        <span class="dp-pend-countdown">2:00</span>
                    </div>
                </div>
                <p class="dp-pend-hint">Vérification automatique toutes les 10 secondes</p>
            </div>

            <!-- État échec / transaction refusée -->
            <div class="dp-don-failure" style="display:none;">
                <div class="dp-failure-anim">
                    <svg viewBox="0 0 80 80" xmlns="http://www.w3.org/2000/svg" width="80" height="80">
                        <circle cx="40" cy="40" r="40" fill="#1d1e25"/>
                        <path d="M27 27l26 26M53 27L27 53" stroke="#e74c3c" stroke-width="4" stroke-linecap="round"/>
                    </svg>
                </div>
                <h3>Paiement non abouti</h3>
                <p class="dp-fail-msg">Votre don n'a pas pu être traité. Vérifiez votre solde Mobile Money et réessayez.</p>
                <p class="dp-fail-ref"></p>
                <div class="dp-state-actions">
                    <button type="button" class="dp-action-btn dp-action-redo dp-retry-btn">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path d="M1 4v6h6"/>
                            <path d="M3.51 15a9 9 0 102.13-9.36L1 10"/>
                        </svg>
                        Réessayer le don
                    </button>
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="dp-action-btn dp-action-home">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                            <polyline points="9 22 9 12 15 12 15 22"/>
                        </svg>
                        Retour à l'accueil
                    </a>
                </div>
                <div class="dp-foot-brand" style="margin-top:16px;">Propulsé par <strong>Digitalpaye Inc.</strong></div>
            </div>

        </div>
        <?php
        return ob_get_clean();
    }

    /* ─── Thermomètre d'objectif ─── */
    public static function render_objectif( $atts ): string {
        $a = shortcode_atts( [
            'cause'   => '',
            'objectif'=> '100000',
            'titre'   => 'Objectif de collecte',
        ], $atts );

        $raised = DP_Don_DB::get_raised_for( $a['cause'] );
        $goal   = absint( $a['objectif'] );
        $pct    = $goal > 0 ? min( 100, round( ( $raised / $goal ) * 100 ) ) : 0;

        ob_start(); ?>
        <div class="dp-objectif-widget">
            <div class="dp-obj-titre"><?php echo esc_html( $a['titre'] ); ?></div>
            <div class="dp-obj-track dp-obj-track-lg">
                <div class="dp-obj-bar" style="width:<?php echo esc_attr( $pct ); ?>%">
                    <span class="dp-obj-bar-pct"><?php echo $pct; ?>%</span>
                </div>
            </div>
            <div class="dp-obj-nums">
                <span><strong><?php echo number_format( $raised, 0, ',', ' ' ); ?></strong> F CFA collectés</span>
                <span>Objectif : <strong><?php echo number_format( $goal, 0, ',', ' ' ); ?></strong> F CFA</span>
            </div>
        </div>
        <?php return ob_get_clean();
    }

    /* ─── Donateurs récents ─── */
    public static function render_recents( $atts ): string {
        $a = shortcode_atts( [ 'cause' => '', 'limite' => '5' ], $atts );
        $rows = DP_Don_DB::get_donations( [
            'status'  => 'completed',
            'cause'   => $a['cause'],
            'per_page'=> absint( $a['limite'] ),
        ] );

        if ( empty( $rows ) ) {
            return '<p class="dp-no-donors">Soyez le premier à faire un don !</p>';
        }

        ob_start(); ?>
        <div class="dp-recents-widget">
            <div class="dp-recents-titre">Donateurs récents</div>
            <ul class="dp-recents-list">
            <?php foreach ( $rows as $d ) : ?>
                <li class="dp-rec-item">
                    <div class="dp-rec-avatar"><?php echo esc_html( strtoupper( mb_substr( $d->anonymous ? 'A' : $d->name, 0, 1 ) ) ); ?></div>
                    <div class="dp-rec-info">
                        <strong><?php echo esc_html( $d->anonymous ? 'Anonyme' : $d->name ); ?></strong>
                        <?php if ( $d->message ) : ?>
                        <em>"<?php echo esc_html( wp_trim_words( $d->message, 10 ) ); ?>"</em>
                        <?php endif; ?>
                    </div>
                    <div class="dp-rec-amount"><?php echo number_format( $d->amount, 0, ',', ' ' ); ?> <small>F CFA</small></div>
                </li>
            <?php endforeach; ?>
            </ul>
        </div>
        <?php return ob_get_clean();
    }
}
