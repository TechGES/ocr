# Tests OCR : exécution et CI

## Commandes

| Besoin | Commande |
|---|---|
| Toute la suite (bloquante en PR) | `composer test` |
| Uniquement les tests MSA (filtre sur « MSA » dans le titre) | `composer test:msa` |
| Un fichier / une catégorie ciblée | `vendor/bin/pest tests/Unit/MsaProblematicLotRegressionTest.php` ou `vendor/bin/pest --filter="KBIS"` |
| Syntaxe PHP | `composer lint` |
| Couverture de lignes (nécessite pcov ou xdebug) | `composer test:coverage` |
| Tests manuels sur pièces réelles (LOCAL UNIQUEMENT, appelle le LLM) | `composer test:manual` |

Prérequis : PHP 8.4+, Composer, `poppler-utils` (pdftotext).

## Typologie unitaire / intégration (classement de l'audit)

Le dépôt n'a qu'un dossier `tests/Unit` ; ce classement est conceptuel.

| Catégorie | Définition | Fichiers |
|---|---|---|
| Unitaire pur | logique seule, collaborateurs mockés, aucun I/O | MrzProcessor, ProcessedDocumentResult, MsaProblematicLot, MsaTextParserEdgeCases, OpenAiDocumentAnalyzer, DocumentNormalization, DocumentExtractor (lecture d'un chemin de fixture pour le prompt) |
| Intégration légère (bloquante) | conteneur Laravel (Testbench), `Http::fake`, binaire `pdftotext`, ou lecture de fichiers versionnés | OllamaClient, OpenAiClient, DocumentProcessorOpenAi, DocumentInputDetector, VisionDocumentTranscriber |
| Intégration réelle (manuelle, jamais en CI) | vrai LLM + pièces réelles via `DocumentProcessor::processFile` | Cin/Kbis/ActePropriete/TitreDeSejour FixtureProcessingTest (9 tests) |

Manque : aucun test d'intégration déterministe de bout en bout (fichier MSA synthétique -> `processFile` avec LLM stubbé).

## Niveaux de tests

- **Bloquants (PR)** : tout `tests/Unit` hors tests manuels. Aucun réseau, aucun LLM (clients mockés), < 5 s.
- **Manuels** (`RUN_MANUAL_OCR_TESTS=1`) : 9 tests `*FixtureProcessingTest` qui appellent un vrai LLM sur des PDF/images. Non déterministes, jamais en CI. Ils sont « skipped » par défaut et signalés comme tels.
- **Étendu** : job GitHub `Pest extended` (manuel via `workflow_dispatch` ou hebdomadaire) qui produit la couverture de lignes. Non bloquant.

## CI GitHub (`.github/workflows/tests.yml`)

- Déclenchement : toute PR (quelle que soit la branche cible, y compris PR empilées) ; push sur `develop`, `main`, `master`.
- Job `Pest (blocking)` : lint syntaxique + `composer test`.
- **Le blocage du merge n'est pas dans le workflow** : il faut déclarer le check `Pest (blocking)` comme *required status check* dans la protection de branche (ou ruleset) de `develop` et `main` (Settings > Branches). Sans cela, un job rouge n'empêche pas le merge.

## Quand un test devient rouge après une évolution OCR

1. Lancer `composer test` en local et lire le diff attendu / obtenu.
2. Régression réelle : corriger le code, pas le test.
3. Règle métier volontairement changée : mettre à jour le test dans la même PR, avec la justification dans la description.
4. Ne jamais supprimer ou désactiver un test pour faire passer la CI. Un test volontairement non bloquant doit être documenté ici avec sa raison.
5. Un bug trouvé sur un document de production : reproduire la structure minimale avec un texte synthétique (voir `MsaProblematicLotRegressionTest`), jamais commiter la pièce.

## Fixtures

- Textes MSA compacts dans `MsaProblematicLotRegressionTest` et `MsaTextParserEdgeCasesTest` : synthétiques, utilisables en CI.
- `tests/Fixtures/documents/*` : pièces binaires utilisées par `DocumentInputDetectorTest` (détection du type d'entrée, bloquant) et par les tests manuels. **Leur caractère synthétique/anonymisé n'est pas établi** : voir le rapport d'audit ID-3314. `tests/Fixtures/manifest.json` liste chaque pièce (SHA-256, statut `synthetic|anonymised|unverified`) ; `VersionedFixturesGuardTest` échoue si une pièce est ajoutée, retirée ou modifiée sans mise à jour du manifeste. Le garde-fou prouve la traçabilité, pas l'anonymisation.
- Jamais de document de production réel dans Git ni dans la CI.

## Fixtures synthétiques (ID-3314)

- Toutes les pièces utilisées par les tests sont **synthétiques** : `tests/Fixtures/documents/*/*_synthetic*`, générées par `python3 tests/Support/generate_synthetic_fixtures.py` (pillow + reportlab ; sortie déterministe ; noms, numéros et adresses fictifs ; filigrane « SPÉCIMEN - DONNÉES FICTIVES »).
- Après régénération ou ajout d'une pièce : `python3 tests/Support/update_fixtures_manifest.py`, puis relire le statut dans `tests/Fixtures/manifest.json`.
- Les 9 pièces d'origine restent dans le dépôt, statut `unverified`, marquées `legacy` : **aucun test ne les référence** (garde-fou `VersionedFixturesGuardTest`). Leur suppression (`git rm`) et leur exposition publique relèvent d'un arbitrage séparé.
- Les tests manuels (`RUN_MANUAL_OCR_TESTS=1`) attendent désormais les valeurs synthétiques ; elles n'ont pas été rejouées avec un vrai LLM (voir le rapport d'audit v3).
- Reste hors périmètre : des données d'allure réelle subsistent dans des prompts de `src/` et des MRZ de `MrzProcessorTest` / `DocumentNormalizationServiceTest`.
