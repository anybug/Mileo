<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/**
 * Charte commune des PDF Mileo (factures, fiches kilométriques). TCPDF ne gère qu'un sous-ensemble de CSS (styles en
 * ligne sur tableaux) : les couleurs sont donc injectées dans les templates.
 */
final class PdfTheme
{
    public const COLORS = [
        'primary' => '#6174D1',
        'primaryLight' => '#F1F3FF',
        'border' => '#DDE1F0',
        'background' => '#FAFAFD',
        'text' => '#202331',
        'muted' => '#646978',
    ];
}
