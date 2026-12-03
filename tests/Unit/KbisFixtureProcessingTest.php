<?php

declare(strict_types=1);

use Ges\Ocr\DocumentProcessor;
use Ges\Ocr\Models\DocumentProcessing;

it('processes KBIS fixtures with stable expected values', function (
    string $relativePath,
    string $expectedInputType,
    string $expectedCompanyName,
    string $expectedRegistrationNumber,
    string $expectedSirene,
    string $expectedRegistrationDate,
    string $expectedRegistryCity,
    string $expectedPostalCode,
    string $expectedCity,
    array $expectedRepresentativeNames
) {
    if (env('RUN_MANUAL_OCR_TESTS') !== '1') {
        $this->markTestSkipped('Manual OCR fixture test. Set RUN_MANUAL_OCR_TESTS=1 to run it.');
    }

    $path = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.$relativePath;
    $mimeType = mime_content_type($path) ?: 'application/octet-stream';

    $result = app(DocumentProcessor::class)->processFile($path, $mimeType, basename($path));
    $normalized = $result->normalizedJson;
    $representativeNames = array_values(array_filter(array_map(
        static fn (array $representative): string => $representative['company_name'] !== ''
            ? $representative['company_name']
            : trim($representative['first_name'].' '.$representative['last_name']),
        $normalized['legal_representatives'] ?? []
    )));

    expect($result->status)->toBe(DocumentProcessing::STATUS_DONE)
        ->and($result->inputType)->toBe($expectedInputType)
        ->and($result->documentType)->toBe(DocumentProcessing::BUSINESS_TYPE_KBIS)
        ->and($normalized)->toMatchArray([
            'document_type' => DocumentProcessing::BUSINESS_TYPE_KBIS,
            'company_name' => $expectedCompanyName,
            'registration_number' => $expectedRegistrationNumber,
            'sirene' => $expectedSirene,
            'registration_date' => $expectedRegistrationDate,
            'registry_city' => $expectedRegistryCity,
            'postal_code' => $expectedPostalCode,
            'city' => $expectedCity,
        ])
        ->and($representativeNames)->toEqualCanonicalizing($expectedRepresentativeNames);
})->with([
    'kbis text pdf a' => [
        'relativePath' => 'tests/Fixtures/documents/kbis/kbis_text_synthetic_a.pdf',
        'expectedInputType' => DocumentProcessing::INPUT_TYPE_PDF_TEXT,
        'expectedCompanyName' => 'SOCIETE EXEMPLE SPECIMEN',
        'expectedRegistrationNumber' => '000 000 018 R.C.S. Paris',
        'expectedSirene' => '000000018',
        'expectedRegistrationDate' => '2000-01-01',
        'expectedRegistryCity' => 'Paris',
        'expectedPostalCode' => '75001',
        'expectedCity' => 'Paris',
        'expectedRepresentativeNames' => ['Alex SPECIMEN', 'CABINET EXEMPLE AUDIT'],
    ],
    'kbis text pdf b' => [
        'relativePath' => 'tests/Fixtures/documents/kbis/kbis_text_synthetic_b.pdf',
        'expectedInputType' => DocumentProcessing::INPUT_TYPE_PDF_TEXT,
        'expectedCompanyName' => 'ENERGIE FICTIVE SERVICE',
        'expectedRegistrationNumber' => '000 000 026 R.C.S. Lyon',
        'expectedSirene' => '000000026',
        'expectedRegistrationDate' => '2010-02-03',
        'expectedRegistryCity' => 'Lyon',
        'expectedPostalCode' => '69001',
        'expectedCity' => 'Lyon',
        'expectedRepresentativeNames' => ['HOLDING FICTIVE', 'Jean EXEMPLE'],
    ],
    'kbis scan pdf' => [
        'relativePath' => 'tests/Fixtures/documents/kbis/kbis_scan_synthetic.pdf',
        'expectedInputType' => DocumentProcessing::INPUT_TYPE_PDF_SCAN,
        'expectedCompanyName' => 'ATELIER FICTIF',
        'expectedRegistrationNumber' => '000 000 034 R.C.S. Paris',
        'expectedSirene' => '000000034',
        'expectedRegistrationDate' => '2015-01-02',
        'expectedRegistryCity' => 'Paris',
        'expectedPostalCode' => '75008',
        'expectedCity' => 'Paris',
        'expectedRepresentativeNames' => ['ALEX TEST'],
    ],
]);
