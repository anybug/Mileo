<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use TCPDF;

/**
 * Support TCPDF minimal : aucune mise en page ici, uniquement l'écriture du
 * HTML d'en-tête et de pied de page (rendu par Twig) sur chaque page.
 *
 * Le pied de page est rendu page par page (via callback) pour recevoir les
 * alias TCPDF de numéro de page, qui dépendent de la police courante.
 *
 * Utilisé par les factures et les rapports kilométriques.
 */
final class HtmlTcpdf extends TCPDF
{
    private string $headerHtml = '';
    private float $headerY = 7;
    private float $headerFontSize = 9;

    /** @var (\Closure(string, string): string)|null */
    private ?\Closure $footerRenderer = null;
    private float $footerY = -26;
    private float $footerFontSize = 7.5;

    /**
     * @param float $y        position verticale de l'en-tête (mm depuis le haut)
     * @param float $fontSize taille de police par défaut de l'en-tête
     */
    public function setHeaderHtml(string $headerHtml, float $y = 7, float $fontSize = 9): void
    {
        $this->headerHtml = $headerHtml;
        $this->headerY = $y;
        $this->headerFontSize = $fontSize;
    }

    /**
     * @param \Closure(string $pageNumber, string $pageCount): string $footerRenderer
     * @param float $y        position verticale du pied de page (négatif : depuis le bas)
     * @param float $fontSize taille de police par défaut du pied de page
     */
    public function setFooterRenderer(\Closure $footerRenderer, float $y = -26, float $fontSize = 7.5): void
    {
        $this->footerRenderer = $footerRenderer;
        $this->footerY = $y;
        $this->footerFontSize = $fontSize;
    }

    public function Header(): void
    {
        if ($this->headerHtml === '') {
            return;
        }

        $this->SetFont('helvetica', '', $this->headerFontSize);
        $this->writeHTMLCell(0, 0, $this->original_lMargin, $this->headerY, $this->headerHtml, 0, 1);
    }

    public function Footer(): void
    {
        if ($this->footerRenderer === null) {
            return;
        }

        $this->SetFont('helvetica', '', $this->footerFontSize);
        $this->SetY($this->footerY);
        $this->writeHTML(
            ($this->footerRenderer)($this->getAliasNumPage(), $this->getAliasNbPages()),
            false,
            false,
            true,
            false,
            '',
        );
    }
}
