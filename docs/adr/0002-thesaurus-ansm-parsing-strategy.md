# ADR 0002 — Stratégie de parsing du Thésaurus ANSM

**Statut** : Accepté
**Date** : 2026-04-05
**Phase** : 1 (Drug Catalog)

## Contexte

Le Thésaurus ANSM des interactions médicamenteuses est publié sous forme de **PDF** (pas d'API, pas de format structuré). Il est la source officielle qui alimente :

- `drug_interactions` : 3220 couples `(substance_a, substance_b)` avec sévérité, risque clinique et conduite à tenir.
- `therapeutic_class_members` : 1924 couples `(class_name, substance)` mappant chaque classe thérapeutique (ANTIVITAMINES K, ARA II, ...) à ses DCI membres.

Trois propriétés rendent le parsing non-trivial :

1. **Format colonnes** : chaque interaction est présentée en deux colonnes côte-à-côte (risque à gauche, sévérité + recommandation à droite), cohabitant sur les mêmes lignes textuelles.
2. **Voir aussi multi-lignes** : les références croisées (`Voir aussi : ...`) peuvent wrapper, avec du texte en majuscules sur la ligne de continuation (ex. `CYP3A4`).
3. **Sous-titres indentés** : sous un protagoniste, il existe des sections en majuscules (`ANTI-INFECTIEUX ET HEMOSTASE`) qui ne sont **pas** des protagonistes.

## Décisions

### 1. Utiliser `pdftotext -layout` (poppler-utils) et non `-raw`

**Testé** : en mode `-raw`, pdftotext sérialise le contenu par ordre de lecture interne du PDF. L'ordre obtenu est `[sévérité, recommandation, risque]` — sans séparateur — ce qui **empêche de distinguer où finit la recommandation et où commence le risque**.

**Retenu** : `-layout` préserve la structure bi-colonne visuelle. Sur chaque ligne textuelle, les deux colonnes sont séparées par au moins 3 espaces consécutifs. C'est exploitable avec `preg_split('/ {3,}/')`.

### 2. Parser colonnaire avec seuil d'indentation

Pour chaque ligne dans un bloc d'interaction :

- **2+ chunks** (ligne bi-colonne) : `chunks[0]` = risque, `chunks[1..]` = sévérité (première fois) puis recommandation.
- **1 chunk** : on regarde l'indentation d'origine. Au-delà de **55 colonnes**, c'est une continuation de la colonne droite (recommandation). En-dessous, c'est une continuation de la colonne gauche (risque).

Le seuil de 55 est empirique mais robuste : colonne gauche du PDF ANSM à ~22 cols, colonne droite à ~80+ cols.

### 3. Protagoniste A = strict colonne 0

Un protagoniste A (ex. `ANTIVITAMINES K`) est **toujours** en colonne 0, sans la moindre indentation. Les sous-titres comme `" ANTI-INFECTIEUX ET HEMOSTASE"` (1 espace d'indent) sous AVK sont du contenu descriptif, pas des protagonistes.

Cette règle élimine des faux positifs critiques. Tolérer même un espace d'indentation capturait des sous-sections comme protagonistes et cassait le chaînage `A → + B` des interactions suivantes.

### 4. Lookahead `isFollowedByPlus` tolérant au contenu descriptif

Un protagoniste A est séparé de son premier `+ B` par jusqu'à 10+ lignes de contenu descriptif (parenthétiques `(warfarine, acenocoumarol, ...)`, `Voir aussi : ...`, sous-titres, paragraphes d'explications). Le lookahead traverse tout ce contenu et retourne `true` si un `+` apparaît **avant** qu'un autre candidat col-0 all-caps n'apparaisse.

C'est le double verrou du point 3 : on n'accepte un candidat protagoniste que s'il est réellement suivi par un `+` dans son propre bloc.

### 5. Mode cross-ref : sortie uniquement sur `+`

Les lignes `Voir aussi : ...` peuvent wrapper sur plusieurs lignes physiques, avec des références en majuscules sur la continuation :

```
HALOFANTRINE
 Voir aussi : substances susceptibles de donner des torsades de pointes - substrats à risque du
 CYP3A4
+ FLUCONAZOLE
```

Le mode cross-ref activé par `Voir aussi` ne se désactive **que** sur une ligne `+`. Si on sortait aussi sur détection d'ALL CAPS, `CYP3A4` deviendrait un faux protagoniste et toutes les interactions suivantes de HALOFANTRINE seraient réassignées à `CYP3A4`.

### 6. Severité : labels complets + abréviations en multi-sévérité

Le PDF utilise les labels complets sur une ligne simple (`Association DECONSEILLEE`) mais passe aux abréviations lorsqu'il y a plusieurs sévérités (`CI - ASDEC - APEC` pour une interaction dont la sévérité dépend du dosage). Le parser supporte les deux formes, et en multi-sévérité il **retient la plus sévère** (ordre `CI > AD > PE > APEC`).

Mapping : `CI`, `ASDEC`→`AD`, `PE`, `APEC`.

### 7. Ordre des substances : directionnel, pas de tri

Dans le Thésaurus, `(A, B)` = « patient sous A à qui on ajoute B ». L'ordre est sémantique (le risque clinique peut être directionnel). On le **préserve** à l'insert. La bidirectionnalité est gérée côté lecture par `DrugInteractionRepositoryInterface::findBySubstances()` via un `WHERE (a=:x AND b=:y) OR (a=:y AND b=:x)`.

### 8. Extraction des classes thérapeutiques vs substances individuelles

Le Thésaurus désigne ses protagonistes soit par DCI (`WARFARINE`), soit par classe thérapeutique (`ANTIVITAMINES K`, `ANTAGONISTES DES RÉCEPTEURS DE L'ANGIOTENSINE II`). Les substances membres de chaque classe apparaissent entre parenthèses sous la classe, potentiellement sur plusieurs lignes :

```
ANTIVITAMINES K
 (acénocoumarol, fluindione, phenindione, tioclomarol,
 warfarine)
+ ALLOPURINOL
```

Le parser bufferise de la première `(` jusqu'à la `)` fermante, split sur virgule top-level (pas de gestion des parenthèses imbriquées — cas rare), et yield un `TherapeuticClassMember` par substance. Cette extraction fonctionne pour **les deux protagonistes** A et B.

Le parser retourne donc désormais un union type : `Generator<DrugInteraction|TherapeuticClassMember>`. Le handler d'import dispatche via `instanceof`.

### 9. Normalisation DCI des substances membres

Le Thésaurus référence certaines substances sous leur forme saline (`CANDESARTAN CILEXETIL`, la prodrogue ester) alors que l'usage clinique et la BDPM manipulent la DCI simple (`CANDESARTAN`). Sans normalisation, `WHERE substance = 'CANDESARTAN'` retournerait 0 résultats.

Le `SubstanceNormalizer` (initialement conçu pour aligner les substances BDPM sur la nomenclature ANSM — sels, hydrates, esters) est appliqué dans le handler d'import **avant save** sur chaque `TherapeuticClassMember.substance`. Résultat : `therapeutic_class_members.substance` est aligné avec `drugs.normalized_substances`, rendant possible le pipeline `CIS → DCI → classes → interactions`.

Le `DrugInteraction.substance_a/substance_b` n'est volontairement **pas** normalisé : ces champs sont exposés tels quels pour traçabilité vers le Thésaurus source.

## Conséquences

### Positives

- **3220 interactions + 1924 class members importés** (168 classes thérapeutiques, 910 DCI normalisées) — couverture quasi-complète du Thésaurus.
- Parser **unit-testable** sans pdftotext : l'interface `PdfTextExtractor` permet la substitution en tests.
- Séparation **clean** des champs `clinical_risk` et `recommendation`, exploitable directement par le BC `InteractionAnalysis` (Phase 3).
- **Pipeline E2E opérationnel** : `CIS → drugs.normalized_substances → therapeutic_class_members → drug_interactions`.

### Négatives (assumées)

- **Couplage fort au format du PDF ANSM**. Si l'ANSM restructure sa mise en page (nouvelle charte graphique, colonnes inversées, nouveau seuil d'indentation), le parser nécessitera un ré-étalonnage. Mitigation : les tests unitaires contiennent des fixtures représentatives du format actuel.
- **Seuil de 55 cols magique**. Pourrait devenir une constante exposée si la mise en page change sur une future version. Actuellement `private const RIGHT_COLUMN_THRESHOLD`.
- **Pas de détection sémantique des faux positifs** : si l'ANSM introduit un protagoniste d'une seule lettre ou un nouveau format de sous-titre, on pourrait corrompre silencieusement l'import. Mitigation future : un rapport post-import (top-N protagonistes, histogramme des longueurs) pour détection d'anomalies.

