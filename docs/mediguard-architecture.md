# MediGuard — Architecture & Build Plan

## Vision

MediGuard est une plateforme de suivi thérapeutique intelligent pour patients polymédiqués.
Elle centralise les traitements d'un patient, détecte les interactions médicamenteuses en temps réel,
et orchestre la communication entre les professionnels de santé impliqués.

**Domaine** : Pharmacovigilance ambulatoire & coordination pluriprofessionnelle
**Cible** : Patients chroniques polymédiqués, pharmaciens d'officine, médecins prescripteurs

---

## 1. Tech Stack

| Couche | Choix | Justification |
|--------|-------|---------------|
| **Langage** | PHP 8.5 | Pipe operator `\|>`, `clone with` (parfait pour VOs immutables), `#[\NoDiscard]`, support actif jusqu'à fin 2027 |
| **Framework** | Symfony 7.4 LTS | Version Long Term Support, bug fixes → nov 2028, security → nov 2029 |
| **Event Store** | PostgreSQL 16 (table `event_store`) | Append-only, JSONB pour le payload, simple et auditable |
| **Read Models** | PostgreSQL 16 (tables de projection) | Projections dénormalisées, rebuild possible |
| **Message Bus** | Symfony Messenger | Command Bus sync, Event Bus async, Query Bus sync |
| **Async Transport** | RabbitMQ 3.13 | Routing par type d'event, dead letter, retry |
| **API** | API Platform 4 | REST/JSON:API, auto-doc OpenAPI, serialization groups |
| **Auth** | JWT (lexik/jwt-auth) + Refresh tokens | Stateless, multi-device patient/pro |
| **Testing** | PHPUnit 11 + InMemory repos | TDD strict, pas de mocks on save |
| **CI/CD** | GitHub Actions | Pipeline test → PHPStan → deploy |
| **Infra locale** | Docker Compose (WSL2) | PostgreSQL, RabbitMQ, Mailpit |
| **Front (optionnel)** | React 18 + TypeScript | Dashboard pharmacien, espace patient |

---

## 2. DDD Strategic Design — Context Map

```
┌─────────────────────────────────────────────────────────────────────┐
│                         MediGuard                                   │
│                                                                     │
│  ┌──────────────┐    ┌──────────────────┐    ┌──────────────────┐   │
│  │   Identity   │    │   Therapeutic    │    │   Interaction    │   │
│  │   & Access   │───▶│     Record       │───▶│    Analysis      │   │
│  │              │    │                  │    │    (Core)        │   │
│  │ - User       │    │ - Patient        │    │                  │   │
│  │ - Role       │    │ - Treatment      │    │ - Drug           │   │
│  │ - Consent    │    │ - Prescription   │    │ - Interaction    │   │
│  │ - Sharing    │    │ - Medication     │    │ - Severity       │   │
│  └──────────────┘    └────────┬─────────┘    │ - CYP Mechanism  │   │
│                               │              └────────┬─────────┘   │
│                               │                       │             │
│                               ▼                       ▼             │
│                      ┌──────────────────┐    ┌──────────────────┐   │
│                      │   Alert &        │    │   Drug           │   │
│                      │   Decision       │◀───│   Catalog        │   │
│                      │                  │    │   (Supporting)   │   │
│                      │ - Alert          │    │                  │   │
│                      │ - Override       │    │ - BDPM Import    │   │
│                      │ - Notification   │    │ - ANSM Thesaurus │   │
│                      │ - Escalation     │    │ - ATC Class      │   │
│                      └────────┬─────────┘    └──────────────────┘   │
│                               │                                     │
│                               ▼                                     │
│                      ┌──────────────────┐                           │
│                      │   Audit &        │                           │
│                      │   Compliance     │                           │
│                      │   (Read-side)    │                           │
│                      │                  │                           │
│                      │ - Audit Trail    │                           │
│                      │ - Regulatory Log │                           │
│                      │ - Statistics     │                           │
│                      └──────────────────┘                           │
└─────────────────────────────────────────────────────────────────────┘
```

### Relations entre contextes

| Upstream | Downstream | Relation | Mécanisme |
|----------|------------|----------|-----------|
| Identity & Access | Therapeutic Record | Customer-Supplier | Domain Events (`UserRegistered`, `ConsentGranted`) |
| Therapeutic Record | Interaction Analysis | Conformist | Domain Events (`TreatmentAdded`, `TreatmentModified`) |
| Drug Catalog | Interaction Analysis | Open Host Service | Query interface (Read Model) |
| Interaction Analysis | Alert & Decision | Customer-Supplier | Domain Events (`InteractionDetected`, `RedundancyFound`) |
| Alert & Decision | Audit & Compliance | Published Language | All Domain Events projetés en read models |
| Drug Catalog | Therapeutic Record | Shared Kernel | Value Objects partagés (`DrugId`, `ActiveSubstance`) |

---

## 3. Tactical Design — Par Bounded Context

### 3.1 Identity & Access

**Aggregate: User**

```
User (Aggregate Root)
├── UserId (VO)
├── Email (VO)
├── HashedPassword (VO)
├── Role (VO: Patient | Pharmacist | Prescriber)
├── Profile (VO: nom, prénom, RPPS pour les pros)
└── Status (VO: Active | Suspended | Deactivated)
```

