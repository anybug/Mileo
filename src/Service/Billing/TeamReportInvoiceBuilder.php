<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\Invoice;
use App\Entity\User;
use App\Enum\InvoiceStatus;
use App\Repository\InvoiceRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Construit / met à jour la facture BROUILLON Team d'un mois donné.
 *
 * Modèle « à l'effectif » : la facture ne s'appuie plus sur les rapports.
 * Tant qu'elle est en brouillon, le montant est recalculé en direct depuis
 * l'effectif facturable du mois (via le pricing). Le décompte n'est FIGÉ
 * qu'à l'émission (voir TeamReportInvoiceStatusWorkflow::sent()).
 */
final class TeamReportInvoiceBuilder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvoiceRepository $invoiceRepository,
        private readonly TeamReportInvoicePricing $pricing,
    ) {
    }

    public function createOrUpdateDraft(User $manager, int $year, int $month): Invoice
    {
        $invoice = $this->invoiceRepository->findTeamReportInvoice($manager, $year, $month);

        if ($invoice === null) {
            $invoice = new Invoice();
            $invoice
                ->setType(Invoice::TYPE_TEAM_REPORT)
                ->setStatus(InvoiceStatus::DRAFT)
                ->setTeamManager($manager)
                ->setBillingYear($year)
                ->setBillingMonth($month)
                ->setVatAmount(0.0)
                ->setTotalHt(0.0)
                ->setTotalTtc(0.0);

            // Pas de numéro ici : il n'est attribué qu'à l'émission (numérotation sans trou)
            $this->entityManager->persist($invoice);
            $this->entityManager->flush();
        }

        // Une facture figée (émise/payée/annulée) n'est plus recalculée :
        // son décompte est gelé, on renvoie l'état tel quel.
        if ($invoice->getStatus() !== InvoiceStatus::DRAFT) {
            $this->entityManager->flush();

            return $invoice;
        }

        // Brouillon : montant recalculé en direct depuis l'effectif facturable.
        $pricingDetails = $this->pricing->computeForInvoice($invoice);

        $invoice
            ->setTotalHt($pricingDetails->totalHt)
            ->setVatAmount($pricingDetails->vatAmount)
            ->setTotalTtc($pricingDetails->totalTtc);

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $invoice;
    }
}
