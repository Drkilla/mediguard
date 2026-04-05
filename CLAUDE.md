# MediGuard — Plateforme de suivi therapeutique

## Regle non-negociable
Avant TOUTE implementation, produire un plan ecrit. Jamais de code sans plan valide.

## Architecture
- DDD / Clean Architecture / Hexagonal
- Event Sourcing sur PostgreSQL (table event_store)
- CQRS via Symfony Messenger (command bus sync, event bus async, query bus sync)
- TDD strict : RED -> GREEN -> REFACTOR

## Stack
- PHP 8.5 / Symfony 7.4 LTS
- PostgreSQL 16 / RabbitMQ 3.13
- PHPStan level 8
- PHPUnit 13 avec InMemory repositories (jamais de mocks on save)

## Bounded Contexts
1. Identity & Access — users, roles, consentement
2. Therapeutic Record — bilan medicamenteux du patient (CORE)
3. Interaction Analysis — moteur de detection d'interactions (CORE)
4. Alert & Decision — workflow d'alertes cliniques
5. Drug Catalog — import BDPM/ANSM (Supporting)
6. Audit & Compliance — projections read-side

## Conventions
- Value Objects immutables, pas de setters publics
- Domain Events au passe : TreatmentAdded, AlertRaised
- Ubiquitous Language pharma FR : Traitement, Ordonnance, Contre-indication
- Noms de classes en anglais, termes metier en francais dans les commentaires
- Tous les Aggregates Event Sourced sauf Drug Catalog (read model)

## Agents disponibles
- @domain-expert : modelisation Domain Layer uniquement
- @test-first : ecriture de tests TDD
- @infra : infrastructure, Docker, Symfony config
- @reviewer : review DDD, detection de code smells

## Docker
- Config files: docker/php/conf.d/ (symfony.ini, xdebug.ini), docker/nginx/default.conf
- Services: php (8.5-fpm), nginx, postgres:16, rabbitmq:3.13, mailpit
- All commands go through Docker via Makefile (make test, make phpstan, etc.)

## Documentation
Lire docs/mediguard-architecture.md pour le Context Map, le tactical design et les specs Event Sourcing.

## PHPStan
Jamais de mixed pour satisfaire PHPStan. Corriger le call site, pas la signature.

## Référence projet
Lire PROGRESS.md pour l'état actuel du projet et les décisions prises.