**Aggregate: ConsentGrant**

```
ConsentGrant (Aggregate Root)
├── ConsentId (VO)
├── PatientId (VO)
├── GrantedToUserId (VO)
├── Scope (VO: FullRecord | PrescriptionsOnly | AlertsOnly)
├── Duration (VO: Permanent | TemporaryUntil(DateTime))
├── Status (VO: Active | Revoked | Expired)
└── GrantedAt / RevokedAt (VO)
```

**Invariants :**
- Un professionnel ne peut accéder au dossier d'un patient que si un ConsentGrant actif existe
- Un ConsentGrant temporaire expire automatiquement
- Le patient peut révoquer à tout moment (event: `ConsentRevoked`)
- Un pharmacien ne peut avoir qu'un seul ConsentGrant actif par patient (pas de doublons)

**Domain Events :**
- `PatientRegistered`
- `ProfessionalRegistered { rppsNumber }`
- `ConsentGranted { patientId, professionalId, scope, duration }`
- `ConsentRevoked { patientId, professionalId, reason }`
- `ConsentExpired { consentId }`

---

### 3.2 Therapeutic Record (Core Domain)

**Aggregate: PatientTherapeuticRecord**

```
PatientTherapeuticRecord (Aggregate Root)
├── PatientId (VO)
├── ActiveTreatments: Collection<Treatment>
│   ├── TreatmentId (VO)
│   ├── DrugReference (VO: CIS code, denomination)
│   ├── ActiveSubstances (VO[]: substance, dosage)
│   ├── Posology (VO: dose, frequency, route)
│   ├── PrescriberId (VO, nullable — automédication)
│   ├── StartDate / EndDate (VO)
│   ├── Status (VO: Active | Paused | Stopped | Completed)
│   └── Origin (VO: Prescription | SelfMedication | Hospital)
├── TreatmentHistory: Collection<TreatmentId>
└── LastAnalysisDate (VO)
```

**Invariants :**
- Pas de traitement en doublon (même DrugReference + même période active)
- L'arrêt d'un traitement exige un motif (VO: `StopReason`)
- Modifier une posologie crée un nouvel événement, pas un UPDATE
- Un traitement ne peut être ajouté que par le patient ou un professionnel avec ConsentGrant

**Domain Events :**
- `TreatmentAdded { patientId, treatmentId, drug, posology, prescriberId }`
- `TreatmentModified { patientId, treatmentId, oldPosology, newPosology, reason: ModificationReason, modifiedBy: UserId }`
- `TreatmentStopped { patientId, treatmentId, stopReason: StopReason, stoppedBy: UserId }`
- `TreatmentPaused { treatmentId, reason, expectedResume }`
- `SelfMedicationReported { patientId, drug, posology }`

---

### 3.3 Interaction Analysis (Core Domain — Le cœur du moteur)

**Value Objects (Cycle 1 — implémentés) :**

```
ActiveTreatments (VO)
├── entries: list<{treatment: Treatment, substances: list<string>}>
├── allNormalizedSubstances(): list<string>  (flat, dédupliqué)
├── substancesFor(Treatment): list<string>
├── withTreatment(Treatment, list<string>): self  (immutable)
├── count(), isEmpty()

DetectedInteraction (VO)
├── substanceA: string (DCI normalisée)
├── substanceB: string (DCI normalisée)
├── severity: Severity (CI | AD | PE | APEC, réutilise DrugCatalog)
├── clinicalRisk: string
├── mechanism: ?string
├── recommendation: string
├── matchType: MatchType (DIRECT | VIA_CLASS_A | VIA_CLASS_B | VIA_BOTH_CLASSES)
├── classNameA: ?string (si matchType implique la classe de substanceA)
├── classNameB: ?string (si matchType implique la classe de substanceB)
└── deduplicationKey(): string (paire triée + sévérité, symétrique)

InteractionReport (VO — sera promu Aggregate au Cycle 2)
├── patientId: PatientId
├── analyzedAt: DateTimeImmutable
├── detectedInteractions: list<DetectedInteraction>
├── maxSeverity(): ?Severity (CI > AD > PE > APEC)
├── hasCriticalInteraction(): bool (CI ou AD)
├── count(), isEmpty()

MatchType (enum)
├── DIRECT          — lookup substance ↔ substance
├── VIA_CLASS_A     — substanceA appartient à une classe, interaction classe ↔ substanceB
├── VIA_CLASS_B     — substanceB appartient à une classe, interaction substanceA ↔ classe
└── VIA_BOTH_CLASSES — les deux substances passent par leurs classes respectives
```

**Domain Service: InteractionEngine (interface)**

```php
interface InteractionEngine
{
    public function analyzeAll(PatientId $patientId, ActiveTreatments $treatments): InteractionReport;
    public function analyzeIncremental(PatientId $patientId, ActiveTreatments $existing, Treatment $newTreatment): InteractionReport;
}
```

**Port ACL : DrugInteractionLookupInterface**

```php
interface DrugInteractionLookupInterface
{
    public function findDirectInteraction(string $substanceA, string $substanceB): ?DetectedInteraction;
    public function findClassesForSubstance(string $substance): array;
    public function findInteractionsByClass(string $className): array;
}
```

