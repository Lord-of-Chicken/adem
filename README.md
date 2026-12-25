# La Ruelle d’Adem

[![Backend checks](https://github.com/Lord-of-Chicken/adem/actions/workflows/backend.yml/badge.svg)](https://github.com/Lord-of-Chicken/adem/actions/workflows/backend.yml)
[![Déploiement OVH](https://github.com/Lord-of-Chicken/adem/actions/workflows/deploy-ovh.yml/badge.svg)](https://github.com/Lord-of-Chicken/adem/actions/workflows/deploy-ovh.yml)

Site de l’initiative citoyenne **La Ruelle d’Adem** (Bruxelles) : présentation du projet, galerie, revue de presse, et formules de participation payables en ligne.

En ligne : **https://www.ruelledadem.com** — trilingue français / néerlandais / anglais.

## Fonctionnalités

- **Site public** : accueil avec carrousel, « Qui est Adem », galerie, presse, FAQ, contact, pages légales, sitemap et données structurées (JSON-LD).
- **Participation** : catalogue de formules, panier en session, paiement par carte via **Stripe Checkout**, webhook signé et idempotent, reçu de paiement par e-mail.
- **Comptes** : inscription, connexion, mot de passe oublié, profil, suppression (anonymisation) du compte.
- **Newsletter** : double opt-in, désinscription par lien, purge des jetons expirés.
- **Administration** (EasyAdmin) : formules, commandes, utilisateurs, médias du carrousel (envoi, recadrage, tri par glisser-déposer), éditeur des traductions.
- **Sécurité** : en-têtes CSP/HSTS, CSRF partout, masquage des données personnelles dans les logs, endpoint `/health`.

## Stack

| Domaine | Choix |
|---|---|
| Langage | PHP 8.4 (CI en 8.5) |
| Framework | Symfony 8.2, Twig, Symfony UX (Stimulus, Turbo, Twig Components) |
| Données | Doctrine ORM, MySQL 8.4, Doctrine Migrations |
| Front | AssetMapper + importmap (pas de Node ni de build JS), Swiper, SortableJS, Cropper.js |
| Admin | EasyAdmin 5 |
| Paiement | Stripe PHP SDK (Checkout + webhooks) |
| E-mail | Symfony Mailer (SMTP), gabarits HTML |
| Qualité | PHPUnit 13, PHPStan niveau 10 (Doctrine + Symfony), `composer audit` |
| Hébergement | OVH mutualisé, déploiement GitHub Actions |

## Démarrage rapide

Prérequis : PHP ≥ 8.4 (extensions `intl`, `pdo_mysql`, `gd`, `sodium`, `mbstring`), Composer 2, Docker (pour MySQL) ou un MySQL 8.4 local, et optionnellement le [Symfony CLI](https://symfony.com/download).

```bash
git clone https://github.com/Lord-of-Chicken/adem.git && cd adem
composer install
docker compose up -d database          # MySQL 8.4 sur 127.0.0.1:3306
# créer .env.local : DATABASE_URL, APP_SECRET, clés Stripe de test (voir docs/developpement.md)
php bin/console doctrine:schema:create
php bin/console app:seed-ruelle        # formules, réglages et galerie de démo
php bin/console app:create-admin vous@exemple.be   # premier administrateur (mot de passe demandé)
symfony serve -d                       # ou : php -S 127.0.0.1:8000 -t public
```

Le site répond sur `/fr`, `/nl` et `/en` ; l’administration sur `/admin`.

Détails : [docs/developpement.md](docs/developpement.md).

## Tests et qualité

```bash
composer test               # recrée la base de test puis lance PHPUnit
bash scripts/quality.sh     # chaîne complète de la CI (lint, schéma, PHPStan, PHPUnit, audit)
```

Voir [docs/tests.md](docs/tests.md).

## Déploiement

Chaque push sur `main` lance les tests puis, s’ils passent, déploie en production (rsync + migrations + cache). Voir [docs/deploiement.md](docs/deploiement.md).

## Structure du dépôt

```
assets/        JS (contrôleurs Stimulus), CSS, images servies par AssetMapper
bin/           console Symfony
config/        configuration Symfony (packages, routes, services)
docs/          documentation technique
migrations/    migrations Doctrine
public/        racine web (index.php, .htaccess, robots.txt, images publiques)
scripts/       qualité, archive de release, sauvegarde/restauration MySQL
src/           code applicatif (contrôleurs, entités, services, commandes…)
templates/     vues Twig (site, admin, e-mails)
tests/         tests PHPUnit
translations/  traductions FR / NL / EN
.github/       workflows CI et déploiement
```

Architecture détaillée : [docs/architecture.md](docs/architecture.md).

## Documentation

- [Architecture](docs/architecture.md)
- [Développement local](docs/developpement.md)
- [Tests et qualité](docs/tests.md)
- [Déploiement et exploitation](docs/deploiement.md)

## Contact

info@ruelledadem.com
