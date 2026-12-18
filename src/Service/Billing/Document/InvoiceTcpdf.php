<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use TCPDF;

/**
 * Support TCPDF minimal : aucune mise en page ici, uniquement l'écriture du
 * HTML d'en-tête et de pied de page rendu par Twig sur chaque page.
 *
 * Le pied de page est rendu page par page (via callback) pour recevoir les
 * alias TCPDF de numéro de page, qui dépendent de la police courante.
 */
final class InvoiceTcpdf extends TCPDF
{
    private string $headerHtml = '';

    /** @var (\Closure(string, string): string)|null */
    private ?\Closure $footerRenderer = null;

    public function setHeaderHtml(string $headerHtml): void
    {
        $this->headerHtml = $headerHtml;
    }

    /**
     * @param \Closure(string $pageNumber, string $pageCount): string $footerRenderer
     */
    public function setFooterRenderer(\Closure $footerRenderer): void
    {
        $this->footerRenderer = $footerRenderer;
    }

    public function Header(): void
    {
        if ($this->headerHtml === '') {
            return;
        }

        $this->SetFont('helvetica', '', 9);
        $this->writeHTMLCell(0, 0, $this->original_lMargin, 7, $this->headerHtml, 0, 1);
    }

    public function Footer(): void
    {
        if ($this->footerRenderer === null) {
            return;
        }

        $this->SetFont('helvetica', '', 7.5);
        $this->SetY(-26);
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
