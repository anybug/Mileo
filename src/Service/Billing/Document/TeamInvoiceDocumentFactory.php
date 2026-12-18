<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use App\Entity\Invoice;
use App\Enum\PlanCode;
use App\Repository\PlanRepository;
use App\Service\Billing\BillableMembersResolver;
use App\Service\Billing\TeamReportInvoicePricing;
use App\Service\Billing\TeamReportInvoicePricingDetails;

/**
 * Facture mensuelle Team (à l'effectif) → InvoiceDocument.
 *
 * Le montant vient du pricing (figé si la facture est émise, en direct pour
 * un brouillon) ; la liste nominative est jointe en annexe.
 */
final class TeamInvoiceDocumentFactory
{
    public function __construct(
        private readonly InvoiceIssuer $issuer,
        private readonly TeamReportInvoicePricing $pricing,
        private readonly BillableMembersResolver $billableMembersResolver,
        private readonly PlanRepository $planRepository,
        private readonly InvoiceBuyerFreezer $buyerFreezer,
    ) {
    }

    public function create(Invoice $invoice, ?TeamReportInvoicePricingDetails $pricingDetails = null): InvoiceDocument
    {
        if (!$invoice->isTeamReportInvoice()) {
            throw new \LogicException('Cette facture n’est pas une facture Team.');
        }

        $year = $invoice->getBillingYear();
        $month = $invoice->getBillingMonth();
        $manager = $invoice->getTeamManager();

        if ($year === null || $month === null || $manager === null) {
            throw new \LogicException('Facture Team incomplète : période ou manager manquant.');
        }

        $pricingDetails ??= $this->pricing->computeForInvoice($invoice);

        // Un brouillon peut ne pas encore avoir de numéro (aperçu).
        $number = $invoice->getNum() !== null ? (string) $invoice->getNum() : 'BROUILLON';

        // Date de facture figée à l'émission ; aujourd'hui tant que la facture est en brouillon.
        $issueDate = $invoice->getIssuedAt() ?? new \DateTimeImmutable('today');

        $periodStart = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $periodEnd = $periodStart->modify('last day of this month');

        $members = $invoice->hasFrozenBilledMembers()
            ? ($invoice->getBilledMembersSnapshot() ?? [])
            : $this->billableMembersResolver->snapshot($manager, $year, $month);

        $adminFloorApplied = count($members) === 0;

        $lines = [];

        foreach ($pricingDetails->lines as $pricingLine) {
            $lines[] = new InvoiceLine(
                label: 'Abonnement Mileo Team',
                description: $adminFloorApplied
                    ? 'Aucun collaborateur dans l’effectif : forfait administrateur'
                    : 'Collaborateurs présents dans l’effectif sur la période',
                periodLabel: $pricingLine->periodLabel,
                quantity: $pricingLine->activeUserCount,
                unitPriceHt: $pricingLine->unitPriceMonthlyHt,
                totalHt: $pricingLine->totalHt,
                productCode: sprintf('TEAM-MEMBERS-%s', $pricingLine->periodKey),
            );
        }

        $periodLabel = $pricingDetails->lines[0]->periodLabel ?? $periodStart->format('m/Y');

        return new InvoiceDocument(
            type: InvoiceDocument::TYPE_TEAM,
            number: $number,
            issueDate: $issueDate,
            seller: $this->issuer->party(),
            buyer: $this->buyerFreezer->resolve(
                $invoice,
                fn (): InvoiceParty => $this->buyerFreezer->buyerForTeamManager($manager),
            ),
            lines: $lines,
            totalHt: $pricingDetails->totalHt,
            vatRate: $pricingDetails->vatRate,
            vatAmount: $pricingDetails->vatAmount,
            totalTtc: $pricingDetails->totalTtc,
            payment: $this->issuer->transferPayment($issueDate, $number),
            subject: 'Facture abonnement Mileo Team',
            periodLabel: $periodLabel,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            extra: [
                'planName' => $this->teamPlanName(),
                'priceTiers' => $this->priceTiers(),
                'members' => $members,
                'adminFloorApplied' => $adminFloorApplied,
            ],
        );
    }

    private function teamPlanName(): string
    {
        $plan = $this->planRepository->findOneBy(['code' => PlanCode::TEAM]);

        return trim((string) $plan?->getName()) ?: 'Mileo Team';
    }

    /**
     * Grille tarifaire Team issue de la base (et non plus codée en dur).
     *
     * @return list<array{label:string, monthlyPrice:float|null}>
     */
    private function priceTiers(): array
    {
        $plan = $this->planRepository->findOneBy(['code' => PlanCode::TEAM]);

        if ($plan === null) {
            return [];
        }

        $tiers = $plan->getPriceTiers()->toArray();
        usort($tiers, static fn ($a, $b): int => $a->getMinQuantity() <=> $b->getMinQuantity());

        return array_map(
            static function ($tier): array {
                $min = $tier->getMinQuantity();
                $max = $tier->getMaxQuantity();
                $monthly = $tier->getUnitPriceMonthlyDisplay();

                return [
                    'label' => $max === null
                        ? sprintf('%d collaborateurs et plus', $min)
                        : sprintf('%d à %d collaborateurs', $min, $max),
                    'monthlyPrice' => $tier->isQuoteOnly() || $monthly === null ? null : (float) $monthly,
                ];
            },
            $tiers,
        );
    }
}
