# ID-3314 : rapport d'audit consolidé de la suite de tests OCR (V1 à V4)

Base : `develop` @ 659781b (merge PR #43). Branche locale `test/ID-3314-ocr-test-suite-audit`, 4 commits (V1 66558c8, V2 ab0474f, V3 764a11f, V4 ce commit). Rien n'a été poussé. Aucune purge d'historique, aucune règle métier OCR modifiée.

## 1. Résumé de l'état final (V4)

| Mesure | Avant (`develop`) | V1 | V2 | V3 | V4 (final) |
|---|---|---|---|---|---|
| Tests | 85 | 94 | 95 | 97 | 104 |
| Réussis | 76 | 85 | 86 | 88 | 95 |
| Skipped (manuels, LLM) | 9 | 9 | 9 | 9 | 9 |
| Échecs / supprimés | 0 / 0 | 0 / 0 | 0 / 0 | 0 / 0 | 0 / 0 |
| Assertions | 397 | 406 | 425 | 463 | 453 (voir note) |

Note : les assertions baissent de V3 à V4 car le contrôle des références est désormais découpé en fonctions pures testées séparément (moins d'assertions dans la boucle de scan, plus de tests). Aucune vérification n'a été retirée.

Exécutions V4 : PHP 8.5.4 et PHP 8.4.23 (version de la CI), ordre normal et aléatoire, `composer test:msa` (48 tests), `composer lint`, `composer validate --strict` : tout passe. Le binaire 8.4 est un build statique sans `ext-intl` ; la CI (`setup-php`) l'inclut.

## 2. Historique par version

### V1 (66558c8) : audit, cas limites MSA, CI
- Baseline : 85 tests, 76 réussis, 9 skipped, 0 rouge. Les 9 skips sont des tests manuels (LLM + pièces).
- Anomalie corrigée : `ActeProprieteFixtureProcessingTest` avait `if (true)` (skip en dur).
- Ajout de `MsaTextParserEdgeCasesTest` (8 tests : texte vide, page sans parcelle, multi-départements, multi-pages, doublons, ligne ambiguë) et d'un premier garde-fou fixtures.
- CI : push `develop`, lint, concurrence, permissions minimales, job étendu de couverture. Couverture de lignes mesurée (pcov, PHP 8.5) : 67,7 % ; `DocumentClassifier` 1,9 %, `PdfToImageConverter` 0 %.

### V2 (ab0474f) : approfondissement (7 points)
1. **Doublons MSA** : le parseur conserve les lignes identiques (raison : subdivisions de culture non stockées, cf. prompt `DocumentExtractor`). La normalisation fusionne à partir de 5 lignes (6 identiques donnent 1, 3 identiques donnent 3). Seuil issu d'ID-3098, sans justification écrite. Non figé : arbitrage métier. Le test ne couvre que le parseur.
2. **PHP 8.4** : suite identique sur installation propre.
3. **composer.lock** : décalage dû au commit `b31be1f` (retrait du champ `version`), antérieur à ce ticket, sans dérive de versions. `composer audit` : 53 avis sur 12 paquets (1 critique, 15 élevés), non traités ici.
4. **Fixtures** : 6 pièces d'origine sur 9 étaient lues par la suite bloquante ; aucune établie comme synthétique.
5. **Garde-fou** : passage à un manifeste `tests/Fixtures/manifest.json` (SHA-256 + statut).
6. **Branches PR** : restriction du déclencheur retirée (régression : PR empilées non testées).
7. **Unitaire / intégration** : classement par fichier (voir `docs/TESTING.md`).

### V3 (764a11f) : fixtures synthétiques, lock, garde-fou
- 9 pièces fictives générées par `tests/Support/generate_synthetic_fixtures.py` (déterministe, filigrane « SPÉCIMEN - DONNÉES FICTIVES », noms EXEMPLE/SPECIMEN, numéros TEST0000x, SIREN 000 000 0xx). Même type technique que les originaux (image, PDF texte, PDF scan).
- Tests adaptés (chemins, attendus des 4 tests manuels), aucun test supprimé ni assoupli.
- Garde-fou : toute pièce référencée par un test doit être `synthetic` ou `anonymised`.
- `composer.lock` : seul le `content-hash` change (`composer update --lock` modifiait aussi 3 lignes de métadonnées, annulées). 0 version modifiée.

### V4 (ce commit) : durcissement du contrôle des références
- **Défaut V3** : l'expression régulière n'acceptait que `[A-Za-z0-9_./-]` et une extension connue. Un chemin avec espace ou accent (ex. `cin_Thierry Gaurenne.pdf`) était tronqué ou ignoré, donc une pièce `unverified` pouvait être référencée sans échec. Vérifié : l'ancien motif appliqué à `Fixtures/documents/cin/cin_Thierry Gaurenne.pdf` ne renvoie aucune référence.
- **Correction** : extraction `extractFixtureReferences()` (tout ce qui suit `Fixtures/documents/` jusqu'au guillemet fermant, simple, double ou backtick ; espaces et accents inclus ; extension quelconque), normalisation Unicode NFC (`normalizeFixturePath()`, protège contre NFD/NFC), références de répertoire (chemin terminé par `/`) vérifiées sur toutes les pièces qu'il contient, et logique de décision isolée dans `fixtureReferenceViolations()`.
- **Tests négatifs** (7, bloc `fixture reference check (negative tests)`) : extraction avec espaces, accents et guillemets doubles ; rejet d'une pièce `unverified` avec espace ; rejet avec accents ; équivalence NFD/NFC ; rejet d'une référence absente du manifeste ; rejet d'un répertoire contenant une pièce `unverified` ; acceptation de `synthetic` et `anonymised`.
- **Test de mutation manuel** : ajout temporaire de `'tests/Fixtures/documents/cin/cin_Thierry Gaurenne.pdf'` dans un fichier de test : la suite échoue avec `documents/cin/cin_Thierry Gaurenne.pdf: status unverified is not synthetic/anonymised`. Modification annulée.
- **Documentation** : `docs/TESTING.md` harmonisé (plus de contradiction ancienne/nouvelle fixture), nouvelle procédure `docs/audit/ID-3314-procedure-livraison.md`.

## 3. Limites connues du garde-fou
- Le statut est **déclaratif** : il prouve la traçabilité, pas l'anonymisation. Seule une relecture humaine l'établit.
- Les références **construites dynamiquement** (concaténation, variable, `glob()`) ne sont pas détectées.
- Seuls les fichiers `.php` de `tests/` sont scannés (pas les `.py`, ni `src/`).
- Le fichier `VersionedFixturesGuardTest.php` est exclu du scan (il contient des exemples négatifs).
- Sans `ext-intl`, la normalisation NFC est ignorée (cas macOS NFD uniquement).
- Le contenu des pièces et des prompts n'est pas analysé (PII, secrets) : à confier à un scan CI dédié.

## 4. Critères du ticket

**Validés**
- Inventaire des tests, échecs historiques analysés, aucun test supprimé.
- Scénarios critiques identifiés ; cas limites MSA du parseur couverts.
- Baseline reproductible (PHP 8.4.23 et 8.5.4).
- Suite bloquante et job étendu sans pièce non établie comme synthétique (contrôle automatique, testé en négatif avec espaces et accents).
- `composer.lock` cohérent (hash seul), rapport d'audit, documentation.

**Partiellement validés**
- Fixtures documentées : 9 synthétiques + 9 d'origine `unverified`/`legacy`, non référencées mais toujours dans le dépôt.
- Déclenchement sur PR : workflow écrit, jamais exécuté sur GitHub.
- Cas limites : normalisation à 5 lignes ou plus non couverte (règle à arbitrer) ; PDF dégradés non couverts.
- Tests lourds : le job étendu ne fait que la couverture ; pas de panel synthétique.
- Tests manuels : attendus synthétiques écrits d'après le contenu généré, jamais rejoués avec un vrai LLM.
- Couverture : mesurée en V1 (67,7 %), non remesurée en PHP 8.4 (aucun driver).

**Restent à traiter (hors résolution technique)**
- Exposition publique des 9 pièces d'origine (retrait du tip, dépôt privé, purge d'historique) : arbitrage du responsable technique, séparé.
- Blocage effectif du merge : déclarer `Pest (blocking)` comme required status check sur `develop` et `main` (admin GitHub).
- Livraison de la PR (accès) et première exécution CI verte sur GitHub.
- Données d'allure réelle hors périmètre : noms en exemple dans les prompts de `src/`, MRZ de `MrzProcessorTest` et `DocumentNormalizationServiceTest`.
- Règle de doublons MSA à 5 lignes ou plus.
- 53 avis de sécurité `composer audit`.

## 5. Tickets complémentaires à créer
1. **Retrait et exposition des 9 pièces d'origine** : `git rm`, ajustement du manifeste, décision dépôt privé / purge d'historique.
2. **Règle de doublons MSA ≥ 5 lignes** : arbitrage métier, puis test de normalisation.
3. **Mise à jour des dépendances** : traiter les 53 avis, ajouter `composer audit` en CI.
4. **Scan PII et secrets en CI** (contenu des pièces, prompts, MRZ de tests) et CODEOWNERS sur `tests/Fixtures/`.
5. **Test de bout en bout déterministe** : fichier MSA synthétique, `processFile`, LLM stubbé ; PDF dégradés.
6. **Couverture** : `DocumentClassifier` (1,9 %), `PdfToImageConverter` (0 %), payloads LLM incomplets, erreurs et timeouts.
7. **Rejeu des 4 tests manuels** avec un vrai LLM sur les pièces synthétiques.
8. **Required status check** `Pest (blocking)` (réglage admin, pas de code).
9. **Garde-fou v2** : détection des références dynamiques et des `.py`.

## 6. Historique de livraison (post-audit)
- PR #44 (8d180bd) : audit et durcissement de la suite de tests, mergée sur `develop` en squash (écart à la convention merge commit, constaté et signalé).
- PR #45 (ed443ca) : README, mergée sur `develop`.
- PR #46 (75164d8) : `develop` vers `main`, merge commit. CI `Tests` verte sur `main`.
- PR #47 (696397d) : back-merge `main` vers `develop`, merge commit, CI verte.
- Bump de version 0.4.2 (`src/Support/OcrVersion.php` + test), puis PR de release `develop` vers `main`, tag `0.4.2` et GitHub Release : en attente de validation du responsable.