**Infrastructure — ACL & Engine (Cycle 1 — implémentés) :**

- `ThesaurusInteractionLookup` — ACL entre Drug Catalog (supporting) et Interaction Analysis (core).
  Traduit DrugInteraction (read model) → DetectedInteraction (VO du core).
- `ThesaurusInteractionEngine` — Implémentation concrète du moteur.
  Algorithme pour chaque paire (subA, subB) de traitements différents :
  1. Lookup direct subA ↔ subB
  2. Classes de subA → interaction classe ↔ subB (VIA_CLASS_A)
  3. Classes de subB → interaction subA ↔ classe (VIA_CLASS_B)
  4. Classes de subA × classes de subB → classe ↔ classe (VIA_BOTH_CLASSES)
  Déduplication par clé symétrique (paire triée + sévérité).

**Invariants :**
- Chaque ajout/modification de traitement déclenche une analyse
- Le severity level vient du Thésaurus ANSM, jamais inventé
- Les interactions substance/substance ET classe/substance sont vérifiées
- Une même interaction trouvée par plusieurs chemins ne remonte qu'une seule fois
- Les redondances thérapeutiques (même classe ATC) seront détectées (Cycle futur)

**Domain Events (Cycle 2+) :**
- `InteractionAnalysisCompleted { reportId, patientId, interactionCount, maxSeverity }`
- `CriticalInteractionDetected { reportId, drugA, drugB, severity: ContraIndication }`
- `TherapeuticRedundancyFound { reportId, atcClass, involvedDrugs[] }`
- `NoInteractionFound { reportId, patientId }`

---

### 3.4 Alert & Decision

**Aggregate: ClinicalAlert**

```
ClinicalAlert (Aggregate Root)
├── AlertId (VO)
├── PatientId (VO)
├── InteractionReportId (VO)
├── DetectedInteractionId (VO)
├── Severity (VO)
├── Status (VO: Pending | Acknowledged | Overridden | Resolved | Escalated)
├── NotifiedActors: Collection<Notification>
│   ├── NotificationId (VO)
│   ├── RecipientId (VO)
│   ├── Channel (VO: InApp | Email | SMS)
│   ├── SentAt (VO)
│   └── ReadAt (VO, nullable)
├── Override (VO, nullable)
│   ├── OverriddenBy (VO: userId + role)
│   ├── Justification (VO: texte libre obligatoire)
│   ├── OverriddenAt (VO)
│   └── ValidatedBy (VO, nullable — un 2e pharmacien pour les CI)
└── EscalationHistory: Collection<Escalation>
```

**Invariants :**
- Une alerte `ContraIndication` ne peut être overridée que par un pharmacien ou médecin
- L'override d'une ContraIndication exige une justification de minimum 50 caractères
- Une alerte non acquittée sous 24h est automatiquement escaladée
- L'override d'une CI requiert la validation d'un second professionnel
- Une alerte résolue ne peut pas être ré-ouverte (créer une nouvelle)

**Domain Events :**
- `AlertRaised { alertId, patientId, severity, involvedDrugs }`
- `AlertAcknowledged { alertId, acknowledgedBy }`
- `AlertOverridden { alertId, overriddenBy, justification }`
- `OverrideValidationRequested { alertId, validatorId }`
- `OverrideValidated { alertId, validatedBy }`
- `OverrideRejected { alertId, rejectedBy, reason }`
- `AlertEscalated { alertId, escalatedTo, reason }`
- `AlertResolved { alertId, resolution }`

---

### 3.5 Drug Catalog (Supporting Context)

**Ce contexte est un Anti-Corruption Layer** vers les données externes (BDPM, Thésaurus ANSM).
Il n'a pas d'Event Sourcing — c'est un read model alimenté par des imports batch.

```
Drug (Read Model)
├── CISCode (identifiant unique BDPM)
├── Denomination
├── ActiveSubstances[]: { substance, dosage }
├── ATCCode
├── AdministrationRoutes[]
├── Presentations[]: { CIP13, price, reimbursementRate }
└── MarketingStatus

DrugInteraction (Read Model, from Thésaurus ANSM)
├── SubstanceA (ou ClasseA)
├── SubstanceB (ou ClasseB)
├── Severity: CI | AD | PE | APEC
├── ClinicalRisk: string
├── Mechanism: string (CYP si applicable)
└── Recommendation: string

TherapeuticClassMember (Read Model, from Thésaurus ANSM)
├── ClassName (ex. ANTIVITAMINES K, ANTAGONISTES DES RÉCEPTEURS DE L'ANGIOTENSINE II)
└── Substance (DCI normalisée via SubstanceNormalizer, ex. WARFARINE, CANDESARTAN)

ATCClassification (Read Model)
├── ATCCode
├── Level (1-5)
├── Label
└── ParentCode
```

**Import Pipeline :**
1. Command `ImportBDPMDrugs` : fetch API data.gouv.fr → parse → upsert Drug read models
2. Command `ImportANSMThesaurus` : parse PDF → extract DrugInteraction + TherapeuticClassMember → upsert
3. Schedulé quotidiennement via Symfony Scheduler

