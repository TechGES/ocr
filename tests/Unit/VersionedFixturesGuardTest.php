<?php

declare(strict_types=1);

/*
 * ID-3314 : garde-fou sur les fixtures versionnées.
 *
 * Toute nouvelle pièce dans tests/Fixtures doit être explicitement
 * déclarée ici, ce qui force une relecture « synthétique / anonymisée »
 * en PR. La liste ci-dessous correspond à l'existant au 2026-11-24 ;
 * son statut (synthétique ou non) reste À VALIDER, voir docs/TESTING.md.
 */
it('only versions allowlisted fixture files', function (): void {
    $root = dirname(__DIR__).'/Fixtures';
    $found = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $found[] = str_replace($root.'/', '', $file->getPathname());
        }
    }

    sort($found);

    $allowlist = [
        'documents/acte_propriete/acte.jpg',
        'documents/acte_propriete/titre_de_propriete.pdf',
        'documents/cin/cin.webp',
        'documents/cin/cin_Thierry Gaurenne.pdf',
        'documents/cin/cin_WE.pdf',
        'documents/cin/cnie.jpg',
        'documents/kbis/conibi.pdf',
        'documents/kbis/ges_kbis.pdf',
        'documents/kbis/infonet.pdf',
    ];

    expect(array_values(array_diff($found, $allowlist)))
        ->toBe([], 'New fixture(s) must be synthetic/anonymised and added to the allowlist.');
});
