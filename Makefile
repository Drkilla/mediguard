# MediGuard — Makefile
# Toutes les commandes passent par Docker, rien en local.

.DEFAULT_GOAL := help

DC = docker compose
PHP = $(DC) exec php
COMPOSER = $(PHP) composer
CONSOLE = $(PHP) php bin/console

## ——— Docker ————————————————————————————————————————
.PHONY: up down build restart logs

up: ## Démarrer tous les services
	$(DC) up -d

down: ## Stopper tous les services
	$(DC) down

build: ## Build les images Docker
	$(DC) build --no-cache

restart: ## Restart tous les services
	$(DC) restart

logs: ## Voir les logs (follow)
	$(DC) logs -f

## ——— Projet ————————————————————————————————————————
.PHONY: init install

init: ## Init complète du projet (premier lancement)
	$(DC) up -d --build
	$(COMPOSER) install
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction
	@echo "\n✅ MediGuard prêt sur http://localhost:8080"
	@echo "📬 Mailpit sur http://localhost:8025"
	@echo "🐰 RabbitMQ sur http://localhost:15672 (guest/guest)"

install: ## Installer les dépendances Composer
	$(COMPOSER) install

## ——— Symfony ———————————————————————————————————————
.PHONY: console cc

console: ## Lancer une commande Symfony (usage: make console CMD="debug:router")
	$(CONSOLE) $(CMD)

cc: ## Vider le cache Symfony
	$(CONSOLE) cache:clear

## ——— Base de données ———————————————————————————————
.PHONY: db-create db-migrate db-diff db-reset

db-create: ## Créer la base de données
	$(CONSOLE) doctrine:database:create --if-not-exists

db-migrate: ## Exécuter les migrations
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

db-diff: ## Générer une migration depuis les changements d'entité
	$(CONSOLE) doctrine:migrations:diff

db-reset: ## Reset complet de la base (ATTENTION: destructif)
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

## ——— Tests ————————————————————————————————————————
.PHONY: test test-unit test-integration test-coverage

test: ## Lancer tous les tests
	$(PHP) php bin/phpunit

test-unit: ## Tests unitaires uniquement
	$(PHP) php bin/phpunit tests/Unit

test-integration: ## Tests d'intégration uniquement
	$(PHP) php bin/phpunit tests/Integration

test-coverage: ## Tests avec rapport de couverture HTML
	$(PHP) php -d xdebug.mode=coverage bin/phpunit --coverage-html var/coverage

## ——— Qualité ——————————————————————————————————————
.PHONY: phpstan cs cs-fix qa

phpstan: ## Analyse statique PHPStan level 8
	$(PHP) vendor/bin/phpstan analyse

cs: ## Vérifier le coding standard (dry-run)
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Corriger le coding standard
	$(PHP) vendor/bin/php-cs-fixer fix

qa: test phpstan cs ## Qualité complète : tests + PHPStan + CS

## ——— Messenger ————————————————————————————————————
.PHONY: consume consume-failed

consume: ## Consommer les messages async
	$(CONSOLE) messenger:consume async -vv

consume-failed: ## Consommer les messages en échec
	$(CONSOLE) messenger:consume failed -vv

## ——— Shell ————————————————————————————————————————
.PHONY: sh psql

sh: ## Shell dans le container PHP
	$(PHP) sh

psql: ## Shell PostgreSQL
	$(DC) exec postgres psql -U mediguard mediguard

## ——— Composer —————————————————————————————————————
.PHONY: require require-dev

require: ## Ajouter un package (usage: make require PKG="symfony/uid")
	$(COMPOSER) require $(PKG)

require-dev: ## Ajouter un package dev (usage: make require-dev PKG="phpstan/phpstan")
	$(COMPOSER) require --dev $(PKG)

## ——— Help —————————————————————————————————————————
.PHONY: help

help: ## Afficher cette aide
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'
