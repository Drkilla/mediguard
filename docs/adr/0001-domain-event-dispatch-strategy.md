# ADR 0001 — Stratégie de dispatch des Domain Events

**Statut** : Accepté
**Date** : 2026-04-05
**Phase** : 0 (Fondations)

## Contexte

MediGuard est un système Event Sourced où chaque Aggregate persiste ses mutations sous forme de `DomainEvent` dans la table `event_store`. Ces events doivent également être publiés sur `event.bus` (transport async / RabbitMQ) pour être consommés par :

- les **Projections** (read models, audit trail)
- les **Process Managers / Sagas** (lifecycle alertes, escalations)
- les **Event Subscribers inter-BC** (ex : `TreatmentAdded` → trigger `InteractionEngine`)

La question : **quand et par qui** un `DomainEvent` est-il dispatché sur le bus après avoir été persisté ?

## Options étudiées

### Option A — Dispatch par le Repository (retenue)

Le repository, après avoir appelé `eventStore->append()`, dispatche chaque event pulled sur `event.bus`.

```
save() → eventStore.append() → foreach events: eventBus.dispatch()
```

### Option B — Dispatch par le Handler applicatif

Chaque `CommandHandler` appelle `repo.save()` puis dispatche manuellement les events pulled.

### Option C — Transactional Outbox

`event_store` sert d'outbox. Un worker polle les events non-publiés (`published_at IS NULL`), les publie, puis marque la ligne comme publiée. Garantit l'at-least-once en cas de crash entre commit DB et publish.

## Décision

**Option A pour les phases 0 à 3.** Migration planifiée vers **Option C (outbox)** en Phase 4 quand le workflow `AlertRaised → Escalation` rendra la perte d'event inacceptable.

## Justification

1. **Invariant système** : la règle « save ⇒ publish » doit être garantie par l'infrastructure, pas par la discipline des handlers. À mesure que les Commands se multiplient, la duplication du dispatch côté handler crée un risque d'oubli silencieux.

2. **Cohérence avec l'Event Sourcing** : en ES, les events *sont* la persistance. Le repository appelle déjà `eventStore->append()` — ajouter le dispatch immédiatement après est la continuation naturelle de la même opération logique.

3. **Handlers focalisés** : les `CommandHandler` restent des orchestrateurs purs (load → mutate → save), sans plomberie de publication.

4. **Coût nul** : le transport `async` pousse dans RabbitMQ en millisecondes, sans blocage de la commande d'origine.

## Conséquences

### Positives
- Aucun `CommandHandler` ne peut oublier de publier un event.
- Les tests de handler n'ont pas à assertir le dispatch (c'est une propriété du repository).
- Le `DispatchAfterCurrentBusMiddleware` de Messenger (actif par défaut) garantit que les events sont dispatchés **après** que le handler de la Command courante ait retourné — évite les inversions de causalité.

### Négatives (assumées)
- **Fenêtre dual-write** : si un crash survient entre le commit PostgreSQL et l'envoi RabbitMQ, les events sont persistés mais non publiés. Silencieux. Le risque est étroit (exception réseau/process) mais réel.
- **Couplage Infrastructure → Messenger** : le repo dépend désormais de `MessageBusInterface`. Acceptable car les deux sont dans la couche Infrastructure.

### Parade à terme (ADR future)
Passage à l'**Outbox** en Phase 4 :
1. Ajouter colonne `published_at TIMESTAMPTZ NULL` sur `event_store`
2. Worker dédié (`messenger:consume outbox`) poll les lignes `published_at IS NULL ORDER BY id`
3. Publie sur `event.bus`, marque `published_at = NOW()` dans la même transaction
4. Le dispatch dans le repository devient un simple `NOTIFY` pour réveiller le worker

## Implémentation concrète

Les repositories Event Sourced reçoivent `MessageBusInterface` nommé `eventBus` via autowire :

```php
public function __construct(
    private readonly EventStore $eventStore,
    #[Target('eventBus')]
    private readonly MessageBusInterface $eventBus,
) {}

public function save(PatientTherapeuticRecord $record): void
{
    $events = $record->pullDomainEvents();
    if ($events === []) {
        return;
    }
    $this->eventStore->append(
        aggregateId: $record->aggregateId(),
        aggregateType: 'PatientTherapeuticRecord',
        stream: new EventStream($events),
        expectedVersion: $record->version() - count($events),
    );
    foreach ($events as $event) {
        $this->eventBus->dispatch($event);
    }
}
```

En environnement `test`, `event.bus` route vers `in-memory://`, ce qui permet d'asserter les dispatches sans RabbitMQ.

## Références

- `config/packages/messenger.yaml` — configuration des 3 bus
- `docs/mediguard-architecture.md` §Event Sourcing — table `event_store`
- Fowler, *Patterns of Enterprise Application Architecture* — Unit of Work + Outbox
