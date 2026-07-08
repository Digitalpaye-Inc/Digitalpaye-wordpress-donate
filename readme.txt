# Digitalpaye — Don en ligne

Plugin WordPress pour collecter des dons en ligne via **Mobile Money** en Côte d'Ivoire : Orange Money, MTN Mobile Money et Moov Money (Flooz), propulsé par l'API [Digitalpaye](https://digitalpaye.com).

**Version :** 1.2.1 · **WordPress :** 5.8+ · **PHP :** 7.4+ · **Licence :** GPL-2.0+

## Sommaire

- [Fonctionnalités](#fonctionnalités)
- [Aperçu](#aperçu)
- [Prérequis](#prérequis)
- [Installation](#installation)
- [Configuration](#configuration)
- [Utilisation](#utilisation)
  - [Shortcodes](#shortcodes)
- [Fonctionnement technique](#fonctionnement-technique)
  - [Flux de paiement](#flux-de-paiement)
  - [Webhook](#webhook)
  - [Base de données](#base-de-données)
- [Structure du projet](#structure-du-projet)
- [Sécurité](#sécurité)
- [Limitations connues](#limitations-connues)
- [Contribuer](#contribuer)
- [Changelog](#changelog)
- [Licence](#licence)

## Fonctionnalités

- 🟠 **Orange Money** avec saisie du code OTP (`#144*82#`)
- 🟡 **MTN Mobile Money**
- 🔵 **Moov Money** (Flooz)
- Formulaire de don avec montants prédéfinis + montant libre
- Objectif de collecte avec barre de progression (thermomètre)
- Liste des donateurs récents
- Option de don anonyme
- E-mails de confirmation (donateur + administrateur)
- Vérification du statut par polling AJAX + réception de webhook
- Tableau de bord admin (statistiques, historique des dons)
- Shortcodes réutilisables sur plusieurs pages/causes
- Mode sandbox (test) et mode production

## Aperçu

Le plugin ajoute un formulaire de don en 3 étapes (montant → opérateur → coordonnées), directement intégrable dans n'importe quelle page ou article via un shortcode.

## Prérequis

- WordPress 5.8 ou supérieur
- PHP 7.4 ou supérieur
- Un compte marchand [Digitalpaye](https://digitalpaye.com) avec des clés API (`api_key` / `api_secret`)
- HTTPS activé sur le site (recommandé pour la réception du webhook et la sécurité des transactions)

## Installation

1. Téléchargez le plugin (ZIP) depuis ce dépôt ou clonez-le dans `wp-content/plugins/` :
   ```bash
   git clone https://github.com/<votre-org>/digitalpaye-donations.git wp-content/plugins/digitalpaye-donations
   ```
2. Dans l'administration WordPress : **Extensions > Ajouter > Téléverser une extension** (si vous utilisez le ZIP), ou activez directement le dossier cloné.
3. Activez le plugin **Digitalpaye — Don en ligne**.
4. Allez dans **Digitalpaye Don > Paramètres** et renseignez vos clés API.

## Configuration

Dans **Digitalpaye Don > Paramètres** :

| Champ | Description |
|---|---|
| Clé API (publique) | Fournie par votre tableau de bord marchand Digitalpaye |
| Clé secrète (API secret) | Fournie par votre tableau de bord marchand Digitalpaye |
| Secret du webhook | Utilisé pour vérifier la signature HMAC-SHA256 des notifications entrantes |
| Mode Sandbox | Active le mode test (aucune transaction réelle) |
| E-mail administrateur | Adresse recevant les notifications de nouveaux dons |

L'URL à renseigner côté tableau de bord Digitalpaye pour recevoir les webhooks est :

```
https://votre-site.com/wp-admin/admin-ajax.php?action=dp_don_webhook
```

## Utilisation

### Shortcodes

**Formulaire de don complet**

```
[digitalpaye_don]
```

Avec options :

```
[digitalpaye_don title="Titre" subtitle="Sous-titre" amounts="1000,5000,10000" default_amount="5000" cause="ecole" show_objectif="yes" objectif="500000" button_text="Faire mon Don"]
```

| Attribut | Défaut | Description |
|---|---|---|
| `id` | `default` | Identifiant du formulaire (utile pour distinguer plusieurs formulaires sur le site) |
| `title` | `Faire un Don` | Titre affiché |
| `subtitle` | `Votre générosité fait la différence` | Sous-titre |
| `cause` | *(vide)* | Cause/destination associée au don (masque le champ libre si renseigné) |
| `amounts` | `500,1000,2500,5000,10000,25000` | Liste des montants prédéfinis (F CFA) |
| `default_amount` | `2500` | Montant sélectionné par défaut |
| `allow_custom` | `yes` | Autoriser un montant libre |
| `min_amount` | `100` | Montant minimum acceptable |
| `show_objectif` | `no` | Afficher la barre d'objectif de collecte |
| `objectif` | *(vide)* | Montant cible en F CFA |
| `button_text` | `Faire mon Don` | Texte du bouton d'action |

**Barre d'objectif seule (thermomètre)**

```
[dp_don_objectif cause="ecole" objectif="500000" titre="Objectif de collecte"]
```

**Liste des donateurs récents**

```
[dp_don_recents cause="ecole" limite="5"]
```

## Fonctionnement technique

### Flux de paiement

1. **Authentification** — `POST /v1/auth/token` avec `Authorization: Basic base64(clé_publique:secret)` → retourne un `access_token` JWT (mis en cache le temps de sa validité).
2. **Initiation de la collecte** — `POST /v1/transactions/collect` avec `Authorization: Bearer <token>`, incluant le montant, l'opérateur, les infos payeur et, pour Orange Money, le code OTP.
3. **Vérification du statut** — `GET /v1/transactions/{reference}` avec `Authorization: Bearer <token>`, interrogé par polling côté client (`assets/js/don.js`) toutes les 10 secondes pendant 2 minutes.

Trois requêtes AJAX WordPress gèrent le cycle de vie du don :

| Action AJAX | Rôle |
|---|---|
| `dp_don_start` | Valide le formulaire, enregistre le don en base (statut `pending`) et lance la collecte auprès de l'API |
| `dp_don_check` | Interroge le statut d'une transaction en cours (polling) |
| `dp_don_webhook` | Point d'entrée pour les notifications asynchrones envoyées par Digitalpaye |

### Webhook

Le endpoint `dp_don_webhook` vérifie la signature HMAC-SHA256 envoyée dans l'en-tête `X-DigitalPaye-Signature` (ou `X-DP-Signature`) à l'aide du secret configuré, puis met à jour le statut du don correspondant. Il prend en charge plusieurs formats de payload envoyés par l'API Digitalpaye (collecte directe, commande/checkout, ancien format).

Statuts gérés : `SUCCESSFUL` / `SUCC` → `completed`, `FAILED` / `FAIL` → `failed`, `CANCELLED` / `CANCELED` → `cancelled`, `PENDING` / `INITIATED` / `PROCESSING` → `pending`.

### Base de données

À l'activation, le plugin crée la table `{prefix}_dp_donations` :

| Colonne | Type | Description |
|---|---|---|
| `id` | BIGINT | Identifiant unique |
| `transaction_id` | VARCHAR(120) | Identifiant unique de transaction |
| `amount` | BIGINT | Montant du don |
| `currency` | VARCHAR(10) | Devise (`XOF` par défaut) |
| `operator` | VARCHAR(40) | Opérateur Mobile Money utilisé |
| `name`, `email`, `phone` | VARCHAR | Coordonnées du donateur |
| `cause` | VARCHAR(300) | Cause/destination du don |
| `message` | TEXT | Message optionnel |
| `anonymous` | TINYINT(1) | Don anonyme ou non |
| `status` | VARCHAR(20) | `pending`, `completed`, `failed`, `cancelled` |
| `form_id` | VARCHAR(80) | Identifiant du formulaire d'origine |
| `created_at`, `updated_at` | DATETIME | Horodatage |

## Structure du projet

```
digitalpaye-donations/
├── digitalpaye-donations.php     # Fichier principal, hooks AJAX, envoi d'e-mails
├── includes/
│   ├── class-dp-don-api.php      # Client API Digitalpaye (auth, collecte, vérification)
│   ├── class-dp-don-db.php       # Accès base de données (table dons)
│   ├── class-dp-don-admin.php    # Pages d'administration (tableau de bord, liste, réglages)
│   └── class-dp-don-form.php     # Shortcodes et rendu du formulaire
├── assets/
│   ├── css/                      # Styles du formulaire et de l'admin
│   ├── js/                       # Logique front-end (soumission, polling, animations)
│   └── images/                   # Logos des opérateurs et de Digitalpaye
└── readme.txt                    # Metadata au format WordPress.org
```

## Sécurité

- Toutes les entrées utilisateur sont assainies (`sanitize_text_field`, `sanitize_email`, `absint`, etc.) et les nonces WordPress (`check_ajax_referer`) protègent les actions AJAX `dp_don_start` et `dp_don_check`.
- Les montants, numéros de téléphone et adresses e-mail sont validés côté serveur avant tout appel à l'API.
- Les clés API et le secret webhook sont stockés via l'API Options de WordPress ; le champ `api_secret` est affiché en `type="password"` dans l'admin.
- La signature du webhook est vérifiée avec `hash_equals()` pour éviter les attaques par timing.

## Limitations connues

- Le champ **Secret du webhook** est présent dans le formulaire de réglages mais n'est actuellement pas persisté par la fonction `DP_Don_Admin::sanitize()` — à corriger avant mise en production si vous comptez utiliser la vérification de signature du webhook (PR bienvenue 🙏).
- Le mode sandbox n'est pas transmis à l'API elle-même : il dépend actuellement des clés utilisées côté tableau de bord Digitalpaye.
- Le préfixe téléphonique est actuellement figé sur `+225` (Côte d'Ivoire).

## Contribuer

Les contributions sont les bienvenues !

1. Forkez le dépôt
2. Créez une branche (`git checkout -b feature/ma-fonctionnalite`)
3. Commitez vos changements
4. Ouvrez une Pull Request en décrivant clairement le changement et son impact

Merci de conserver le style de code existant (PHP typé, sanitation systématique des entrées, respect des conventions WordPress).

## Changelog

**1.2.1**
- Migration vers l'API Digitalpaye v2 (`/v1/auth/token`, `/v1/transactions/collect`, `/v1/transactions/{reference}`)
- Prise en charge de plusieurs formats de payload webhook

**1.0.0**
- Version initiale — Digitalpaye Inc.

## Licence

GPL-2.0+ — voir [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)

---

Développé par [Digitalpaye Inc.](https://digitalpaye.com) 🇨🇮