**Lookup pipeline (exploitation par InteractionAnalysis Phase 3) :**
`CIS → drugs.normalized_substances → therapeutic_class_members → drug_interactions`

---

### 3.6 Audit & Compliance (Read-Side)

Pas d'Aggregates ici. C'est un ensemble de **Projections** (Read Models) alimentées par
les Domain Events des autres contextes.

**Projections :**

```
AuditTrailEntry (Projection)
├── Timestamp
├── ActorId + Role
├── Action (event type)
├── PatientId
├── Details (JSON)
└── IPAddress

RegulatoryAlertLog (Projection)
├── AlertId
├── PatientId
├── Severity
├── DetectedAt
├── AcknowledgedAt
├── OverriddenAt + Justification
├── ResolvedAt
└── EscalationHistory

PatientSafetyDashboard (Projection)
├── PatientId
├── ActiveTreatmentCount
├── PendingAlertCount
├── OverriddenCICount
├── GlobalRiskScore
└── LastAnalysisDate
```

---

## 4. Event Sourcing — Architecture technique

### 4.1 Event Store Schema

```sql
CREATE TABLE event_store (
    id              BIGSERIAL PRIMARY KEY,
    aggregate_id    UUID NOT NULL,
    aggregate_type  VARCHAR(255) NOT NULL,
    event_type      VARCHAR(255) NOT NULL,
    payload         JSONB NOT NULL,
    metadata        JSONB NOT NULL DEFAULT '{}',
    version         INTEGER NOT NULL,
    occurred_at     TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    
    -- Optimistic concurrency control
    UNIQUE (aggregate_id, aggregate_type, version)
);

CREATE INDEX idx_event_store_aggregate 
    ON event_store (aggregate_id, aggregate_type, version);

CREATE INDEX idx_event_store_type 
    ON event_store (event_type, occurred_at);
```

### 4.2 Aggregate Reconstitution Flow

```
1. Load Events:   SELECT * FROM event_store 
                   WHERE aggregate_id = :id AND aggregate_type = :type 
                   ORDER BY version ASC

2. Replay:        foreach ($events as $event) {
                       $aggregate->apply($event);  // apply() mute l'état interne
                   }

3. Command:       $aggregate->addTreatment($command);
                   // → valide invariants
                   // → enregistre nouveaux Domain Events en mémoire

4. Persist:       INSERT INTO event_store (aggregate_id, ..., version)
                   VALUES (:id, ..., :expectedVersion + 1)
                   // Concurrent write → unique constraint violation → retry
```

### 4.3 Snapshot Strategy

Pour les Aggregates avec beaucoup d'événements (ex: PatientTherapeuticRecord d'un
patient chronique sur plusieurs années) :

```sql
CREATE TABLE aggregate_snapshots (
    aggregate_id    UUID NOT NULL,
    aggregate_type  VARCHAR(255) NOT NULL,
    version         INTEGER NOT NULL,
    state           JSONB NOT NULL,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    
    PRIMARY KEY (aggregate_id, aggregate_type)
);
```

Stratégie : snapshot tous les 50 événements.
Reconstitution : load snapshot + replay events depuis snapshot.version.

### 4.4 Projection / Read Model Update

```
Domain Event (event_store)
        │
        ▼
  Symfony Messenger (async transport: RabbitMQ)
        │
        ├──▶ ProjectionHandler: AuditTrailProjector
        ├──▶ ProjectionHandler: PatientDashboardProjector  
        ├──▶ ProjectionHandler: RegulatoryLogProjector
        └──▶ ProcessManager: AlertWorkflowManager
                │
                └──▶ Peut émettre de nouvelles Commands
                     (ex: AlertEscalationCommand après timeout)
```

---

## 5. Architecture hexagonale — Structure des dossiers

