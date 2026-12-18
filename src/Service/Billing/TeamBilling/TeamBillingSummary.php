<?php

declare(strict_types=1);

namespace App\Service\Billing\TeamBilling;

use App\Entity\Invoice;
use App\Entity\User;
use App\Repository\InvoiceRepository;
use App\Service\Billing\BillableMembersResolver;
use App\Service\Billing\TeamReportInvoicePricing;
use DateTimeImmutable;
use IntlDateFormatter;
use LogicException;

/**
 * Source de vérité unique du récapitulatif de facturation Team.
 *
 * Calcule, pour un manager et une année, le décompte mensuel des
 * collaborateurs facturables et le montant associé — exclusivement à partir
 * des dates d'effectif (jamais des rapports). Remplace le calcul qui vivait
 * dans le template Twig.
 *
 * Cohérence avec la facture : pour un mois déjà émis, on reflète le décompte
 * FIGÉ sur la facture ; sinon, l'effectif facturable calculé en direct —
 * exactement la même règle que le pricing, pour que récap et facture ne
 * divergent jamais.
 *
 * Paramétrable pour Cabinet : le « détenteur facturé » est passé en argument.
 * Pour Cabinet, il suffira de fournir un autre prédicat de facturabilité
 * (BillableMembersResolver) sans toucher à cette projection.
 */
final class TeamBillingSummary
{
    public function __construct(
        private readonly BillableMembersResolver $billableMembersResolver,
        private readonly TeamReportInvoicePricing $pricing,
        private readonly InvoiceRepository $invoiceRepository,
    ) {
    }

    public function forManager(User $manager, int $year): TeamBillingYearView
    {
        $months = [];
        $totalAmountHt = 0.0;

        for ($month = 1; $month <= 12; $month++) {
            $line = $this->buildMonthLine($manager, $year, $month);
            $months[] = $line;

            if ($line->amountHt !== null) {
                $totalAmountHt += $line->amountHt;
            }
        }

        return new TeamBillingYearView(
            year: $year,
            months: $months,
            totalAmountHt: round($totalAmountHt, 2),
        );
    }

    private function buildMonthLine(User $manager, int $year, int $month): TeamBillingMonthLine
    {
        $invoice = $this->invoiceRepository->findTeamReportInvoice($manager, $year, $month);

        [$members, $billableCount, $frozen] = $this->resolveMembers($manager, $year, $month, $invoice);

        $unitPriceMonthlyHt = null;
        $amountHt = null;

        try {
            $details = $this->pricing->priceForBillableCount($billableCount, $year, $month);
            $firstLine = $details->lines[0] ?? null;
            $unitPriceMonthlyHt = $firstLine?->unitPriceMonthlyHt;
            $amountHt = $details->totalHt;
        } catch (LogicException) {
            // Palier sur devis ou configuration tarifaire incomplète :
            // on expose la ligne sans montant plutôt que de casser la page.
        }

        return new TeamBillingMonthLine(
            year: $year,
            month: $month,
            periodLabel: $this->formatPeriodLabel($year, $month),
            billableMembersCount: $billableCount,
            members: $members,
            unitPriceMonthlyHt: $unitPriceMonthlyHt,
            amountHt: $amountHt,
            adminFloorApplied: $billableCount === 0,
            frozen: $frozen,
            invoice: $invoice,
        );
    }

    /**
     * @return array{0: list<array{id:int|null, firstName:string, lastName:string, email:string}>, 1: int, 2: bool}
     */
    private function resolveMembers(User $manager, int $year, int $month, ?Invoice $invoice): array
    {
        if ($invoice !== null && $invoice->hasFrozenBilledMembers()) {
            return [
                $invoice->getBilledMembersSnapshot() ?? [],
                (int) $invoice->getBilledMembersCount(),
                true,
            ];
        }

        $members = $this->billableMembersResolver->snapshot($manager, $year, $month);

        return [$members, count($members), false];
    }

    private function formatPeriodLabel(int $year, int $month): string
    {
        $date = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));

        $formatter = new IntlDateFormatter(
            'fr_FR',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            null,
            null,
            'MMMM yyyy',
        );

        $label = $formatter->format($date);

        return $label === false ? sprintf('%04d-%02d', $year, $month) : ucfirst($label);
    }
}