## Alternatives rejetées

- **`pdftotext -raw`** : perd la séparation reco/risque (voir point 1).
- **Parsing via `pdf-parser` / `smalot/pdfparser` PHP** : alternative pure-PHP sans binaire externe. Rejetée car beaucoup plus lente sur 100+ pages, moins robuste sur les layouts complexes, et ajoute une dépendance lourde.
- **OCR / extraction sémantique** : overkill pour un PDF textuel bien structuré.
- **Scraper HTML de la page ANSM** : la page produit uniquement un lien vers le PDF, pas de version HTML structurée.

## Références

- Source : <https://ansm.sante.fr/uploads/2023/08/18/20230818-thesaurus-referentiel-des-interaction-medicamenteuses-aout-2023.pdf>
- `src/DrugCatalog/Infrastructure/Import/ThesaurusANSMParser.php`
- `src/DrugCatalog/Infrastructure/Import/PdfTextExtractor.php` (port) + `PdfToTextConverter.php` (adapter poppler-utils)
- `src/DrugCatalog/Domain/Service/SubstanceNormalizer.php` (normalisation DCI partagée BDPM + Thésaurus)
- `tests/Unit/DrugCatalog/Infrastructure/Import/ThesaurusANSMParserTest.php` (14 tests, fixtures représentatives)