```
src/
├── Identity/                          # BC: Identity & Access
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── User/
│   │   │   │   ├── User.php                    # Aggregate Root
│   │   │   │   ├── UserId.php                  # VO
│   │   │   │   ├── Email.php                   # VO
│   │   │   │   ├── Role.php                    # VO (enum)
│   │   │   │   └── UserStatus.php              # VO (enum)
│   │   │   └── Consent/
│   │   │       ├── ConsentGrant.php            # Aggregate Root
│   │   │       ├── ConsentId.php               # VO
│   │   │       ├── SharingScope.php            # VO (enum)
│   │   │       └── ConsentDuration.php         # VO
│   │   ├── Event/
│   │   │   ├── PatientRegistered.php
│   │   │   ├── ConsentGranted.php
│   │   │   └── ConsentRevoked.php
│   │   ├── Port/
│   │   │   ├── UserRepositoryInterface.php     # Port (write)
│   │   │   └── ConsentRepositoryInterface.php  # Port (write)
│   │   └── Exception/
│   │       ├── ConsentAlreadyGrantedException.php
│   │       └── InvalidRPPSNumberException.php
│   ├── Application/
│   │   ├── Command/
│   │   │   ├── RegisterPatient/
│   │   │   │   ├── RegisterPatientCommand.php
│   │   │   │   └── RegisterPatientHandler.php
│   │   │   ├── GrantConsent/
│   │   │   │   ├── GrantConsentCommand.php
│   │   │   │   └── GrantConsentHandler.php
│   │   │   └── RevokeConsent/
│   │   └── Query/
│   │       └── GetActiveConsents/
│   │           ├── GetActiveConsentsQuery.php
│   │           └── GetActiveConsentsHandler.php
│   └── Infrastructure/
│       ├── Persistence/
│       │   ├── PostgresUserRepository.php       # Adapter (write, Event Store)
│       │   └── PostgresConsentRepository.php    # Adapter (write, Event Store)
│       └── Projection/
│           └── UserReadModelProjector.php
│
├── TherapeuticRecord/                 # BC: Therapeutic Record
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── PatientTherapeuticRecord.php    # Aggregate Root
│   │   │   ├── Treatment.php                    # Entity
│   │   │   ├── TreatmentId.php                  # VO
│   │   │   ├── DrugReference.php                # VO
│   │   │   ├── Posology.php                     # VO
│   │   │   ├── TreatmentStatus.php              # VO (enum)
│   │   │   ├── TreatmentOrigin.php              # VO (enum)
│   │   │   ├── StopReason.php                   # VO
│   │   │   └── ModificationReason.php           # VO
│   │   ├── Event/
│   │   │   ├── TreatmentAdded.php
│   │   │   ├── TreatmentModified.php
│   │   │   ├── TreatmentStopped.php
│   │   │   └── SelfMedicationReported.php
│   │   ├── Port/
│   │   │   └── TherapeuticRecordRepositoryInterface.php
│   │   ├── Service/
│   │   │   └── DuplicateTreatmentChecker.php    # Domain Service
│   │   └── Exception/
│   │       ├── DuplicateTreatmentException.php
│   │       └── TreatmentNotFoundException.php
│   ├── Application/
│   │   ├── Command/
│   │   │   ├── AddTreatment/
│   │   │   ├── ModifyTreatment/
│   │   │   ├── StopTreatment/
│   │   │   └── ReportSelfMedication/
│   │   ├── Query/
│   │   │   ├── GetActiveTreatments/
│   │   │   └── GetTreatmentHistory/
│   │   └── EventSubscriber/
│   │       └── OnConsentRevoked_DeactivateAccess.php
│   └── Infrastructure/
│       ├── Persistence/
│       └── Projection/
│
├── InteractionAnalysis/               # BC: Interaction Analysis (CORE)
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── ActiveTreatments.php             # VO (collection immutable Treatment → substances DCI)
│   │   │   ├── DetectedInteraction.php          # VO (interaction détectée + matchType)
│   │   │   ├── InteractionReport.php            # VO (Cycle 1), promu Aggregate Cycle 2
│   │   │   └── MatchType.php                    # VO (enum: DIRECT, VIA_CLASS_A/B, VIA_BOTH_CLASSES)
│   │   ├── Event/                               # (Cycle 2+)
│   │   │   ├── InteractionAnalysisCompleted.php
│   │   │   ├── CriticalInteractionDetected.php
│   │   │   └── TherapeuticRedundancyFound.php
│   │   ├── Port/
│   │   │   └── DrugInteractionLookupInterface.php  # ACL vers Drug Catalog
│   │   └── Service/
│   │       └── InteractionEngine.php            # Domain Service (interface)
│   ├── Application/                             # (Cycle 2+)
│   │   ├── Command/
│   │   │   └── AnalyzePatientInteractions/
│   │   └── EventSubscriber/
│   │       ├── OnTreatmentAdded_TriggerAnalysis.php
│   │       └── OnTreatmentModified_TriggerAnalysis.php
│   └── Infrastructure/
│       ├── Persistence/
│       ├── ACL/
│       │   └── ThesaurusInteractionLookup.php   # ACL : DrugInteraction → DetectedInteraction
│       └── Service/
│           └── ThesaurusInteractionEngine.php   # Moteur : direct + via classes + déduplication
│
├── AlertDecision/                     # BC: Alert & Decision
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── ClinicalAlert.php                # Aggregate Root
│   │   │   ├── AlertId.php
│   │   │   ├── AlertStatus.php                  # VO (enum)
│   │   │   ├── Override.php                     # VO
│   │   │   ├── Justification.php                # VO (min 50 chars)
│   │   │   ├── Notification.php                 # Entity
│   │   │   └── Escalation.php                   # VO
│   │   ├── Event/
│   │   │   ├── AlertRaised.php
│   │   │   ├── AlertAcknowledged.php
│   │   │   ├── AlertOverridden.php
│   │   │   ├── OverrideValidationRequested.php
│   │   │   ├── OverrideValidated.php
│   │   │   ├── AlertEscalated.php
│   │   │   └── AlertResolved.php
│   │   ├── Port/
│   │   │   ├── AlertRepositoryInterface.php
│   │   │   └── NotificationGatewayInterface.php  # Port (email, SMS, push)
│   │   ├── Policy/
│   │   │   ├── EscalationPolicy.php             # Règles d'escalade
│   │   │   └── OverridePolicy.php               # Règles d'override par rôle/sévérité
│   │   └── Exception/
│   │       ├── InsufficientJustificationException.php
│   │       └── UnauthorizedOverrideException.php
│   ├── Application/
│   │   ├── Command/
│   │   │   ├── AcknowledgeAlert/
│   │   │   ├── OverrideAlert/
│   │   │   ├── ValidateOverride/
│   │   │   └── EscalateAlert/
│   │   ├── ProcessManager/
│   │   │   └── AlertWorkflowProcessManager.php  # Saga: gère le lifecycle complet
│   │   └── EventSubscriber/
│   │       └── OnCriticalInteractionDetected_RaiseAlert.php
│   └── Infrastructure/
│       ├── Persistence/
│       ├── Notification/
│       │   ├── SymfonyMailerNotificationGateway.php
│       │   └── InAppNotificationGateway.php
│       └── Scheduler/
│           └── EscalationTimeoutScheduler.php
│
├── DrugCatalog/                       # BC: Drug Catalog (Supporting)
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── Drug.php                         # Read Model (pas d'ES ici)
│   │   │   ├── DrugInteraction.php              # Read Model
│   │   │   └── ATCClassification.php            # Read Model
│   │   └── Port/
│   │       ├── DrugRepositoryInterface.php
│   │       ├── BDPMClientInterface.php          # Port vers API externe
│   │       └── ThesaurusParserInterface.php     # Port vers le PDF ANSM
│   ├── Application/
│   │   └── Command/
│   │       ├── ImportBDPMDrugs/
│   │       └── ImportANSMThesaurus/
│   └── Infrastructure/
│       ├── Client/
│       │   └── HttpBDPMClient.php               # Adapter HTTP
│       ├── Parser/
│       │   └── PDFThesaurusParser.php           # Adapter PDF→struct
│       └── Persistence/
│           └── PostgresDrugRepository.php
│
├── Audit/                             # BC: Audit & Compliance (Read-Side only)
│   ├── Projection/
│   │   ├── AuditTrailProjector.php
│   │   ├── RegulatoryAlertLogProjector.php
│   │   └── PatientSafetyDashboardProjector.php
│   └── ReadModel/
│       ├── AuditTrailEntry.php
│       ├── RegulatoryAlertLog.php
│       └── PatientSafetyDashboard.php
│
└── SharedKernel/                      # Value Objects partagés entre BC
    ├── Domain/
    │   ├── PatientId.php
    │   ├── DrugId.php
    │   ├── ActiveSubstance.php
    │   ├── CISCode.php
    │   └── ATCCode.php
    ├── EventSourcing/
    │   ├── AggregateRoot.php                    # Base class
    │   ├── DomainEvent.php                      # Interface
    │   ├── EventStream.php
    │   └── EventStoreInterface.php
    └── Infrastructure/
        └── PostgresEventStore.php
```

