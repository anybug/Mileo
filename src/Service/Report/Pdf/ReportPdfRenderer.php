<?php

declare(strict_types=1);

namespace App\Service\Report\Pdf;

use App\Service\Pdf\HtmlTcpdf;
use App\Service\Pdf\PdfTheme;
use Twig\Environment;

/**
 * Rendu PDF d'une fiche kilométrique, sur le modèle des factures
 * (InvoicePdfRenderer) : structure header / contenu / footer entièrement
 * décrite en Twig (templates/Report/Pdf/), même charte graphique.
 *
 *  - _header.html.twig  : logo + titre (hauteur fixe, répété sur chaque page)
 *  - content.html.twig  : synthèse, trajets par véhicule, récapitulatif
 *  - _footer.html.twig  : rappel collaborateur/période + pagination
 */
final class ReportPdfRenderer
{
    private const MARGIN_LEFT = 15;
    private const MARGIN_TOP = 30;
    private const MARGIN_RIGHT = 15;
    private const MARGIN_BOTTOM = 24;

    public function __construct(
        private readonly Environment $twig,
    ) {
    }

    public function render(ReportPdfDocument $document): string
    {
        $context = [
            'document' => $document,
            'theme' => PdfTheme::COLORS,
            'generatedAt' => new \DateTimeImmutable(),
        ];

        $pdf = new HtmlTcpdf('P', 'mm', 'A4', true, 'UTF-8');

        $pdf->SetCreator('Mileo');
        $pdf->SetAuthor('Mileo');
        $pdf->SetTitle('Fiche kilométrique '.$document->userName);
        $pdf->SetSubject('Rapport d’indemnités kilométriques');

        $pdf->SetKeywords('Mileo, indemnités kilométriques');

        $pdf->SetMargins(self::MARGIN_LEFT, self::MARGIN_TOP, self::MARGIN_RIGHT);
        $pdf->SetAutoPageBreak(true, self::MARGIN_BOTTOM);

        $pdf->setHeaderHtml($this->twig->render('Report/Pdf/_header.html.twig', $context));
        $pdf->setFooterRenderer(
            fn (string $pageNumber, string $pageCount): string => $this->twig->render(
                'Report/Pdf/_footer.html.twig',
                $context + ['pageNumber' => $pageNumber, 'pageCount' => $pageCount],
            ),
            -20,
        );

        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 9.5);
        $pdf->SetTextColor(32, 35, 49);

        $pdf->writeHTML(
            $this->twig->render('Report/Pdf/content.html.twig', $context),
            true,
            false,
            true,
            false,
            '',
        );

        return $pdf->Output($document->filename, 'S');
    }
}
