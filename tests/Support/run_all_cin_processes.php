<?php

$files = [
    'tests/Fixtures/documents/cin/cin_synthetic.webp',
    'tests/Fixtures/documents/cin/cnie_synthetic.jpg',
    'tests/Fixtures/documents/cin/cin_scan_synthetic.pdf',
    'tests/Fixtures/documents/cin/titre_sejour_synthetic.pdf',
];

foreach ($files as $path) {
    $result = app('Ges\\Ocr\\DocumentProcessor')->processFile(
        $path,
        mime_content_type($path) ?: 'application/octet-stream',
        basename($path)
    );

    echo '=== '.basename($path)." ===\n";
    echo json_encode(
        get_object_vars($result),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    )."\n\n";
}
