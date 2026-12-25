# ADR 0003 — Projection synchrone des alertes patient

**Statut** : Accepté
**Date** : 2026-12-25

## Contexte

`GetPatientAlertsHandler` lisait tous les events `alert_raised` de `event_store`, tous patients confondus, puis reconstituait chaque alerte du patient. Le coût grandissait avec le nombre total d'alertes.

L'ADR 0001 prévoit que les projections consomment les events depuis `event.bus`, en asynchrone. Elle signale aussi un risque : si RabbitMQ est indisponible juste après le commit, l'event est enregistré mais jamais publié.

## Décision

La table `patient_alerts` est mise à jour par `EventSourcedAlertRepository`, dans la même transaction que `event_store`.

## Justification

Une contre-indication enregistrée doit apparaître à l'écran, même si RabbitMQ est arrêté. Avec une projection asynchrone, une publication perdue rendrait l'alerte invisible pour le professionnel de santé, sans aucune erreur.

## Conséquences

- Un changement de statut est visible dès la réponse HTTP, sans attendre le worker.
- Les events continuent d'être publiés sur `event.bus` pour les autres abonnés.
- Une erreur de projection annule l'enregistrement de l'alerte. C'est voulu : les deux tables ne peuvent pas diverger.
- La migration remplit la table à partir des events existants.
