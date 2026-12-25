# Développement local

## Prérequis

- PHP ≥ 8.4 avec `ctype`, `iconv`, `intl`, `mbstring`, `pdo_mysql`, `gd`, `sodium`, `xml`
- Composer 2
- MySQL 8.4 (le plus simple : `docker compose up -d database`)
- Optionnel : [Symfony CLI](https://symfony.com/download) pour le serveur local HTTPS

## Configuration

`.env` contient uniquement des valeurs par défaut publiques. Les vraies valeurs vont dans `.env.local` (jamais versionné) :

```dotenv
APP_SECRET=une_valeur_aleatoire
DATABASE_URL="mysql://user:motdepasse@127.0.0.1:3306/ruellenadem?serverVersion=8.4.0&charset=utf8mb4"
MAILER_DSN=null://null                # ou smtp://… pour tester l’envoi réel
STRIPE_SECRET_KEY=sk_test_…
STRIPE_PUBLISHABLE_KEY=pk_test_…
STRIPE_WEBHOOK_SECRET=whsec_…
```

| Variable | Rôle |
|---|---|
| `DEFAULT_URI` | URL absolue utilisée dans les e-mails et la console |
| `TRUSTED_HOSTS` | Regex ancrée des domaines acceptés |
| `PAYMENT_RECEIPTS_SEND_ENABLED` | `1` pour envoyer les reçus de paiement par e-mail |
| `GA_MEASUREMENT_ID` | Identifiant Google Analytics (chargé après consentement) |

## Installation

```bash
composer install
docker compose up -d database
php bin/console doctrine:schema:create
php bin/console app:seed-ruelle
php bin/console app:create-admin vous@exemple.be
symfony serve -d
```

> Base neuve : utiliser `doctrine:schema:create`. Les migrations historiques contiennent l’ancien projet et des suppressions ; elles ne servent qu’à faire évoluer la base de production existante.

## Modifier le schéma

```bash
php bin/console make:migration          # génère migrations/VersionXXXX.php
php bin/console doctrine:migrations:migrate
```

Relire chaque migration : elle sera appliquée automatiquement en production au déploiement suivant.

## Stripe en local

```bash
stripe listen --forward-to https://127.0.0.1:8000/stripe/webhook
```

Copier le `whsec_…` affiché dans `STRIPE_WEBHOOK_SECRET`. Carte de test : `4242 4242 4242 4242`.

## Dépendances JS

```bash
php bin/console importmap:require <paquet>
php bin/console importmap:update
```

## Conventions

- Branches courtes depuis `main`, puis pull request : la CI doit être verte avant fusion.
- Messages de commit au format [Conventional Commits](https://www.conventionalcommits.org/fr/) (`feat:`, `fix:`, `chore:`…).
- Tout texte visible passe par les traductions, dans les trois langues.
- PHPStan niveau 10 sans baseline : corriger plutôt qu’ignorer.
