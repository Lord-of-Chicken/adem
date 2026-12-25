# Tests et qualité

## Lancer les tests

```bash
composer test               # recrée la base de test (schéma neuf + formules) puis PHPUnit
bash scripts/quality.sh     # chaîne complète, identique à la CI
```

`scripts/quality.sh` exécute : lint YAML, `lint:container`, `doctrine:schema:validate`, PHPStan niveau 10, PHPUnit (échec sur test ignoré ou dépréciation), `composer validate --strict`, `composer audit` et la vérification syntaxique des scripts shell.

## Isolation

- Les tests n’utilisent jamais la base de développement ou de production : Doctrine ajoute `_test${TEST_TOKEN}` au nom de la base.
- Préparation manuelle équivalente à `composer test:prepare` :

```bash
export APP_ENV=test TEST_TOKEN=_local
php bin/console doctrine:database:create --env=test
php bin/console doctrine:schema:create --env=test
php bin/console app:seed-participation-tiers --env=test
```

- SMTP est désactivé en test, Stripe est simulé (aucune clé ni appel réseau réel).
- Les tests HTTP/repositories s’exécutent dans des transactions annulées ; les tests de concurrence utilisent deux processus MySQL et nettoient leurs propres données. Ne pas lancer deux suites en parallèle sur la même base.

## Couverture

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text
```

Domaines couverts : catalogue et panier, paiement et webhooks Stripe (rejeu, concurrence, montants), comptes et permissions, newsletter, médias, commandes, traductions complètes, santé, archive de release.

## Hors du périmètre des tests

Paiement Stripe réel, réception effective des e-mails, migrations historiques et interface EasyAdmin dans son ensemble : à vérifier manuellement après un changement qui les touche.

## CI

`.github/workflows/backend.yml` tourne sur chaque pull request et chaque branche (sur `main`, il est appelé par le déploiement). Il démarre un MySQL 8.4 éphémère, crée le schéma, exécute `scripts/quality.sh`, publie la couverture et construit une archive de release sans secrets (`scripts/package.sh`).
