/**
 * Digitalpaye — Don en ligne | Frontend JS v1.2.1
 * © Digitalpaye Inc. — Côte d'Ivoire 🇨🇮
 *
 * Flux de paiement :
 *  1. Soumission → AJAX dp_don_start
 *  2a. statusCode 504 / échec API → page Échec
 *  2b. status PENDING (200/201/202) → page Attente + polling toutes les 10s (max 2 min)
 *      - SUCCESSFUL → page Succès
 *      - FAILED / CANCELLED → page Échec
 *      - Timeout 2 min → page Échec
 *  2c. status SUCCESSFUL direct → page Succès
 */
(function ($) {
    'use strict';

    var DP = window.dpDon || { i18n: {}, ajax_url: '', nonce: '' };

    /* ══════════════════════════════════════════════
       Initialisation d'un formulaire
    ══════════════════════════════════════════════ */
    function initForm($w) {

        /* ── Sélecteurs ── */
        var $amts        = $w.find('.dp-amt-btn');
        var $customBtn   = $w.find('.dp-amt-custom');
        var $customWrap  = $w.find('.dp-custom-wrap');
        var $customInp   = $w.find('.dp-custom-input');
        var $amountVal   = $w.find('.dp-amount-val');
        var $opCards     = $w.find('.dp-op-card');
        var $opRadios    = $w.find('.dp-op-radio');
        var $otpSection  = $w.find('.dp-otp-section');
        var $errorBox    = $w.find('.dp-don-error');
        var $btn         = $w.find('.dp-don-btn');
        var $btnTxt      = $btn.find('.dp-btn-txt');
        var $btnSpin     = $btn.find('.dp-btn-spin');
        var $btnContent  = $btn.find('.dp-btn-content');
        var $body        = $w.find('.dp-don-body');
        var $success     = $w.find('.dp-don-success');
        var $pending     = $w.find('.dp-don-pending');
        var $failure     = $w.find('.dp-don-failure');
        var origBtnTxt   = $btnTxt.text();

        /* Variables de polling */
        var pollTimer     = null;
        var countdownTimer = null;

        /* ── Montants prédéfinis ── */
        $amts.not($customBtn).on('click', function () {
            $amts.removeClass('dp-amt-active');
            $(this).addClass('dp-amt-active');
            $amountVal.val($(this).data('amount'));
            $customWrap.slideUp(180);
            $customBtn.removeClass('dp-amt-active');
        });

        $customBtn.on('click', function () {
            $amts.removeClass('dp-amt-active');
            $(this).addClass('dp-amt-active');
            $amountVal.val('');
            $customWrap.slideDown(200);
            $customInp.focus();
        });

        $customInp.on('input', function () {
            var v = parseInt($(this).val(), 10);
            $amountVal.val(isNaN(v) || v < 1 ? '' : v);
        });

        /* ── Sélection opérateur ── */
        $opCards.on('click', function () {
            var $radio = $(this).find('.dp-op-radio');
            $radio.prop('checked', true).trigger('change');
            $w.find('.dp-op-inner').removeClass('dp-op-selected');
            $(this).find('.dp-op-inner').addClass('dp-op-selected');
        });

        $opRadios.on('change', function () {
            if ($(this).val() === 'ORANGE_MONEY_CI') {
                $otpSection.slideDown(200);
            } else {
                $otpSection.slideUp(160);
                $w.find('.dp-don-otp').val('');
            }
        });

        /* ── Format téléphone & OTP ── */
        $w.find('.dp-don-phone').on('input', function () {
            $(this).val($(this).val().replace(/\D/g, '').substring(0, 10));
        });
        $w.find('.dp-don-otp').on('input', function () {
            $(this).val($(this).val().replace(/\D/g, '').substring(0, 6));
        });

        /* ── Lecture champs ── */
        function getVal(selector) {
            return $w.find(selector).val() || '';
        }

        /* ── Validation ── */
        function validate() {
            var amount   = parseInt(getVal('.dp-amount-val'), 10);
            var operator = $opRadios.filter(':checked').val() || '';
            var phone    = getVal('.dp-don-phone').replace(/\D/g, '');
            var otp      = getVal('.dp-don-otp').trim();
            var isAnon   = $w.find('.dp-anon-checkbox').is(':checked');
            var fname    = getVal('.dp-don-firstname').trim();
            var lname    = getVal('.dp-don-name').trim();
            var email    = getVal('.dp-don-email').trim();
            var city     = getVal('.dp-don-city').trim();

            if (!amount || amount < 100)  return 'Montant minimum : 100 F CFA.';
            if (!operator)                return 'Veuillez choisir votre opérateur Mobile Money.';
            if (phone.length < 8)         return 'Numéro Mobile Money invalide (min. 8 chiffres).';
            // Valider infos donateur seulement si pas anonyme
            if (!isAnon) {
                if (!fname)  return 'Veuillez saisir votre prénom.';
                if (!lname)  return 'Veuillez saisir votre nom.';
                if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return 'Adresse e-mail invalide.';
                if (!city)   return 'Veuillez saisir votre ville.';
            }
            if (operator === 'ORANGE_MONEY_CI' && !otp) return 'Code OTP requis pour Orange Money (composez #144*82#).';
            return null;
        }

        /* ── Helpers UI ── */
        function showError(msg) {
            $errorBox.html('⚠️ ' + msg).slideDown(200);
            try { $errorBox[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch(e){}
        }
        function hideError() { $errorBox.slideUp(150); }

        function setLoading(on) {
            $btn.prop('disabled', on);
            if (on) { $btnContent.hide(); $btnSpin.show(); }
            else    { $btnSpin.hide(); $btnContent.show(); $btnTxt.text(origBtnTxt); }
        }

        /* ── Afficher page Succès ── */
        function showSuccess(amount, ref, $from) {
            $from = $from || $body;
            $from.fadeOut(300, function () {
                $w.find('.dp-suc-amount').text(fmt(amount) + ' F CFA');
                $w.find('.dp-suc-ref').text(ref ? 'Réf : ' + ref : '');
                $success.fadeIn(400);
            });
        }

        /* ── Afficher page Échec ── */
        function showFailure(ref, customMsg, $from) {
            stopPolling();
            $from = $from || $body;
            $from.fadeOut(300, function () {
                $w.find('.dp-fail-ref').text(ref ? 'Réf : ' + ref : '');
                if (customMsg) $w.find('.dp-fail-msg').text(customMsg);
                $failure.fadeIn(400);
            });
        }

        /* ── Afficher page Attente et démarrer polling ── */
        function showPending(ref, amount) {
            $body.fadeOut(300, function () {
                $w.find('.dp-pend-ref').text(ref ? 'Transaction : ' + ref : '');
                // Réinitialiser la barre de progression
                $w.find('.dp-pend-timer-fill').css({ width: '100%', transition: 'none' });
                $w.find('.dp-pend-countdown').text('2:00');
                $pending.fadeIn(400, function () {
                    // Lancer la barre de progression (2 min = 120s)
                    setTimeout(function () {
                        $w.find('.dp-pend-timer-fill').css({
                            transition: 'width 120s linear',
                            width: '0%'
                        });
                    }, 50);
                });
            });
            startPolling(ref, amount);
        }

        /* ── Arrêt du polling ── */
        function stopPolling() {
            if (pollTimer)      { clearInterval(pollTimer);  pollTimer = null; }
            if (countdownTimer) { clearInterval(countdownTimer); countdownTimer = null; }
        }

        /* ── Polling toutes les 10s pendant 2 min max ── */
        function startPolling(ref, amount) {
            stopPolling(); // sécurité

            var MAX_ATTEMPTS = 12;  // 12 × 10s = 120s
            var attempts     = 0;
            var remaining    = 120; // secondes

            /* Minuterie d'affichage */
            countdownTimer = setInterval(function () {
                remaining = Math.max(0, remaining - 1);
                var m = Math.floor(remaining / 60);
                var s = remaining % 60;
                $w.find('.dp-pend-countdown').text(m + ':' + (s < 10 ? '0' : '') + s);
            }, 1000);

            /* Polling */
            pollTimer = setInterval(function () {
                attempts++;

                $w.find('.dp-pend-poll-status').text('🔄 Vérification ' + attempts + '/' + MAX_ATTEMPTS + '…');

                $.ajax({
                    url     : DP.ajax_url,
                    type    : 'POST',
                    data    : {
                        action : 'dp_don_check',
                        nonce  : DP.nonce,
                        ref    : ref
                    },
                    dataType: 'json',
                    timeout : 15000
                })
                .done(function (res) {
                    if (!res || typeof res !== 'object') return;

                    if (res.success) {
                        var status = ((res.data || {}).status || '').toLowerCase();

                        if (status === 'successful' || status === 'succ') {
                            stopPolling();
                            showSuccess(amount, ref, $pending);
                        } else if (status === 'failed' || status === 'fail' || status === 'cancelled') {
                            showFailure(ref, null, $pending);
                        }
                        /* Si 'pending' → continuer à attendre */
                    }
                    /* Si res.success===false → réseau / auth → continuer à attendre */
                })
                .fail(function () {
                    /* Erreur réseau temporaire : on continue le polling */
                });

                /* Timeout : 2 minutes écoulées */
                if (attempts >= MAX_ATTEMPTS) {
                    stopPolling();
                    $w.find('.dp-pend-countdown').text('0:00');
                    showFailure(
                        ref,
                        'Le délai de confirmation a expiré. Si vous avez été débité, contactez le support Digitalpaye.',
                        $pending
                    );
                }

            }, 10000); // toutes les 10 secondes
        }

        /* ── Bouton "Réessayer" sur la page Échec ── */
        /* ── Reset complet vers le formulaire ── */
        function resetToForm($from) {
            $from.fadeOut(200, function () {
                // Reset messages
                $w.find('.dp-fail-msg').text('Votre don n\'a pas pu être traité. Vérifiez votre solde Mobile Money et réessayez.');
                $w.find('.dp-fail-ref').text('');
                $w.find('.dp-suc-amount').text('');
                $w.find('.dp-suc-ref').text('');
                // Reset bouton
                setLoading(false);
                $btn.find('.dp-btn-txt').text($btn.data('original-text') || 'Faire mon Don');
                // Reset opérateur
                $opRadios.prop('checked', false);
                $w.find('.dp-op-inner').css({ borderColor: '', background: '' });
                $otpSection.slideUp(0);
                // Reset montant — remettre le default actif
                $w.find('.dp-amt-btn.dp-amt-active').first().trigger('click');
                hideError();
                $body.fadeIn(300);
            });
        }

        $failure.find('.dp-retry-btn').on('click', function () {
            resetToForm($failure);
        });

        /* ── Refaire un don depuis la page succès ── */
        $success.find('.dp-action-redo').on('click', function () {
            resetToForm($success);
        });

        /* ── Soumission ── */
        $btn.on('click', function () {
            hideError();

            var err = validate();
            if (err) { showError(err); return; }

            setLoading(true);

            var amount   = parseInt(getVal('.dp-amount-val'), 10);
            var operator = $opRadios.filter(':checked').val() || '';
            var phone    = getVal('.dp-don-phone').replace(/\D/g, '');
            var otp      = getVal('.dp-don-otp').trim();
            var fname    = getVal('.dp-don-firstname').trim();
            var lname    = getVal('.dp-don-name').trim();
            var email    = getVal('.dp-don-email').trim();
            var city     = getVal('.dp-don-city').trim();
            var cause    = getVal('.dp-don-cause').trim();
            var message  = getVal('.dp-don-message').trim();
            var formId   = $w.data('form-id') || 'default';

            var isAnon  = $w.find('.dp-anon-checkbox').is(':checked');

            var payload = {
                action    : 'dp_don_start',
                nonce     : DP.nonce,
                amount    : amount,
                operator  : operator,
                phone     : phone,
                otp_code  : otp,
                firstname : isAnon ? 'Donateur' : fname,
                name      : isAnon ? 'Anonyme'  : lname,
                email     : isAnon ? 'don@noreply.ci' : email,
                city      : isAnon ? 'Abidjan'  : city,
                cause     : cause,
                message   : message,
                form_id   : formId,
                anonymous : isAnon ? '1' : '0'
            };

            $.ajax({
                url     : DP.ajax_url,
                type    : 'POST',
                data    : payload,
                dataType: 'json',
                timeout : 35000
            })
            .done(function (res) {
                setLoading(false);

                if (!res || typeof res !== 'object') {
                    showError('Réponse inattendue du serveur.');
                    return;
                }

                if (res.success) {
                    var status = ((res.data || {}).status || '').toLowerCase();
                    var ref    = (res.data || {}).ref || '';

                    if (status === 'successful' || status === 'succ') {
                        /* Succès immédiat */
                        showSuccess(amount, ref, $body);
                    } else if (status === 'pending' || status === '') {
                        /* En attente → polling */
                        showPending(ref, amount);
                    } else {
                        /* Autre statut inconnu → page échec */
                        showFailure(ref);
                    }

                } else {
                    var type = ((res.data || {}).type) || '';
                    var msg  = ((res.data || {}).message) || 'Erreur inattendue. Veuillez réessayer.';

                    if (type === 'payment_failed') {
                        /* Erreur de paiement (504, refus opérateur…) → page Échec */
                        showFailure('');
                    } else {
                        /* Erreur de validation → message inline */
                        showError(msg);
                    }
                }
            })
            .fail(function (xhr) {
                setLoading(false);
                var msg = 'Erreur réseau. Veuillez réessayer.';
                try {
                    var json = JSON.parse(xhr.responseText);
                    if (json && json.data && json.data.message) msg = json.data.message;
                } catch(e) {}
                showError(msg);
            });
        });
    }

    /* ── Barres de progression objectif ── */
    function animateBars() {
        $('.dp-obj-bar').each(function () {
            var $b = $(this), w = $b[0].style.width;
            $b.css('width', '0');
            setTimeout(function () { $b.css('width', w); }, 400);
        });
    }

    function fmt(n) {
        return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }

    $(function () {
        // Sauvegarder le texte original du bouton don
        $('.dp-don-btn .dp-btn-txt').each(function () {
            $(this).closest('.dp-don-btn').data('original-text', $(this).text().trim());
        });
        $('.dp-don-wrapper').each(function () { initForm($(this)); });
        animateBars();

        /* ── Don anonyme ── */
        $('.dp-anon-checkbox').on('change', function() {
            var $wrapper   = $(this).closest('.dp-don-wrapper');
            var $donorInfo = $wrapper.find('.dp-donor-info');
            var isAnon     = $(this).is(':checked');

            if (isAnon) {
                $donorInfo.slideUp(180);
                $donorInfo.find('input, select, textarea').each(function() {
                    $(this).data('was-required', $(this).prop('required'));
                    $(this).prop('required', false).removeAttr('required');
                });
            } else {
                $donorInfo.slideDown(180);
                $donorInfo.find('input, select, textarea').each(function() {
                    if ($(this).data('was-required')) {
                        $(this).prop('required', true).attr('required', '');
                    }
                });
            }
        });
    });

})(jQuery);

