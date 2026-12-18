<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

/**
 * Une ligne facturée : quantité × prix unitaire HT = total HT.
 */
final readonly class InvoiceLine
{
    public function __construct(
        public string $label,
        public string $description,
        public string $periodLabel,
        public float $quantity,
        public float $unitPriceHt,
        public float $totalHt,
        public string $productCode,
        /** Code d'unité UN/ECE rec. 20 (C62 = unité). */
        public string $unitCode = 'C62',
    ) {
    }
}