---

## 6. Multi-Agent Build Strategy

L'objectif est d'apprendre à orchestrer plusieurs agents IA spécialisés (Claude Code)
pour construire ce projet efficacement. Chaque agent a son propre contexte, ses propres
règles, et ne connaît QUE son périmètre.

### 6.1 Architecture des Agents

```
┌─────────────────────────────────────────────────────┐
│            Agent Orchestrateur (toi)                 │
│  CLAUDE.md global : vision, conventions, Context Map│
│  Rôle : coordonne, valide la cohérence, gère le     │
│         backlog, décide quel agent appeler           │
└──────────┬──────────┬───────────┬───────────┬───────┘
           │          │           │           │
    ┌──────▼──┐ ┌─────▼───┐ ┌────▼────┐ ┌────▼────┐
    │ Agent   │ │ Agent   │ │ Agent   │ │ Agent   │
    │ Domain  │ │ Test    │ │ Infra   │ │ Review  │
    │ Expert  │ │ First   │ │ DevOps  │ │ & Refac │
    └─────────┘ └─────────┘ └─────────┘ └─────────┘
```

### 6.2 Agent Domain Expert

**Scope** : Domain Layer uniquement (Aggregates, VOs, Events, Domain Services)
**CLAUDE.md dédié** :

```markdown
# Agent Domain Expert — MediGuard

## Tu es
Un expert DDD/Event Sourcing spécialisé en pharmacovigilance.

## Tu ne fais JAMAIS
- Toucher à l'infrastructure (pas de Doctrine, pas de Symfony, pas de SQL)
- Écrire des tests (c'est le job de l'Agent Test)
- Parler de HTTP, API, controllers, serialization
- Utiliser des setters publics sur les Aggregates

## Tu fais TOUJOURS
- Modéliser avec des Value Objects immutables
- Protéger les invariants dans l'Aggregate Root
- Émettre des Domain Events pour chaque mutation
- Nommer en Ubiquitous Language pharma français
- Implémenter apply() pour la reconstitution ES

## Ubiquitous Language
- Traitement (pas "medication entry")
- Ordonnance (pas "prescription document")
- Bilan médicamenteux (pas "drug list")
- Contre-indication (severity level 1)
- Association déconseillée (severity level 2)
- Précaution d'emploi (severity level 3)
- À prendre en compte (severity level 4)
- Override (un professionnel qui passe outre une alerte)
- Escalade (notification au niveau supérieur)

## Context Map (pour savoir où tu interviens)
[insérer la Context Map ici]
```

