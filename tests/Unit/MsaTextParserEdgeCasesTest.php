<?php

declare(strict_types=1);

use Ges\Ocr\Contracts\LlmClient;
use Ges\Ocr\DocumentSchemaFactory;
use Ges\Ocr\OpenAiDocumentAnalyzer;

/*
 * ID-3314 : cas limites du parseur texte MSA.
 *
 * Tests de caractérisation du comportement actuel, sur textes
 * entièrement synthétiques (aucun document réel, aucun appel réseau).
 * Ils protègent les entrées vides / sans parcelle, le multi-départements,
 * les tableaux multi-pages, les doublons et les lignes inexploitables.
 */
function msaTextAnalyzer(): OpenAiDocumentAnalyzer
{
    return new OpenAiDocumentAnalyzer(
        Mockery::mock(LlmClient::class),
        new DocumentSchemaFactory,
    );
}

function msaParcel(string $dept, string $com, string $section, string $plan, string $prefixe = ''): array
{
    return [
        'dept' => $dept,
        'com' => $com,
        'prefixe' => $prefixe,
        'section' => $section,
        'numero_plan' => $plan,
    ];
}

it('returns no MSA parcel for unusable text', function (string $text): void {
    expect(msaTextAnalyzer()->extractMsaTextParcels($text))->toBe([]);
})->with([
    'empty text' => [''],
    'header and page counter only' => ["Relevé de propriété\nPage 1/2\nMSA Bretagne"],
    'page without parcel (commune total only)' => ["Page 2 sur 2\nTOTAL COMMUNE 0003512"],
    'parcel row without any department/commune context' => ['ZS 0182 03 T'],
]);

it('keeps department and commune changes distinct across rows', function (): void {
    $text = "49 021 C 00140 ZS 0182 03 T\n85 025 C 00093 C 0175 01 P";

    expect(msaTextAnalyzer()->extractMsaTextParcels($text))->toBe([
        msaParcel('49', '021', 'ZS', '0182'),
        msaParcel('85', '025', '0C', '0175'),
    ]);
});

it('carries the cadastral context over a page break in a multi-page table', function (): void {
    $text = "49 021 C 00140 ZS 0182 03 T\n\n\f\nZS 0183 03 T\nAB 0012 02 P";

    expect(msaTextAnalyzer()->extractMsaTextParcels($text))->toBe([
        msaParcel('49', '021', 'ZS', '0182'),
        msaParcel('49', '021', 'ZS', '0183'),
        msaParcel('49', '021', 'AB', '0012'),
    ]);
});

it('preserves duplicated parcels at text-parser level (downstream normalization may merge them from 5 rows, see audit report)', function (): void {
    $text = "49 021 C 00140 ZS 0182 03 T\nZS 0182 03 T";

    expect(msaTextAnalyzer()->extractMsaTextParcels($text))->toBe([
        msaParcel('49', '021', 'ZS', '0182'),
        msaParcel('49', '021', 'ZS', '0182'),
    ]);
});

it('ignores an ambiguous row without inventing a parcel', function (): void {
    $text = "49 021 C 00140 ZS 0182 03 T\n?? 01 T";

    expect(msaTextAnalyzer()->extractMsaTextParcels($text))->toBe([
        msaParcel('49', '021', 'ZS', '0182'),
    ]);
});
