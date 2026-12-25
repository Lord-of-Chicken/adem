# Déploiement et exploitation

## Production

- Hébergement : OVH mutualisé, PHP 8.4, MySQL. Domaine `www.ruelledadem.com` (l’apex redirige en 301).
- L’application vit dans un dossier dédié du compte ; le multisite OVH pointe sur son `public/`.
- Configuration serveur hors dépôt : `.env.local` (`APP_ENV=prod`, `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN`, `STRIPE_*`, `DEFAULT_URI`…) et `.ovhconfig`.

## Déploiement automatique

Workflow [`deploy-ovh.yml`](../.github/workflows/deploy-ovh.yml), à chaque push sur `main` (ou lancé à la main) :

1. Exécute la CI (`backend.yml`) ; rien n’est déployé si elle échoue.
2. Construit l’application : `composer install --no-dev`, `importmap:install`, `assets:install`, `asset-map:compile`.
3. Vérifie le serveur : le dossier cible n’est pas le home et `.env.local` existe.
4. `rsync --delete` vers le serveur, en préservant `.env.local*`, `.ovhconfig`, `var/`, `public/uploads/` et `public/img/` (médias envoyés par l’admin).
5. `doctrine:migrations:migrate`, puis `cache:clear` (3 essais) et `cache:warmup`.

> Fusionner sur `main` = mettre en production. Passer par une pull request avec CI verte.

### Secrets GitHub requis

`OVH_SSH_HOST`, `OVH_SSH_USER`, `OVH_SSH_KEY` (clé ed25519 dédiée, sans phrase de passe), `OVH_PATH` (dossier de l’application, jamais le home), `OVH_SSH_PORT` (optionnel, 22 par défaut).

### Maintenance du serveur

[`ovh-setup.yml`](../.github/workflows/ovh-setup.yml) se lance à la main (onglet Actions) : préparation du dossier, inventaire et diagnostics, sans déployer.

## Stripe

- Webhook à déclarer dans le tableau de bord Stripe : `POST https://www.ruelledadem.com/stripe/webhook`, événements `checkout.session.completed`, `checkout.session.expired`, `payment_intent.payment_failed`.
- Son secret de signature va dans `STRIPE_WEBHOOK_SECRET` du `.env.local` serveur.

## E-mails

SMTP OVH via `MAILER_DSN`. SPF, DKIM et DMARC sont configurés sur le domaine. Les reçus de paiement partent si `PAYMENT_RECEIPTS_SEND_ENABLED=1` ; en cas d’échec, rejouer avec `php bin/console app:send-payment-receipts --limit=50`.

## Supervision

- `GET /health` répond 200 si la base est joignable, 503 sinon (sans détails internes).
- Les journaux de production sont en JSON ; les données personnelles y sont masquées.

## Sauvegarde et restauration

```bash
MYSQL_CNF=/chemin/protege.cnf bash scripts/backup.sh BASE /chemin/absolu/backup.sql
bash scripts/restore-check.sh NOUVELLE_BASE_restorecheck /chemin/absolu/backup.sql
```

`backup.sh` fait un dump transactionnel ; `restore-check.sh` restaure dans une base **neuve** (refuse une base existante) pour vérifier la sauvegarde. Sauvegarder la base avant toute migration destructive, et les médias (`public/img/`, `public/uploads/`) séparément.

## Retour arrière

Revenir au commit précédent sur `main` (`git revert`) et pousser : le workflow redéploie l’ancienne version. Les migrations ne sont pas annulées automatiquement ; si le schéma a changé de façon incompatible, restaurer la sauvegarde de la base.
