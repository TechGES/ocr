# Tests OCR : exécution et CI

## Commandes

| Besoin | Commande |
|---|---|
| Toute la suite (bloquante en PR) | `composer test` |
| Uniquement les tests MSA (filtre sur « MSA » dans le titre) | `composer test:msa` |
| Un fichier / une catégorie ciblée | `vendor/bin/pest tests/Unit/MsaProblematicLotRegressionTest.php` ou `vendor/bin/pest --filter="KBIS"` |
| Syntaxe PHP | `composer lint` |
| Couverture de lignes (nécessite pcov ou xdebug) | `composer test:coverage` |
| Tests manuels sur pièces synthétiques (LOCAL UNIQUEMENT, appelle le LLM) | `composer test:manual` |

Prérequis : PHP 8.4+, Composer, `poppler-utils` (pdftotext).

## Typologie unitaire / intégration (classement de l'audit)

Le dépôt n'a qu'un dossier `tests/Unit` ; ce classement est conceptuel.

| Catégorie | Définition | Fichiers |
|---|---|---|
| Unitaire pur | logique seule, collaborateurs mockés, aucun I/O | MrzProcessor, ProcessedDocumentResult, MsaProblematicLot, MsaTextParserEdgeCases, OpenAiDocumentAnalyzer, DocumentNormalization, DocumentExtractor (lecture d'un chemin de fixture synthétique pour le prompt) |
| Intégration légère (bloquante) | conteneur Laravel (Testbench), `Http::fake`, binaire `pdftotext`, ou lecture de fichiers versionnés (pièces synthétiques) | OllamaClient, OpenAiClient, DocumentProcessorOpenAi, DocumentInputDetector, VisionDocumentTranscriber |
| Intégration réelle (manuelle, jamais en CI) | vrai LLM + pièces synthétiques via `DocumentProcessor::processFile` | Cin/Kbis/ActePropriete/TitreDeSejour FixtureProcessingTest (9 tests) |

Manque : aucun test d'intégration déterministe de bout en bout (fichier MSA synthétique -> `processFile` avec LLM stubbé).

## Niveaux de tests

- **Bloquants (PR)** : tout `tests/Unit` hors tests manuels. Aucun réseau, aucun LLM (clients mockés), < 5 s.
- **Manuels** (`RUN_MANUAL_OCR_TESTS=1`) : 9 tests `*FixtureProcessingTest` qui appellent un vrai LLM sur les PDF/images synthétiques. Non déterministes, jamais en CI. Ils sont « skipped » par défaut et signalés comme tels.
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
- **Pièces binaires utilisées par les tests** : uniquement les pièces synthétiques `tests/Fixtures/documents/*/*_synthetic*` (9 fichiers), générées par `python3 tests/Support/generate_synthetic_fixtures.py` (pillow + reportlab, sortie déterministe, noms, numéros et adresses fictifs, filigrane « SPÉCIMEN - DONNÉES FICTIVES »). Elles servent à la suite bloquante (`DocumentInputDetectorTest`, `DocumentExtractorTest`, `DocumentProcessorOpenAiTest`, `VisionDocumentTranscriberTest`) et aux tests manuels.
- **Pièces d'origine (legacy)** : 9 fichiers sans suffixe `_synthetic` (`cin.webp`, `cnie.jpg`, `cin_Thierry Gaurenne.pdf`, `cin_WE.pdf`, `ges_kbis.pdf`, `conibi.pdf`, `infonet.pdf`, `acte.jpg`, `titre_de_propriete.pdf`). Statut `unverified` : leur caractère synthétique n'est pas établi. **Aucun test ne les référence**, ne les utilisez pas. Leur retrait (`git rm` + ajustement du manifeste) et leur exposition publique relèvent d'un arbitrage séparé (ticket ID-3314, suite).
- `tests/Fixtures/manifest.json` liste chaque pièce (SHA-256, statut `synthetic|anonymised|unverified`). Après régénération ou ajout : `python3 tests/Support/update_fixtures_manifest.py`, puis relire le statut.
- `VersionedFixturesGuardTest` échoue si : une pièce est ajoutée, retirée ou modifiée sans mise à jour du manifeste ; un test référence une pièce absente du manifeste ou non `synthetic`/`anonymised` (chemins avec espaces, accents, guillemets simples ou doubles, répertoires inclus) ; git suit `.env`, `lot*.txt`, `OCR-*` ou `storage/`. Ses tests négatifs prouvent que le contrôle rejette bien ces cas.
- **Limites du garde-fou** : le statut est déclaratif (traçabilité, pas anonymisation) ; une référence construite dynamiquement (concaténation, `glob`) ou dans un fichier non `.php` n'est pas vue ; le contenu des pièces n'est pas analysé.
- Tests manuels (`RUN_MANUAL_OCR_TESTS=1`) : attendent les valeurs des pièces synthétiques, jamais rejoués avec un vrai LLM à ce jour.
- Jamais de document de production réel dans Git ni dans la CI.
- Reste hors périmètre : des données d'allure réelle subsistent dans des prompts de `src/` et des MRZ de `MrzProcessorTest` / `DocumentNormalizationServiceTest`.

Voir aussi `docs/audit/ID-3314-rapport-audit.md` (audit consolidé) et `docs/audit/ID-3314-procedure-livraison.md` (application et livraison des patches).
