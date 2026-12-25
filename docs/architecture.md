# Architecture

Application Symfony 8.2 monolithique, rendue côté serveur (Twig), avec un peu d’interactivité via Stimulus/Turbo.

## Routage et langues

- Toutes les pages publiques sont préfixées par la langue : `/fr`, `/nl`, `/en` (`config/routes.yaml`). `/` redirige (301) vers `/fr/` (`RootController`).
- Routes hors préfixe : `/sitemap.xml`, `/health`, `/stripe/webhook`, et l’upload média admin.
- `LocaleListener` fixe la langue de la requête ; le sélecteur de langue pointe directement vers la même page dans l’autre langue.
- Textes : `translations/messages.{fr,nl,en}.yaml` et `validators.*.yaml`. **Aucun texte en dur dans les templates** : un test bloque la CI si une clé manque dans une langue.
- L’éditeur de traductions de l’admin n’écrit pas dans `translations/` : il enregistre seulement les textes modifiés dans `var/translations/<env>/` (préservé au déploiement), appliqués par un décorateur du translator.

## Code (`src/`)

| Dossier | Rôle |
|---|---|
| `Controller/` | Pages publiques, panier, paiement, compte, newsletter, webhook Stripe, santé, sitemap |
| `Controller/Admin/` | Tableau de bord et CRUD EasyAdmin (formules, commandes, utilisateurs, médias) |
| `Entity/`, `Repository/` | `User`, `Order`, `ParticipationTier`, `MediaItem`, `NewsletterConfirmation`, `PaymentReceipt`, `StripeProcessedEvent` |
| `Cart/` | Panier en session (lignes, quantités, dons libres) |
| `Participation/` | Catalogue des formules (prix × quantité, bornes) |
| `Service/` | Stripe (checkout, webhook, reçus), e-mails, upload média, anonymisation de compte, masquage des données personnelles dans les logs |
| `EventListener/`, `EventSubscriber/` | Langue, en-têtes de sécurité (CSP, HSTS…), invalidation du cache médias, variables Twig globales |
| `Command/` | Commandes console (voir ci-dessous) |
| `Twig/Component/` | Composants Twig (en-tête du site, bandeau) |

## Paiement

1. Le panier est converti en commande `Order` « draft » persistée **avant** l’appel Stripe.
2. `StripePaymentService` crée une session Stripe Checkout (clé d’idempotence par commande, `order_id` en métadonnée).
3. Stripe appelle `POST /stripe/webhook` : signature vérifiée, montant et devise (EUR) contrôlés, traitement idempotent (`StripeProcessedEvent`) sur commande verrouillée. Événements : `checkout.session.completed`, `checkout.session.expired`, `payment_intent.payment_failed`.
4. Un reçu `PaymentReceipt` est envoyé par e-mail (si `PAYMENT_RECEIPTS_SEND_ENABLED=1`) ; les envois en échec sont rejoués par `app:send-payment-receipts`.

## Médias

- Images du carrousel/galerie : entité `MediaItem`, fichiers envoyés via l’admin dans `public/img/ruelle/` (contenu réel validé, nom aléatoire, PHP/SVG refusés).
- Images d’origine du projet : `assets/img/` (servies par AssetMapper avec empreinte de version).

## Front

- AssetMapper + `importmap.php` : les dépendances JS sont vendorisées dans `assets/vendor/`, aucun Node/npm.
- Contrôleurs Stimulus dans `assets/controllers/`, styles dans `assets/styles/`.
- CSP stricte : ne jamais importer de CSS depuis un fichier JS ; utiliser `<link href="{{ asset(...) }}">`.

## Commandes console

| Commande | Usage |
|---|---|
| `app:create-admin <email>` | Crée un administrateur |
| `app:seed-participation-tiers` | Crée/met à jour les formules de participation |
| `app:seed-ruelle` | Remplit formules, réglages et galerie depuis `assets/img/ruelle` |
| `app:send-payment-receipts --limit=50` | Rejoue les reçus de paiement en attente |
| `app:newsletter:purge-expired` | Supprime les jetons newsletter expirés |
| `app:fix-media-paths` / `app:restore-media-paths` | Migration ponctuelle du format des chemins médias |
