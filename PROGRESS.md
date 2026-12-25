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

## Phase 1 : Drug Catalog ✅
- [x] Read models Drug + DrugInteraction + migration
- [x] Import BDPM (15 033 médicaments importés)
- [x] Normalisation des substances actives (BDPM saline → DCI ANSM)
- [x] Import Thésaurus ANSM (interactions) — parser colonnaire pdftotext -layout, 3220 interactions importées
- [x] Mapping classes thérapeutiques ↔ substances (1924 membres, 168 classes, 910 substances DCI normalisées)

## Phase 3 : Interaction Analysis (Core Domain) 🔧
- [x] Cycle 1 : InteractionEngine Domain Service
  - Domain Model : MatchType, DetectedInteraction, ActiveTreatments, InteractionReport
  - Domain Service : InteractionEngine interface (analyzeAll + analyzeIncremental)
  - Port ACL : DrugInteractionLookupInterface
  - Infrastructure ACL : ThesaurusInteractionLookup (Drug Catalog → Interaction Analysis)
  - Infrastructure Service : ThesaurusInteractionEngine (lookup direct + via classes thérapeutiques + déduplication)
  - Tests : 8 unit + 6 integration (14 tests, 48 assertions)
- [x] Cycle 2 : PatientInteractionReport Aggregate (Event Sourced)
  - Aggregate : PatientInteractionReport (identifié par PatientId, un rapport par patient)
  - Méthodes : analyze() (première analyse) + update() (re-analyse après changement de traitement)
  - Domain Events : InteractionAnalysisCompleted, CriticalInteractionDetected, InteractionAnalysisUpdated, NewCriticalInteractionFound
  - Completed/Updated portent la liste complète des interactions (reconstitution ES)
  - Critical/NewCritical sont des events de notification (apply no-op, déclencheurs Phase 4)
  - Détection de nouvelles CI/AD via comparaison des deduplication keys entre rapports
  - Port : InteractionReportRepositoryInterface (save + ofPatientId)
  - Infrastructure : EventSourcedInteractionReportRepository (append → flush → dispatch)
  - Tests : 9 unit + 6 integration (15 tests, 50 assertions)
- [x] Cycle 3 : Wiring EventSubscriber (TreatmentAdded → InteractionAnalysis)
  - Command : AnalyzePatientInteractionsCommand (DTO string $patientId)
  - Handler : AnalyzePatientInteractionsHandler — charge bilan, enrichit DCI via DrugCatalog, analyzeAll, create/update rapport
  - EventSubscriber : OnTreatmentChangedTriggerAnalysis — écoute TreatmentAdded/Modified/Stopped sur event.bus, dispatch commande sur command.bus
  - Subscriber multi-méthodes via #[AsMessageHandler(handles:, method:)] sur la classe (pas implements EventHandler, incompatible avec MessengerPass sans __invoke)
  - command.bus est le default bus Symfony → pas de #[Target] nécessaire pour l'injection
  - Logger warning quand un médicament n'est pas trouvé dans le Drug Catalog (skip silencieux évité)
  - Tests : 4 unit handler (InMemory repos + StubEngine + SpyLogger) + 4 unit subscriber (SpyCommandBus)

## Phase 4 : Alert & Decision 🔧
- [x] Cycle 1 : ClinicalAlert Aggregate (Event Sourced)
  - Aggregate : ClinicalAlert (identifié par AlertId UUID, machine à états)
  - State machine : PENDING → ACKNOWLEDGED → OVERRIDDEN → RESOLVED
  - Méthodes : raise() (factory), acknowledge(UserId), override(UserId, Justification), resolve(UserId)
  - Value Objects : AlertId (UUID), AlertStatus (enum), Justification (min 50 chars, mb_strlen), Override (composite VO)
  - Domain Events : AlertRaised, AlertAcknowledged, AlertOverridden, AlertResolved
  - Exceptions : InvalidAlertTransitionException, AlertAlreadyResolvedException, InsufficientJustificationException
  - Port : AlertRepositoryInterface (save + ofId)
  - Tests : 15 unit (42 assertions) — toutes transitions valides/invalides + reconstitution ES
- [x] Cycle 2 : EventSourcedAlertRepository + wiring
  - Infrastructure : EventSourcedAlertRepository (append → flush → dispatch sur event.bus)
  - Wiring : services.yaml alias AlertRepositoryInterface, DomainEventSerializer slugs (alert_raised/acknowledged/overridden/resolved)
  - Messenger routing wildcard DomainEvent → async couvre les events Alert sans config supplémentaire
  - Tests : 6 integration (round-trip save/reload, cycle complet PENDING→RESOLVED, dispatch async)