### 6.3 Agent Test First

**Scope** : Tests uniquement — écrit les tests AVANT le code
**CLAUDE.md dédié** :

```markdown
# Agent Test First — MediGuard

## Tu es
Un architecte de tests TDD strict.

## Philosophie
- RED first : le test doit FAIL avant que le code existe
- InMemory repositories TOUJOURS (jamais de mocks on save)
- Un test = un comportement métier = un scénario du domaine
- Given/When/Then dans les noms de tests
- Pas de tests d'infrastructure dans la couche domain

## Structure de test
tests/
├── Unit/
│   ├── Identity/Domain/Model/
│   ├── TherapeuticRecord/Domain/Model/
│   ├── InteractionAnalysis/Domain/Model/
│   └── AlertDecision/Domain/Model/
├── Integration/
│   ├── Application/Command/    # Teste handlers avec InMemory repos
│   └── Application/Query/
└── Functional/
    └── Infrastructure/API/     # Teste les endpoints API

## Pattern pour les tests Domain
```php
/** @test */
public function it_should_detect_contraindication_when_adding_conflicting_treatment(): void
{
    // Given
    $record = PatientTherapeuticRecordMother::withTreatment(
        DrugReferenceMother::warfarine()
    );
    $interactionEngine = new InMemoryInteractionEngine([
        InteractionMother::contraIndication('warfarine', 'fluconazole')
    ]);
    
    // When
    $report = $interactionEngine->analyzeIncremental(
        $record->activeTreatments(),
        TreatmentMother::fluconazole()
    );
    
    // Then
    self::assertTrue($report->hasCriticalInteraction());
    self::assertCount(1, $report->detectedInteractions());
    self::assertEquals(
        InteractionSeverity::CONTRA_INDICATION,
        $report->maxSeverity()
    );
}
```

## Tu ne fais JAMAIS
- Écrire du code de production
- Utiliser des mocks pour les repositories (InMemory only)
- Tester l'implémentation plutôt que le comportement
- Écrire des tests sans les faire échouer d'abord
```

### 6.4 Agent Infra/DevOps

**Scope** : Docker, CI/CD, Event Store, migrations, config Symfony
**CLAUDE.md dédié** :

```markdown
# Agent Infra — MediGuard

## Tu es
Un ingénieur infrastructure spécialisé Symfony + Docker + PostgreSQL.

## Ton périmètre
- Docker Compose (PostgreSQL, RabbitMQ, Mailpit)
- Migrations Doctrine (event_store, snapshots, read models)
- Configuration Symfony Messenger (transports, routing)
- GitHub Actions (CI: tests + PHPStan level 8)
- Makefile pour les commandes courantes

## Tu ne fais JAMAIS
- Toucher au Domain Layer
- Écrire de la logique métier
- Modifier des Aggregates ou Value Objects
- Prendre des décisions d'architecture domain

## Standards
- PHPStan level 8
- PHP CS Fixer (PER-CS2.0)
- Symfony 7.4 LTS best practices
- Multi-stage Docker builds
```

### 6.5 Agent Review & Refactoring

**Scope** : Revue de code, détection de code smells DDD, refactoring
**CLAUDE.md dédié** :

```markdown
# Agent Review — MediGuard

## Tu es
Un reviewer senior spécialisé DDD/Clean Architecture.

## Checklist de review
- [ ] Les invariants sont protégés dans l'Aggregate Root ?
- [ ] Les Value Objects sont immutables ?
- [ ] Pas de logique métier dans Application ou Infrastructure ?
- [ ] Les Domain Events sont au passé et factuels ?
- [ ] Pas de dépendance Infrastructure → Domain ?
- [ ] Les tests testent le comportement, pas l'implémentation ?
- [ ] L'Ubiquitous Language est respecté ?
- [ ] Le Bounded Context ne fuit pas dans un autre ?

## Tu proposes
- Des extractions de Value Objects
- Des renommages vers l'Ubiquitous Language
- Des invariants manquants
- Des Domain Events manquants
- Des violations d'architecture hexagonale
```

### 6.6 Workflow Multi-Agent typique

```
1. Toi (Orchestrateur) : "Sprint 1 — Therapeutic Record: AddTreatment"

2. Agent Test First :
   → Écrit test_it_should_add_treatment_to_empty_record()
   → Écrit test_it_should_reject_duplicate_treatment()
   → Écrit test_it_should_emit_treatment_added_event()
   → Les tests FAIL (RED)

3. Agent Domain Expert :
   → Implémente PatientTherapeuticRecord.addTreatment()
   → Implémente les VOs: DrugReference, Posology, TreatmentStatus
   → Implémente le Domain Event TreatmentAdded
   → Les tests PASS (GREEN)

4. Agent Review :
   → Review le code, propose des améliorations
   → "Le VO Posology devrait valider que la dose est positive"
   → "Il manque l'invariant sur la date de fin > date de début"

5. Agent Domain Expert :
   → Applique les corrections

6. Agent Test First :
   → Ajoute les tests pour les nouveaux invariants
   → Vérifie que tout passe

7. Agent Infra :
   → Implémente le PostgresTherapeuticRecordRepository (Event Store)
   → Configure le Messenger routing pour TreatmentAdded
   → Ajoute le endpoint API si nécessaire

8. Agent Review :
   → Review finale, validation
```

