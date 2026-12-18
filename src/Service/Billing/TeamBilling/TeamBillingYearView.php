<?php

declare(strict_types=1);

namespace App\Service\Billing\TeamBilling;

/**
 * Récapitulatif de facturation Team pour une année (lecture seule).
 * Consommé par le composant Twig partagé (vues Team et Admin).
 *
 * @see \App\Service\Billing\TeamBilling\TeamBillingSummary
 */
final readonly class TeamBillingYearView
{
    /**
     * @param list<TeamBillingMonthLine> $months lignes des 12 mois, janvier → décembre
     */
    public function __construct(
        public int $year,
        public array $months,
        public float $totalAmountHt,
    ) {
    }
}
