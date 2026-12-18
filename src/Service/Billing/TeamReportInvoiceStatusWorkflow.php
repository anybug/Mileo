<?php

declare(strict_types=1);

namespace App\Service\Billing;

use LogicException;
use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\Billing\BillableMembersResolver;
use App\Service\Billing\TeamReportInvoiceMailer;
use App\Service\Billing\TeamReportInvoicePricing;
use App\Service\Billing\TeamReportFacturXGenerator;
use App\Service\Billing\Document\InvoiceBuyerFreezer;
use Symfony\Component\Workflow\WorkflowInterface;

final class TeamReportInvoiceStatusWorkflow
{
    public function __construct(
        private readonly WorkflowInterface $teamReportInvoiceStatusStateMachine,
        private readonly EntityManagerInterface $entityManager,
        private readonly TeamReportFacturXGenerator $facturXGenerator,
        private readonly TeamReportInvoiceMailer $invoiceMailer,
        private readonly BillableMembersResolver $billableMembersResolver,
        private readonly TeamReportInvoicePricing $pricing,
        private readonly InvoiceBuyerFreezer $buyerFreezer,
        private readonly InvoiceNumberGenerator $numberGenerator,
    ) {
    }

    public function canMarkAsSent(Invoice $invoice): bool
    {
        return $this->teamReportInvoiceStatusStateMachine->can(
            $invoice,
            InvoiceStatus::SENT->value,
        );
    }

    public function sent(Invoice $invoice): void
    {
        if (!$this->canMarkAsSent($invoice)) {
            throw new LogicException(sprintf(
                "Impossible de passer la facture #%s au statut '%s'. Statut actuel : '%s'.",
                $invoice->getId() ?? 'nouvelle',
                InvoiceStatus::SENT->value,
                $invoice->getStatusAsString(),
            ));
        }

        // Une facture émise est figée : on refuse de l'émettre sans les mentions
        // obligatoires du client (adresse, SIRET…), avant tout gel ou génération.
        $manager = $invoice->getTeamManager();
        if ($manager !== null && !$invoice->hasFrozenBuyer()) {
            $missing = $this->buyerFreezer->missingMandatoryFields(
                $this->buyerFreezer->buyerForTeamManager($manager),
            );
            if ($missing !== []) {
                throw new InvoiceBuyerIncompleteException($missing);
            }
        }

        // Gel atomique du décompte AVANT toute génération : une fois figé,
        // la facture devient insensible aux modifications ultérieures des dates
        // d'effectif, et le PDF / Factur-X (qui relisent le pricing) s'appuient
        // sur ce même snapshot.
        $this->freezeBilledMembers($invoice);
        $this->freezeBuyer($invoice);

        // Date de facture : par défaut la date d'émission, figée avant la génération
        if ($invoice->getIssuedAt() === null) {
            $invoice->setIssuedAt(new \DateTimeImmutable('today'));
            $this->entityManager->flush();
        }

        // Numéro légal attribué à l'émission (mois de la date de facture + séquence continue)
        $this->numberGenerator->assign($invoice);

        $facturXPath = $this->facturXGenerator->generate($invoice);

        $this->invoiceMailer->sendFacturXToManager($invoice, $facturXPath);

        $this->teamReportInvoiceStatusStateMachine->apply(
            $invoice,
            InvoiceStatus::SENT->value,
        );

        $invoice->setSentAt(new \DateTimeImmutable());

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();
    }

    /**
     * Fige le décompte des collaborateurs facturables sur la facture :
     * nombre réel + liste nominative (JSON), puis recalcule les totaux à partir
     * de ce décompte figé. Idempotent : ne refige pas une facture déjà gelée.
     */
    private function freezeBilledMembers(Invoice $invoice): void
    {
        if ($invoice->hasFrozenBilledMembers()) {
            return;
        }

        $manager = $invoice->getTeamManager();
        $year = $invoice->getBillingYear();
        $month = $invoice->getBillingMonth();

        if ($manager === null || $year === null || $month === null) {
            return;
        }

        $snapshot = $this->billableMembersResolver->snapshot($manager, $year, $month);

        $invoice
            ->setBilledMembersSnapshot($snapshot)
            ->setBilledMembersCount(count($snapshot));

        // Les totaux suivent le décompte figé (et non la dernière valeur
        // du brouillon, qui a pu être calculée à un autre instant).
        $pricingDetails = $this->pricing->computeForInvoice($invoice);

        $invoice
            ->setTotalHt($pricingDetails->totalHt)
            ->setVatAmount($pricingDetails->vatAmount)
            ->setTotalTtc($pricingDetails->totalTtc);

        $this->entityManager->flush();
    }

    /**
     * Fige les coordonnées du client sur la facture (obligation légale :
     * une régénération ultérieure ne doit pas refléter un changement de profil).
     */
    private function freezeBuyer(Invoice $invoice): void
    {
        $this->buyerFreezer->freezeForTeam($invoice);

        $this->entityManager->flush();
    }

    public function canMarkAsPaid(Invoice $invoice): bool
    {
        return $this->teamReportInvoiceStatusStateMachine->can(
            $invoice,
            InvoiceStatus::PAID->value,
        );
    }

    public function paid(Invoice $invoice): void
    {
        if (!$this->canMarkAsPaid($invoice)) {
            throw new LogicException(sprintf(
                "Impossible de passer la facture #%s au statut '%s'. Statut actuel : '%s'.",
                $invoice->getId() ?? 'nouvelle',
                InvoiceStatus::PAID->value,
                $invoice->getStatusAsString(),
            ));
        }

        $this->teamReportInvoiceStatusStateMachine->apply(
            $invoice,
            InvoiceStatus::PAID->value,
        );

        $invoice->setPaidAt(new \DateTimeImmutable());

        $this->entityManager->flush();
    }
}