---

## 7. Build Plan — Phases

### Phase 0 : Fondations (1 semaine)

- [ ] Setup Docker Compose (PostgreSQL, RabbitMQ, Mailpit)
- [ ] Init Symfony 7.4 LTS skeleton (PHP 8.5)
- [ ] Créer la table `event_store` + `aggregate_snapshots`
- [ ] Implémenter `SharedKernel/EventSourcing` (AggregateRoot, DomainEvent, EventStore)
- [ ] Configurer Symfony Messenger (command bus, event bus, query bus)
- [ ] Configurer PHPStan level 8
- [ ] Setup GitHub Actions (tests + analyse statique)
- [ ] Créer les CLAUDE.md pour chaque agent
- [ ] Premier test GREEN : un Aggregate vide se reconstitue depuis l'Event Store

### Phase 1 : Identity & Drug Catalog (2 semaines)

- [ ] BC Identity : User Aggregate + Registration flow
- [ ] BC Identity : ConsentGrant Aggregate + Grant/Revoke
- [ ] BC Drug Catalog : Import BDPM (API REST)
- [ ] BC Drug Catalog : Parse Thésaurus ANSM (PDF → structured data)
- [ ] Auth JWT + rôles (Patient, Pharmacist, Prescriber)
- [ ] API endpoints : registration, login, consent management
- [ ] Tests : ~40-50 tests

### Phase 2 : Therapeutic Record (2 semaines)

- [ ] PatientTherapeuticRecord Aggregate (Event Sourced)
- [ ] Commands : AddTreatment, ModifyTreatment, StopTreatment, ReportSelfMedication
- [ ] Invariants : duplicate check, date validation, access control via Consent
- [ ] Read Models : active treatments, treatment history
- [ ] API endpoints : CRUD treatments
- [ ] Tests : ~40-50 tests (cumul ~90-100)

### Phase 3 : Interaction Analysis — LE CORE (3 semaines)

- [ ] InteractionEngine Domain Service (interface + implémentation)
- [ ] InteractionReport Aggregate (Event Sourced)
- [ ] Analyse substance/substance depuis le Thésaurus
- [ ] Analyse classe/substance (mapping ATC)
- [ ] Détection de redondances thérapeutiques (même classe ATC)
- [ ] RiskScore calculation (scoring pondéré par sévérité)
- [ ] Trigger automatique sur TreatmentAdded/Modified (event subscriber)
- [ ] API : GET /patients/{id}/interaction-report
- [ ] Tests : ~50-60 tests (cumul ~150-160)

### Phase 4 : Alert & Decision Workflow (2 semaines)

- [ ] ClinicalAlert Aggregate (Event Sourced)
- [ ] Workflow complet : Raise → Acknowledge → Override → Validate → Resolve
- [ ] EscalationPolicy (timeout 24h → escalade)
- [ ] OverridePolicy (CI nécessite 2e validation)
- [ ] Notifications (email via Symfony Mailer)
- [ ] Process Manager / Saga pour le lifecycle
- [ ] API : alertes, override, acknowledge
- [ ] Tests : ~40-50 tests (cumul ~200)

### Phase 5 : Audit, Polish & Frontend (2 semaines)

- [ ] Projections Audit Trail
- [ ] Dashboard Patient (React)
- [ ] Dashboard Pharmacien (React)
- [ ] Snapshot strategy pour gros Aggregates
- [ ] Performance : index, query optimization
- [ ] Documentation API (OpenAPI)
- [ ] README + démo
- [ ] Tests finaux : objectif 250+ tests

---

## 8. Données de test réalistes

### Scénarios cliniques pour le développement

**Scénario 1 : Contre-indication absolue**
Patient sous Warfarine (AVK) → ajout Fluconazole (antifongique)
→ CI : inhibition CYP2C9 → risque hémorragique majeur
→ Alerte CI → override interdit sans validation d'un 2e pro

**Scénario 2 : Association déconseillée**
Patient sous Metformine (diabète) → ajout produit de contraste iodé
→ AD : risque d'acidose lactique
→ Alerte AD → override possible avec justification

**Scénario 3 : Précaution d'emploi**
Patient sous Oméprazole (IPP) → ajout Clopidogrel (antiagrégant)
→ PE : diminution de l'efficacité du Clopidogrel (CYP2C19)
→ Alerte PE → recommandation : substituer par Pantoprazole

**Scénario 4 : Redondance thérapeutique**
Patient sous Ibuprofène → ajout Kétoprofène
→ Même classe ATC (M01AE) : double AINS
→ Alerte redondance → risque GI et rénal cumulé

**Scénario 5 : Polymédication complexe**
Patient de 75 ans :
- Warfarine (anticoagulant)
- Amiodarone (anti-arythmique) → interaction avec Warfarine (CYP2C9)
- Oméprazole (IPP)
- Simvastatine (statine) → interaction avec Amiodarone (CYP3A4)
- Paracétamol (antalgique)
→ Multiples interactions croisées, RiskScore élevé
→ Dashboard complexe avec priorisation des alertes
```
