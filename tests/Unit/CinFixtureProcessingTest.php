<?php

declare(strict_types=1);

use Ges\Ocr\DocumentProcessor;
use Ges\Ocr\Models\DocumentProcessing;

it('processes CIN fixtures with stable expected values', function (
    string $relativePath,
    string $expectedFirstName,
    string $expectedLastName,
    string $expectedDocumentNumber,
    string $expectedDateOfBirth,
    string $expectedPostalCode,
    string $expectedCity
) {
    if (env('RUN_MANUAL_OCR_TESTS') !== '1') {
        $this->markTestSkipped('Manual OCR fixture test. Set RUN_MANUAL_OCR_TESTS=1 to run it.');
    }

    $path = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.$relativePath;
    $mimeType = mime_content_type($path) ?: 'application/octet-stream';

    $result = app(DocumentProcessor::class)->processFile($path, $mimeType, basename($path));

    expect($result->status)->toBe(DocumentProcessing::STATUS_DONE)
        ->and($result->documentType)->toBe(DocumentProcessing::BUSINESS_TYPE_CIN)
        ->and($result->normalizedJson)->toMatchArray([
            'document_type' => DocumentProcessing::BUSINESS_TYPE_CIN,
            'first_name' => $expectedFirstName,
            'last_name' => $expectedLastName,
            'document_number' => $expectedDocumentNumber,
            'date_of_birth' => $expectedDateOfBirth,
            'postal_code' => $expectedPostalCode,
            'city' => $expectedCity,
        ]);
})->with([
    'cin webp' => [
        'relativePath' => 'tests/Fixtures/documents/cin/cin_synthetic.webp',
        'expectedFirstName' => 'Camille-Alix, Marie',
        'expectedLastName' => 'EXEMPLE',
        'expectedDocumentNumber' => 'TEST00001',
        'expectedDateOfBirth' => '1990-01-01',
        'expectedPostalCode' => '',
        'expectedCity' => '',
    ],
    'cnie image' => [
        'relativePath' => 'tests/Fixtures/documents/cin/cnie_synthetic.jpg',
        'expectedFirstName' => 'Dominique-Sacha, Jean',
        'expectedLastName' => 'EXEMPLE',
        'expectedDocumentNumber' => 'TEST00002',
        'expectedDateOfBirth' => '1985-02-03',
        'expectedPostalCode' => '33000',
        'expectedCity' => 'Bordeaux',
    ],
    'cin scan pdf' => [
        'relativePath' => 'tests/Fixtures/documents/cin/cin_scan_synthetic.pdf',
        'expectedFirstName' => 'Claude Test',
        'expectedLastName' => 'SPECIMEN',
        'expectedDocumentNumber' => 'TEST00003',
        'expectedDateOfBirth' => '1970-05-06',
        'expectedPostalCode' => '31000',
        'expectedCity' => 'TOULOUSE',
    ],
]);
