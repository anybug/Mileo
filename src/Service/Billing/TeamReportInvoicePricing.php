<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\Invoice;
use App\Enum\PlanCode;
use App\Repository\PlanRepository;
use DateTimeImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use LogicException;

/**
 * Pricing du modèle Team « à l'effectif ».
 *
 * Nouveau modèle : on ne groupe plus des rapports par mois concerné. Une
 * facture couvre UN mois (billingYear/billingMonth) et facture le nombre de
 * collaborateurs présents dans l'effectif ce mois-là.
 *
 *  - Facture émise (décompte figé) : on price le snapshot stocké sur la facture.
 *  - Facture brouillon : on compte en direct l'effectif facturable.
 *
 * Le format de retour (TeamReportInvoicePricingDetails avec une liste de
 * lignes) est conservé tel quel : le PDF, le Factur-X et la preview admin le
 * consomment sans changement. Le nouveau modèle produit exactement UNE ligne.
 */
final class TeamReportInvoicePricing
{
    private const VAT_RATE = 20.0;

    /**
     * Plancher de facturation : au moins 1 administrateur facturé par mois,
     * y compris les mois sans aucun collaborateur facturable.
     */
    private const ADMIN_FLOOR = 1;

    /**
     * Quantité minimale de sélection du palier tarifaire (le plan Team démarre
     * à 3 sièges). Conserve le comportement de l'ancien pricing : le prix
     * unitaire ne descend jamais sous le palier de 3, même si la quantité
     * facturée est inférieure.
     */
    private const TIER_SELECTION_FLOOR = 3;

    public function __construct(
        private readonly PlanRepository $planRepository,
        private readonly BillableMembersResolver $billableMembersResolver,
    ) {
    }

    public function computeForInvoice(Invoice $invoice): TeamReportInvoicePricingDetails
    {
        $year = $invoice->getBillingYear();
        $month = $invoice->getBillingMonth();

        if ($year === null || $month === null) {
            throw new LogicException(
                'Impossible de calculer le prix : la période de facturation est incomplète.'
            );
        }

        $billableCount = $this->resolveBillableCount($invoice, $year, $month);

        return $this->priceForBillableCount($billableCount, $year, $month);
    }

    /**
     * Décompte de collaborateurs facturables : figé si la facture a été émise,
     * sinon compté en direct depuis l'effectif (brouillon).
     */
    private function resolveBillableCount(Invoice $invoice, int $year, int $month): int
    {
        if ($invoice->hasFrozenBilledMembers()) {
            return (int) $invoice->getBilledMembersCount();
        }

        $manager = $invoice->getTeamManager();

        if ($manager === null) {
            return 0;
        }

        return $this->billableMembersResolver->count($manager, $year, $month);
    }

    /**
     * Calcule le prix mensuel pour un nombre de collaborateurs facturables.
     *
     * $billableCount est le nombre RÉEL (peut être 0). La quantité facturée
     * applique le plancher administrateur ; elle ne lève jamais d'exception
     * pour un mois sans activité.
     */
    public function priceForBillableCount(int $billableCount, int $year, int $month): TeamReportInvoicePricingDetails
    {
        $billableCount = max($billableCount, 0);
        $billedQuantity = max($billableCount, self::ADMIN_FLOOR);

        $unitPriceMonthlyHt = $this->findMonthlyUnitPrice($billedQuantity);
        $lineTotalHt = round($billedQuantity * $unitPriceMonthlyHt, 2);

        $periodKey = sprintf('%04d-%02d', $year, $month);

        $lines = [
            new TeamReportInvoicePricingLine(
                periodKey: $periodKey,
                periodLabel: $this->formatPeriodLabel($periodKey),
                activeUserCount: $billedQuantity,
                unitPriceMonthlyHt: $unitPriceMonthlyHt,
                totalHt: $lineTotalHt,
            ),
        ];

        $totalHt = $lineTotalHt;
        $vatAmount = round($totalHt * self::VAT_RATE / 100, 2);
        $totalTtc = round($totalHt + $vatAmount, 2);

        return new TeamReportInvoicePricingDetails(
            lines: $lines,
            totalActiveUserMonths: $billedQuantity,
            totalHt: $totalHt,
            vatRate: self::VAT_RATE,
            vatAmount: $vatAmount,
            totalTtc: $totalTtc,
        );
    }

    /**
     * Prix unitaire MENSUEL HT, dérivé du tarif annuel HT du palier Team.
     * (PlanPriceTier stocke un prix annuel ; getUnitPriceMonthlyDisplay() = annuel / 12.)
     */
    private function findMonthlyUnitPrice(int $billedQuantity): float
    {
        $plan = $this->planRepository->findOneBy([
            'code' => PlanCode::TEAM,
        ]);

        if ($plan === null) {
            throw new LogicException('Impossible de calculer le prix : le plan Team est introuvable.');
        }

        $tierQuantity = max($billedQuantity, self::TIER_SELECTION_FLOOR);

        foreach ($plan->getPriceTiers() as $tier) {
            if (!$tier->matches($tierQuantity)) {
                continue;
            }

            if ($tier->isQuoteOnly()) {
                throw new LogicException(sprintf(
                    'Le tarif Team pour %d collaborateurs facturables est sur devis.',
                    $billedQuantity,
                ));
            }

            if ($tier->getUnitPriceYearly() === null) {
                throw new LogicException('Le palier Team trouvé n’a pas de prix annuel configuré.');
            }

            return (float) $tier->getUnitPriceMonthlyDisplay();
        }

        throw new LogicException(sprintf(
            'Aucun palier tarifaire Team ne correspond à %d collaborateurs facturables.',
            $billedQuantity,
        ));
    }

    private function formatPeriodLabel(string $periodKey): string
    {
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $periodKey.'-01');

        if (!$date instanceof DateTimeInterface) {
            return $periodKey;
        }

        $formatter = new IntlDateFormatter(
            'fr_FR',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            null,
            null,
            'MMMM yyyy',
        );

        $label = $formatter->format($date);

        if ($label === false) {
            return $periodKey;
        }

        return ucfirst($label);
    }
}
