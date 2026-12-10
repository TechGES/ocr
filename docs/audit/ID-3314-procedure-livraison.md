# ID-3314 : procédure d'application, de validation et de livraison

Le travail est prêt à être intégré sans reprise d'investigation. Tout est local ; rien n'a été poussé.

## 1. Contenu à livrer
Quatre patches, à appliquer dans l'ordre sur `659781b` (tip de `develop` au 2026-11-24) :

1. `0001` audit, cas limites MSA, CI
2. `0002` garde-fou par manifeste, déclencheur PR sans restriction, docs
3. `0003` fixtures synthétiques, garde-fou sur références, hash du lock
4. `0004` contrôle des références robuste (espaces, accents), tests négatifs, documentation consolidée

## 2. Application
```bash
git fetch origin
git switch -c test/ID-3314-ocr-test-suite-audit origin/develop
git rev-parse --short HEAD     # attendu : 659781b ; sinon, voir « develop a avancé »
git am 0001-*.patch 0002-*.patch 0003-*.patch 0004-*.patch
git log --oneline -4           # 4 commits ID-3314
```
En cas de conflit : `git am --abort`, rebaser (voir ci-dessous), ne jamais résoudre en supprimant un test.

**Si `develop` a avancé** : appliquer quand même ; les conflits attendus sont limités à `composer.lock` (re-générer le hash seul : `composer update --lock`, puis annuler tout changement hors `content-hash` avec `git diff composer.lock`), `docs/TESTING.md` et `.github/workflows/tests.yml`.

## 3. Validation locale (avant toute PR)
```bash
composer install --no-interaction
composer validate --strict
composer lint
composer test                 # attendu : 95 réussis, 9 skipped, 0 échec
composer test:msa             # attendu : 48 tests
vendor/bin/pest --order-by=random
python3 tests/Support/generate_synthetic_fixtures.py && git status --short tests/Fixtures   # attendu : aucun changement (déterministe)
python3 tests/Support/update_fixtures_manifest.py && git diff --stat tests/Fixtures/manifest.json   # attendu : vide
```
Contrôles à faire à l'œil : `git diff origin/develop -- composer.lock` (une seule ligne, `content-hash`) ; `git diff --stat origin/develop -- 'tests/Fixtures/documents/**'` : uniquement des fichiers `*_synthetic*` ajoutés, aucune pièce d'origine modifiée.

Attendu en PHP 8.4 (version CI). Le nombre exact de tests peut varier si `develop` a ajouté des tests.

## 4. Livraison (après arbitrage du responsable technique)
1. Choisir le mode : fork, droit Write sur la branche, ou application des patches par quelqu'un qui a l'accès.
2. Pousser la branche `test/ID-3314-ocr-test-suite-audit` (jamais sur `develop` ni `main`, jamais en force).
3. Ouvrir la PR vers `develop`. Description : problème (suite non auditée, fixtures non établies synthétiques, CI partielle), changements (cas limites MSA, fixtures synthétiques, garde-fou, CI, lock hash), vérifications (section 3), points à arbitrer (section 5).
4. Attendre la première exécution de `Pest (blocking)` sur GitHub : **elle doit être verte** ; c'est le seul point de la validation jamais observé hors poste local.
5. Un admin déclare `Pest (blocking)` required status check sur `develop` et `main` (Settings > Branches ou Rulesets). Vérifier en ouvrant une PR de test volontairement rouge.
6. Relecture humaine obligatoire du statut des pièces du manifeste avant merge.
7. Créer les tickets de la section « Tickets complémentaires » du rapport d'audit.

## 5. Hors de cette livraison (arbitrages séparés)
- Sort des 9 pièces d'origine (`unverified`/`legacy`) : `git rm` + ajustement des 9 entrées du manifeste ; exposition publique et purge d'historique à part.
- Règle de doublons MSA à 5 lignes ou plus.
- Mise à jour des dépendances (53 avis).

## 6. Retour arrière
La PR n'ajoute que des tests, de la documentation, des fixtures synthétiques, le workflow et le hash du lock : `git revert` des 4 commits restaure l'état précédent sans effet sur le code de production (`src/` n'est pas modifié).

## 7. Suivi de livraison (réalisé)
Branche poussée via PR #44, vérification de `Pest (blocking)` verte sur GitHub, release `develop` vers `main` (PR #46), back-merge (PR #47). Reste : release 0.4.2 (bump, PR de release, tag `0.4.2` sans préfixe `v`, GitHub Release).
