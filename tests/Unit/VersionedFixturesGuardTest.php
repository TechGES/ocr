<?php

declare(strict_types=1);

/*
 * ID-3314 : garde-fou sur les fixtures versionnées.
 *
 * - tests/Fixtures/manifest.json liste chaque pièce avec son SHA-256 et son
 *   statut (synthetic | anonymised | unverified).
 * - Une pièce ajoutée, retirée ou modifiée sans mise à jour du manifeste
 *   fait échouer la suite : la relecture « synthétique / anonymisée » est
 *   donc forcée en PR.
 * - Aucun fichier de type lot/OCR-*, .env, storage ne doit exister dans le dépôt.
 *
 * Limites : le garde-fou prouve la traçabilité, pas l'anonymisation. Un statut
 * est déclaratif ; seule une relecture humaine peut l'établir.
 */
function fixturesRoot(): string
{
    return dirname(__DIR__).'/Fixtures';
}

/**
 * Extrait les chemins de pièces référencés dans un source PHP.
 *
 * Tout ce qui suit `Fixtures/documents/` jusqu'au guillemet fermant est pris :
 * espaces, accents et extensions quelconques inclus (ID-3314, V4). Un chemin
 * terminé par `/` désigne un répertoire.
 * Limite : une référence construite dynamiquement (concaténation, glob, variable)
 * n'est pas détectée.
 *
 * @return list<string> chemins relatifs à tests/Fixtures, normalisés NFC
 */
function extractFixtureReferences(string $source): array
{
    preg_match_all('#Fixtures/(documents/[^\'"`\r\n]+)#u', $source, $matches);

    return array_values(array_unique(array_map('normalizeFixturePath', $matches[1])));
}

function normalizeFixturePath(string $path): string
{
    $path = trim($path);

    return class_exists(Normalizer::class) ? (string) Normalizer::normalize($path, Normalizer::FORM_C) : $path;
}

/**
 * @param array<string, array{status: string}> $manifest
 * @param list<string> $references
 *
 * @return list<string> violations (vide = conforme)
 */
function fixtureReferenceViolations(array $manifest, array $references): array
{
    $normalized = [];

    foreach ($manifest as $path => $entry) {
        $normalized[normalizeFixturePath((string) $path)] = $entry['status'];
    }

    $violations = [];

    foreach ($references as $reference) {
        $targets = str_ends_with($reference, '/')
            ? array_filter(array_keys($normalized), static fn (string $p): bool => str_starts_with($p, $reference))
            : (array_key_exists($reference, $normalized) ? [$reference] : []);

        if ($targets === []) {
            $violations[] = "{$reference}: not declared in manifest";

            continue;
        }

        foreach ($targets as $target) {
            if (! in_array($normalized[$target], ['synthetic', 'anonymised'], true)) {
                $violations[] = "{$target}: status {$normalized[$target]} is not synthetic/anonymised";
            }
        }
    }

    return $violations;
}

function fixturesManifest(): array
{
    return json_decode((string) file_get_contents(fixturesRoot().'/manifest.json'), true, 512, JSON_THROW_ON_ERROR)['files'];
}

it('only versions fixtures declared in the manifest with an unchanged hash', function (): void {
    $root = fixturesRoot();
    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = str_replace($root.'/', '', $file->getPathname());

        if ($file->isFile() && $relative !== 'manifest.json') {
            $found[$relative] = hash_file('sha256', $file->getPathname());
        }
    }

    $manifest = fixturesManifest();

    expect(array_keys($found))->toEqualCanonicalizing(array_keys($manifest));

    foreach ($manifest as $path => $entry) {
        expect($found[$path])->toBe($entry['sha256'], "Fixture changed without manifest update: {$path}");
        expect($entry['status'])->toBeIn(['synthetic', 'anonymised', 'unverified']);
    }
});

