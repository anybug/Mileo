<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\Invoice;
use App\Service\Billing\Document\FacturXInvoiceGenerator;
use App\Service\Billing\Document\TeamInvoiceDocumentFactory;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Facture Factur-X mensuelle Team.
 */
final class TeamReportFacturXGenerator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TeamReportInvoicePricing $pricing,
        private readonly TeamInvoiceDocumentFactory $documentFactory,
        private readonly FacturXInvoiceGenerator $facturXGenerator,
    ) {
    }

    public function generate(Invoice $invoice): string
    {
        if (!$invoice->isTeamReportInvoice()) {
            throw new \LogicException('Cette facture n’est pas une facture Team.');
        }

        if ($invoice->getNum() === null) {
            throw new \LogicException('Impossible de générer la Factur-X sans numéro de facture.');
        }

        $pricingDetails = $this->pricing->computeForInvoice($invoice);

        $invoice
            ->setTotalHt($pricingDetails->totalHt)
            ->setVatAmount($pricingDetails->vatAmount)
            ->setTotalTtc($pricingDetails->totalTtc);

        $path = $this->facturXGenerator->generate(
            $this->documentFactory->create($invoice, $pricingDetails),
            'team-report',
        );

        $invoice->setFacturXPath($path);

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $path;
    }
}
