<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use Twig\Environment;

/**
 * Rendu PDF d'une facture : structure commune header / contenu / footer,
 * entièrement décrite en Twig (templates/Billing/Invoice/).
 *
 *  - _header.html.twig : logo + titre (hauteur fixe, répété sur chaque page)
 *  - {type}.html.twig  : contenu, qui étend _content.html.twig
 *  - _footer.html.twig : mentions légales + pagination
 */
final class InvoicePdfRenderer
{
    private const MARGIN_LEFT = 15;
    private const MARGIN_TOP = 30;
    private const MARGIN_RIGHT = 15;
    private const MARGIN_BOTTOM = 28;

    public function __construct(
        private readonly Environment $twig,
        private readonly string $projectDir,
    ) {
    }

    public function render(InvoiceDocument $document): string
    {
        $context = [
            'document' => $document,
            'logoPath' => $this->projectDir.'/assets/img/logo.png',
            'theme' => InvoiceTheme::COLORS,
        ];

        $pdf = new InvoiceTcpdf('P', 'mm', 'A4', true, 'UTF-8');

        $pdf->SetCreator('Mileo');
        $pdf->SetAuthor('Mileo');
        $pdf->SetTitle('Facture '.$document->number);
        $pdf->SetSubject($document->subject);
        $pdf->SetKeywords('Mileo, facture, abonnement');

        $pdf->SetMargins(self::MARGIN_LEFT, self::MARGIN_TOP, self::MARGIN_RIGHT);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(22);
        $pdf->SetAutoPageBreak(true, self::MARGIN_BOTTOM);

        $pdf->setHeaderHtml($this->twig->render('Billing/Invoice/_header.html.twig', $context));
        $pdf->setFooterRenderer(
            fn (string $pageNumber, string $pageCount): string => $this->twig->render(
                'Billing/Invoice/_footer.html.twig',
                $context + ['pageNumber' => $pageNumber, 'pageCount' => $pageCount],
            ),
        );

        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 9.5);
        $pdf->SetTextColor(32, 35, 49);

        $pdf->writeHTML(
            $this->twig->render($document->template(), $context),
            true,
            false,
            true,
            false,
            '',
        );

        return $pdf->Output($document->filename(), 'S');
    }
}
