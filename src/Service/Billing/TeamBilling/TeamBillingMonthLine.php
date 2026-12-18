<?php

declare(strict_types=1);

namespace App\Service\Billing\TeamBilling;

use App\Entity\Invoice;

/**
 * Une ligne mensuelle du récapitulatif de facturation Team (lecture seule).
 *
 * Projette l'effectif facturable du mois, sans aucune notion de rapport.
 * Pour un mois déjà facturé, les valeurs reflètent le décompte FIGÉ sur la
 * facture ; sinon, l'effectif facturable calculé en direct.
 */
final readonly class TeamBillingMonthLine
{
    /**
     * @param list<array{id:int|null, firstName:string, lastName:string, email:string}> $members
     */
    public function __construct(
        public int $year,
        public int $month,
        public string $periodLabel,
        public int $billableMembersCount,
        public array $members,
        public ?float $unitPriceMonthlyHt,
        public ?float $amountHt,
        public bool $adminFloorApplied,
        public bool $frozen,
        public ?Invoice $invoice,
    ) {
    }

    public function hasInvoice(): bool
    {
        return $this->invoice !== null;
    }

    public function isQuoteOnly(): bool
    {
        // Le pricing n'a pas pu produire de montant (palier sur devis, etc.).
        return $this->amountHt === null;
    }
}
