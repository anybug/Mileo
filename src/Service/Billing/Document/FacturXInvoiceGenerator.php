<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Génère une facture Factur-X (PDF/A-3 + XML EN16931) à partir d'un
 * InvoiceDocument, identique pour Pro et Team : le PDF (Twig) et le XML
 * lisent exactement les mêmes données.
 */
final class FacturXInvoiceGenerator
{
    public function __construct(
        private readonly InvoicePdfRenderer $pdfRenderer,
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param string $subDirectory sous-dossier de var/invoices (ex. "orders", "team-report")
     *
     * @return string chemin absolu du fichier généré
     */
    public function generate(InvoiceDocument $document, string $subDirectory): string
    {
        $pdfBuilder = ZugferdDocumentPdfBuilder::fromPdfString(
            $this->buildXml($document),
            $this->pdfRenderer->render($document),
        );

        $pdfBuilder->setAdditionalCreatorTool('Mileo');
        $pdfBuilder->generateDocument();

        $directory = $this->projectDir.'/var/invoices/'.$subDirectory;
        (new Filesystem())->mkdir($directory);

        $path = $directory.'/'.$document->filename();
        $pdfBuilder->saveDocument($path);

        return $path;
    }

    public function buildXml(InvoiceDocument $document): ZugferdDocumentBuilder
    {
        $xml = ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_EN16931);

        // 380 = facture commerciale.
        $xml->setDocumentInformation($document->number, '380', $document->issueDate, 'EUR');

        $this->addSeller($xml, $document->seller);
        $this->addBuyer($xml, $document->buyer);

        if ($document->periodStart !== null && $document->periodEnd !== null) {
            $xml->setDocumentBillingPeriod($document->periodStart, $document->periodEnd, $document->periodLabel ?: null);
        }

        foreach (array_values($document->lines) as $index => $line) {
            $xml->addNewPosition((string) ($index + 1));
            $xml->setDocumentPositionProductDetails($line->label, $line->description, $line->productCode);
            $xml->setDocumentPositionNetPrice($line->unitPriceHt);
            $xml->setDocumentPositionQuantity($line->quantity, $line->unitCode);
            $xml->addDocumentPositionTax('S', 'VAT', $document->vatRate);
            $xml->setDocumentPositionLineSummation($line->totalHt);
        }

        $xml->addDocumentTax('S', 'VAT', $document->totalHt, $document->vatAmount, $document->vatRate);

        $this->addPayment($xml, $document);

        $prepaid = $document->payment->isSettled() ? $document->totalTtc : 0.0;

        $xml->setDocumentSummation(
            grandTotalAmount: $document->totalTtc,
            duePayableAmount: $document->amountDue(),
            lineTotalAmount: $document->totalHt,
            chargeTotalAmount: 0.0,
            allowanceTotalAmount: 0.0,
            taxBasisTotalAmount: $document->totalHt,
            taxTotalAmount: $document->vatAmount,
            totalPrepaidAmount: $prepaid,
        );

        return $xml;
    }

    private function addSeller(ZugferdDocumentBuilder $xml, InvoiceParty $seller): void
    {
        $xml->setDocumentSeller($seller->name);

        if ($seller->vatNumber !== '') {
            $xml->addDocumentSellerVATRegistrationNumber(str_replace(' ', '', $seller->vatNumber));
        }

        if ($seller->legalId() !== '') {
            // 0002 = SIRENE.
            $xml->setDocumentSellerLegalOrganisation($seller->legalId(), '0002', $seller->name);
        }

        $xml->setDocumentSellerAddress($seller->address, '', '', $seller->postalCode, $seller->city, $seller->countryCode);

        if ($seller->email !== '') {
            $xml->setDocumentSellerCommunication('EM', $seller->email);
        }
    }

    private function addBuyer(ZugferdDocumentBuilder $xml, InvoiceParty $buyer): void
    {
        $xml->setDocumentBuyer($buyer->name);

        if ($buyer->legalId() !== '') {
            $xml->setDocumentBuyerLegalOrganisation($buyer->legalId(), '0002', $buyer->name);
        }

        if ($buyer->vatNumber !== '') {
            $xml->addDocumentBuyerVATRegistrationNumber(str_replace(' ', '', $buyer->vatNumber));
        }

        $xml->setDocumentBuyerAddress($buyer->address, '', '', $buyer->postalCode, $buyer->city, $buyer->countryCode);

        if ($buyer->email !== '') {
            $xml->setDocumentBuyerCommunication('EM', $buyer->email);
        }
    }

    private function addPayment(ZugferdDocumentBuilder $xml, InvoiceDocument $document): void
    {
        $payment = $document->payment;

        if ($payment->isSettled()) {
            // 48 = carte bancaire (UNTDID 4461).
            $xml->addDocumentPaymentMean('48', $payment->settledMethod ?: null);
            $xml->addDocumentPaymentTerm(sprintf(
                'Facture acquittée le %s (%s).',
                $payment->settledAt?->format('d/m/Y'),
                $payment->settledMethod,
            ));

            return;
        }

        if ($payment->iban !== '') {
            $xml->addDocumentPaymentMeanToCreditTransfer(
                str_replace(' ', '', $payment->iban),
                $payment->accountHolder ?: null,
                null,
                $payment->bic !== '' ? $payment->bic : null,
                $payment->reference ?: null,
            );
        }

        $xml->addDocumentPaymentTerm(
            sprintf(
                'Paiement à %d jours par virement. Pénalités de retard : %s. Indemnité forfaitaire de recouvrement : 40 €.',
                $payment->termDays,
                $payment->latePaymentRate,
            ),
            $payment->dueDate,
        );
    }
}
