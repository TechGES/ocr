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
    $testsRoot = dirname(__DIR__);
    $referenced = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsRoot, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
            continue;
        }

        preg_match_all('#Fixtures/(documents/[A-Za-z0-9_./-]+\.(?:pdf|jpe?g|png|webp))#', (string) file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $relative) {
            $referenced[$relative][] = $file->getFilename();
        }
    }

    expect($referenced)->not->toBeEmpty();

    foreach ($referenced as $relative => $users) {
        expect($manifest)->toHaveKey($relative);
        expect($manifest[$relative]['status'])->toBeIn(['synthetic', 'anonymised'], "Fixture {$relative} used by ".implode(', ', array_unique($users)).' is not established as synthetic/anonymised');
    }
});

it('keeps legacy unverified fixtures out of every test', function (): void {
    $legacyUsed = array_filter(
        fixturesManifest(),
        static fn (array $entry): bool => $entry['status'] === 'unverified' && ($entry['blocking_suite'] ?? false) === true
    );

    expect(array_keys($legacyUsed))->toBe([]);
});