- [x] Cycle 3 : EventSubscriber CriticalInteractionDetected → RaiseAlert
  - Command : RaiseAlertCommand (DTO: patientId, substanceA, substanceB, severity string, clinicalRisk)
  - Handler : RaiseAlertHandler — ClinicalAlert::raise() + save, Severity::from() pour conversion string→enum
  - EventSubscriber : OnCriticalInteractionRaiseAlert — écoute CriticalInteractionDetected sur event.bus, dispatch RaiseAlertCommand sur command.bus
  - Tests : 4 unit handler (InMemoryAlertRepository) + 3 unit subscriber (SpyAlertCommandBus)
- [x] Cycle 4 : Handlers CQRS (AcknowledgeAlert, OverrideAlert, ResolveAlert)
  - 3 commandes DTO : AcknowledgeAlertCommand, OverrideAlertCommand, ResolveAlertCommand
  - 3 handlers command.bus : load alert → mutation → save (même pattern AddTreatmentHandler)
  - InMemoryAlertRepository extrait en fichier partagé pour les tests
  - Tests : 11 unit (acknowledge 3, override 4, resolve 4 — happy path + erreurs + unknown alert)

## Phase 5 : API REST 🔧
- [x] Cycle 1 : Setup + Controllers + Query Handlers
  - Nelmio ApiDoc Bundle (Swagger UI sur /api/doc)
  - Commandes manquantes : StopTreatmentCommand/Handler, ModifyPosologyCommand/Handler
  - Query DTOs + Handlers : GetActiveTreatments, GetPatientInteractions, GetPatientAlerts
  - GetPatientAlertsHandler : lecture de la projection patient_alerts, tenue à jour dans la transaction de l'EventStore (ADR 0003)
  - Read DTOs : TreatmentReadModel, InteractionReadModel, AlertReadModel, DrugSearchResult
  - 10 controllers REST dans src/UI/Http/Controller/ avec attributs OA\ Swagger
  - POST /api/patients/{patientId}/treatments (AddTreatment, 201)
  - POST /api/patients/{patientId}/treatments/{treatmentId}/stop (StopTreatment, 200)
  - POST /api/patients/{patientId}/treatments/{treatmentId}/modify-posology (ModifyPosology, 200)
  - GET /api/patients/{patientId}/treatments (traitements actifs)
  - GET /api/patients/{patientId}/interactions (dernier rapport)
  - GET /api/patients/{patientId}/alerts (alertes PENDING/ACKNOWLEDGED)
  - POST /api/alerts/{alertId}/acknowledge|override|resolve
  - GET /api/drugs/search?q= (autocomplétion Drug Catalog)
  - Tests fonctionnels : 19 tests WebTestCase (status codes, JSON structure, bus intégration)

## Phase 6 : Frontend React ✅
- [x] Setup monorepo : React 18 + TypeScript + Vite + MUI 7 + TanStack Query v5
- [x] 9 hooks TanStack Query (queries + mutations) mappés sur l'API REST
- [x] 12 composants : DrugSearchBar (autocomplete debounce 300ms), AddTreatmentDialog, TreatmentList/Card, StopTreatmentDialog, ModifyPosologyDialog, InteractionPanel/Card (couleurs sévérité), AlertPanel/Card (state machine), OverrideDialog (min 50 chars), DisclaimerBanner
- [x] Layout 3 colonnes : traitements | interactions | alertes
- [x] Polling 3s sur interactions + alertes (worker async)
- [x] Invalidation queries après chaque mutation
- [x] CORS nginx : Access-Control-Allow-Origin localhost:5173

## Bugfixes
- [x] Normalisation accents BDPM/Thésaurus ANSM
  - SubstanceNormalizer (SharedKernel) : strip diacritiques via ICU transliterator
  - Extension PostgreSQL unaccent + requêtes SQL upper(unaccent()) dans DoctrineDrugInteractionRepository et DoctrineTherapeuticClassRepository
  - Migration Version20260406000002 pour CREATE EXTENSION unaccent
  - Test E2E : DOMPÉRIDONE (accent BDPM) + FLUCONAZOLE → CI détectée
- [x] OnCriticalInteractionRaiseAlert : ajout handler NewCriticalInteractionFound (alertes sur update(), pas seulement analyze())
- [x] Frontend : UserId UUID valide (DEMO_USER_ID) pour acknowledge/override/resolve

## Décisions d'architecture (ADR)
- ADR 0001 : Dispatch events dans le repository (Option A), Outbox prévu Phase 4
- EventStream typé array<int, DomainEvent>, jamais mixed
- StopReason/ModificationReason : VOs obligatoires dans les events
- stoppedBy/modifiedBy : UserId obligatoire dans chaque event de mutation
- Drug Catalog : supporting context, pas d'Event Sourcing, import batch BDPM
- Normalisation DCI : stratégie hybride FT ANSM (priorité) + regex fallback sur sels/hydrates

## Stats
- Tests : 244 tests, 636 assertions
- PHP 8.5.4 / Symfony 7.4 LTS
- PHPStan level 8
- Frontend : React 18 + TypeScript + Vite (25 source files)