it('does not version confidential local audit files', function (): void {
    $root = dirname(__DIR__, 2);
    $tracked = array_filter(explode("\n", (string) shell_exec('git -C '.escapeshellarg($root).' ls-files 2>/dev/null')));

    if ($tracked === []) {
        $this->markTestSkipped('Not a git checkout.');
    }

    $forbidden = array_filter($tracked, static fn (string $f): bool => (bool) preg_match(
        '#(^|/)(\.env(\..*)?|lot[^/]*\.txt|OCR-[0-9][^/]*/|storage/|test_ocr\.php)#',
        $f
    ));

    expect(array_values($forbidden))->toBe([]);
});

it('only references synthetic or anonymised fixtures from the test suite', function (): void {
    $manifest = fixturesManifest();
    $referenced = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS)) as $file) {
        // Ce fichier contient des exemples (négatifs) de chemins : il est exclu du scan.
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php') || $file->getFilename() === basename(__FILE__)) {
            continue;
        }

        foreach (extractFixtureReferences((string) file_get_contents($file->getPathname())) as $relative) {
            $referenced[] = $relative;
        }
    }

    expect($referenced)->not->toBeEmpty();
    expect(fixtureReferenceViolations($manifest, array_values(array_unique($referenced))))->toBe([]);
});

describe('fixture reference check (negative tests)', function (): void {
    $manifest = [
        'documents/cin/ok_synthetic.pdf' => ['status' => 'synthetic'],
        'documents/cin/avec espace.pdf' => ['status' => 'unverified'],
        'documents/cin/cin_Thérèse Müller.pdf' => ['status' => 'unverified'],
        'documents/cin/Zoé anonymisée.pdf' => ['status' => 'anonymised'],
    ];

    it('extracts paths containing spaces, accents and double quotes', function (): void {
        $src = <<<'PHP'
            $a = 'tests/Fixtures/documents/cin/avec espace.pdf';
            $b = "tests/Fixtures/documents/cin/cin_Thérèse Müller.pdf";
            $c = dirname(__DIR__).'/Fixtures/documents/cin/Zoé anonymisée.pdf';
            PHP;

        expect(extractFixtureReferences($src))->toBe([
            'documents/cin/avec espace.pdf',
            'documents/cin/cin_Thérèse Müller.pdf',
            'documents/cin/Zoé anonymisée.pdf',
        ]);
    });

    it('rejects an unverified fixture whose path contains a space', function () use ($manifest): void {
        expect(fixtureReferenceViolations($manifest, ['documents/cin/avec espace.pdf']))
            ->toBe(['documents/cin/avec espace.pdf: status unverified is not synthetic/anonymised']);
    });

    it('rejects an unverified fixture whose path contains accents', function () use ($manifest): void {
        expect(fixtureReferenceViolations($manifest, ['documents/cin/cin_Thérèse Müller.pdf']))->toHaveCount(1);
    });

    it('accepts accents in NFD and NFC forms alike', function () use ($manifest): void {
        if (! class_exists(Normalizer::class)) {
            $this->markTestSkipped('ext-intl missing.');
        }

        $nfd = Normalizer::normalize('documents/cin/Zoé anonymisée.pdf', Normalizer::FORM_D);

        expect(fixtureReferenceViolations($manifest, [normalizeFixturePath($nfd)]))->toBe([]);
    });

    it('rejects a reference missing from the manifest', function () use ($manifest): void {
        expect(fixtureReferenceViolations($manifest, ['documents/cin/inconnu é.pdf']))
            ->toBe(['documents/cin/inconnu é.pdf: not declared in manifest']);
    });

    it('rejects a directory reference containing an unverified fixture', function () use ($manifest): void {
        expect(fixtureReferenceViolations($manifest, ['documents/cin/']))->toHaveCount(2);
    });

    it('accepts synthetic and anonymised fixtures', function () use ($manifest): void {
        expect(fixtureReferenceViolations($manifest, ['documents/cin/ok_synthetic.pdf', 'documents/cin/Zoé anonymisée.pdf']))->toBe([]);
    });
});

it('keeps legacy unverified fixtures out of every test', function (): void {
    $legacyUsed = array_filter(
        fixturesManifest(),
        static fn (array $entry): bool => $entry['status'] === 'unverified' && ($entry['blocking_suite'] ?? false) === true
    );

    expect(array_keys($legacyUsed))->toBe([]);
});
