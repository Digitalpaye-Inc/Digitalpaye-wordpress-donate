=== Digitalpaye — Don en ligne ===
Contributors: digitalpayeinc
Tags: don, donation, mobile money, orange money, mtn, moov money, cote d'ivoire, xof, cfa
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0+

Collectez des dons avec Digitalpaye — Orange Money, MTN Mobile Money & Moov Money. Côte d'Ivoire (XOF / F CFA).

== Description ==

= Opérateurs =
* 🟠 Orange Money (+ code OTP #144*82#)
* 🟡 MTN Mobile Money
* 🔵 Moov Money

= Fonctionnalités =
* Formulaire de don avec montants prédéfinis + libre
* OTP automatique pour Orange Money
* Objectif de collecte avec barre de progression
* Donateurs récents
* Don anonyme
* E-mails de confirmation
* Tableau de bord admin (stats, liste des dons)
* Shortcodes + bloc Gutenberg

= Flux API =
1. POST /v1/auth  Basic base64(api_key:api_secret) → JWT
2. POST /v1/collecte/mobile-money  Bearer JWT

= Shortcodes =
[digitalpaye_don]
[digitalpaye_don title="Titre" amounts="1000,5000,10000" cause="ecole" show_objectif="yes" objectif="500000"]
[dp_don_objectif cause="ecole" objectif="500000"]
[dp_don_recents cause="ecole" limite="5"]

== Installation ==
1. Extensions > Téléverser le ZIP
2. Activer
3. Digitalpaye Don > Paramètres > Saisir API Key + API Secret
4. Insérer [digitalpaye_don] dans une page

== Changelog ==
= 1.0.0 = Version initiale — Digitalpaye Inc.
