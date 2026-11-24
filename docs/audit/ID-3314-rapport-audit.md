# ID-3314 : rapport d'audit de la suite de tests OCR

Date : 2026-11-24. Base : `develop` @ 659781b (merge PR #43). Environnement : PHP 8.5.4, Pest 3, poppler-utils.

## 1. Inventaire (avant)

85 tests (lignes de datasets comprises) : 76 réussis, 0 échec, 9 skipped, 397 assertions, ~2,5 s.

| Fichier | Tests | Skipped | Zone couverte |
|---|---|---|---|
| DocumentNormalizationServiceTest | 22 | 0 | Normalisation, MSA (contexte, préfixes, sections, doublons), titre de séjour/MRZ |
| OpenAiDocumentAnalyzerTest | 16 | 0 | Analyse structurée, parseur texte MSA, fusion texte/vision |
| DocumentExtractorTest | 9 | 0 | Contrats d'extraction (KBIS, CIN, acte, MSA) |
| DocumentInputDetectorTest | 6 | 0 | Détection du type d'entrée (utilise des fixtures binaires) |
| MsaProblematicLotRegressionTest | 6 | 0 | Régressions lots MSA 584/715/763/838/897/1204 |
| OpenAiClientTest | 6 | 0 | Client LLM |
| DocumentProcessorOpenAiTest | 3 | 0 | Routage MSA texte/image |
| MrzProcessorTest | 3 | 0 | MRZ |
| ProcessedDocumentResultTest, VisionDocumentTranscriberTest | 2+2 | 0 | Résultat, transcription |
| OllamaClientTest | 1 | 0 | Client Ollama |
| Cin / Kbis / ActePropriete / TitreDeSejour FixtureProcessingTest | 3+3+2+1 | 9 | Tests manuels sur pièces réelles via LLM |

Tests liés MSA (filtre « MSA ») : 40 sur 85. Pas de classification en unitaires/intégration dans le dépôt : tout est dans `tests/Unit`.

## 2. Échecs historiques

Aucun test rouge sur `develop`. Les 9 skips sont des tests manuels (LLM + pièces réelles), non déterministes par construction. Anomalie trouvée : `ActeProprieteFixtureProcessingTest` avait `if (true)` : il était skippé en dur et ne pouvait jamais s'exécuter, même avec `RUN_MANUAL_OCR_TESTS=1`. Corrigé (même garde que les autres). Aucun test supprimé ni désactivé.

## 3. Couverture MSA (R3)

| Cas | Statut |
|---|---|
| Mono / multi-départements, changement commune/département | Couvert (Normalization, lots 715/763, nouveau test dept) |
| Propagation du contexte cadastral | Couvert |
| Sections simples / complexes (WT, 2 lettres) | Couvert |
| Préfixe / com_abs, absence de préfixe, préfixe dérivé du plan | Couvert (nombreux) |
| Doublons | Couvert (Normalization + nouveau test parser) |
| Tableaux multi-pages | **Ajouté** (parser texte, saut de page) |
| Pages sans parcelle, texte vide, bruit | **Ajouté** |
| Lignes ambiguës | **Ajouté** (parser texte) |
| Contexte absent | **Ajouté** |
| PDF partiellement lisible, fallback vision, fichiers non analysables | Partiel : fusion texte/vision testée via mocks ; aucun test bout en bout sur PDF dégradé |
| Payloads incomplets / erreurs LLM | Non couvert, à traiter dans un ticket dédié |

## 4. Couverture de lignes (mesurée, pcov)

Total 67,7 %. Faibles : `DocumentClassifier` 1,9 %, `PdfToImageConverter` 0 %, `Models/DocumentProcessing` 0 %, `Commands/*` 0 %, `OllamaClient` 33 %, `OpenAiDocumentAnalyzer` 62 %, `DocumentProcessor` 64 %, `DocumentNormalizationService` 67 %. Le pourcentage de lignes n'est pas la couverture des scénarios métier (section 3).

## 5. Fixtures (R4) : point bloquant à arbitrer

Le dépôt est **public** et versionne 9 pièces binaires : `cin_Thierry Gaurenne.pdf`, `cin_WE.pdf`, `cin.webp`, `cnie.jpg`, `ges_kbis.pdf`, `conibi.pdf`, `infonet.pdf`, `acte.jpg`, `titre_de_propriete.pdf` (88 pages, 7 Mo).
- Rien dans le dépôt n'établit qu'elles soient synthétiques ou anonymisées. Les noms de fichiers évoquent des personnes ou sociétés réelles ; les CIN en PDF sont des scans sans couche texte.
- Je n'ai pas modifié ni supprimé ces pièces : décision de validation requise. Si elles sont réelles, il faut les retirer et purger l'historique Git (ou rendre le dépôt privé en urgence), puis les remplacer par des spécimens synthétiques.
- Garde-fou ajouté : `VersionedFixturesGuardTest` échoue si une nouvelle pièce est ajoutée sans validation.
- Aucun `.env` ni lot réel (`/lot*.txt`) n'est versionné (déjà dans `.gitignore`).

## 6. Après

94 tests : 85 réussis (+9), 0 échec, 9 skipped (manuels), 406 assertions, ~3,4 s.

| Ajouté | Détail |
|---|---|
| `MsaTextParserEdgeCasesTest` | 8 tests (4 entrées inexploitables, multi-département, multi-pages, doublons, ligne ambiguë) |
| `VersionedFixturesGuardTest` | 1 test |
| Corrigé | `ActeProprieteFixtureProcessingTest` : skip en dur |
| Supprimé | 0 |

## 7. CI (R7, R8)

- Avant : workflow sur PR (toutes branches) et push `main`/`master` ; pas de push `develop` (branche par défaut), pas de lint, pas de concurrence, pas de moyen d'exécuter l'étendu.
- Après : PR et push sur `develop`/`main`/`master`, lint, `concurrency`, permissions minimales, job `Pest (blocking)`, job `Pest extended` (couverture, hebdo ou manuel, non bloquant).
- **Non vérifié** : le caractère réellement bloquant (required status check). Il dépend des réglages du dépôt TechGES/ocr (admin), inaccessibles avec mon compte. Action à faire : ajouter `Pest (blocking)` aux checks requis de `develop` et `main`.
- `composer.lock` est désynchronisé de `composer.json` (avertissement à chaque install) : à régénérer par l'équipe (`composer update --lock`), non fait pour ne pas toucher aux dépendances.

## 8. Tickets complémentaires proposés

1. Remplacer les fixtures binaires par des spécimens synthétiques ; purge d'historique si pièces réelles.
2. Tests du `DocumentClassifier` (1,9 %) et de `PdfToImageConverter`.
3. Tests de payloads LLM incomplets / erreurs / timeouts.
4. Panel MSA bout en bout (PDF synthétiques dégradés) pour le job étendu.
5. Régénérer `composer.lock` et passer la CI sur la version PHP cible de la production.

## 9. Limites

Tests exécutés en PHP 8.5.4 (CI : 8.4). Les 9 tests manuels n'ont pas été exécutés (pas de clé LLM, pas de pièces réelles). Les nouveaux tests sont des tests de caractérisation du comportement actuel.
