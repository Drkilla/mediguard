# MediGuard — État du projet

## Phase 0 : Fondations ✅
- [x] Docker Compose + Dockerfile PHP 8.5
- [x] SharedKernel EventSourcing (AggregateRoot, DomainEvent, EventStream)
- [x] SharedKernel Value Objects (PatientId, DrugId, CISCode, ActiveSubstance, UserId)
- [x] TherapeuticRecord: addTreatment, stopTreatment (stoppedBy), modifyPosology (ModificationReason)
- [x] PostgresEventStore + EventSourcedRepository
- [x] Symfony Messenger CQRS (command/event/query bus)
- [x] Dispatch DomainEvents via repository (ADR 0001)
- [x] AddTreatmentCommand + Handler (premier flux E2E)
- [x] GitHub Actions CI

## Phase 1 : Drug Catalog (en cours)
- [x] Read models Drug + DrugInteraction + migration
- [x] Import BDPM (15 033 médicaments importés)
- [x] Normalisation des substances actives (BDPM saline → DCI ANSM)
- [x] Import Thésaurus ANSM (interactions) — parser colonnaire pdftotext -layout, 3222 interactions importées
- [ ] Ports de lookup (par substance, interactions)
- [ ] Tests cas cliniques réels

## Décisions d'architecture (ADR)
- ADR 0001 : Dispatch events dans le repository (Option A), Outbox prévu Phase 4
- EventStream typé array<int, DomainEvent>, jamais mixed
- StopReason/ModificationReason : VOs obligatoires dans les events
- stoppedBy/modifiedBy : UserId obligatoire dans chaque event de mutation
- Drug Catalog : supporting context, pas d'Event Sourcing, import batch BDPM
- Normalisation DCI : stratégie hybride FT ANSM (priorité) + regex fallback sur sels/hydrates

## Stats
- Tests : 127 tests, 322 assertions
- PHP 8.5.4 / Symfony 7.4 LTS
- PHPStan level 8
