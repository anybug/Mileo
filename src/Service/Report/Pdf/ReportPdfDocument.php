<?php

declare(strict_types=1);

namespace App\Service\Report\Pdf;

use App\Entity\ReportLine;
use App\Entity\Vehicule;

/**
 * Données prêtes à afficher d'une fiche kilométrique PDF (mensuelle ou
 * annuelle). Aucun calcul n'est fait dans les templates.
 */
final class ReportPdfDocument
{
    /**
     * @param list<array{vehicule: Vehicule, lines: list<ReportLine>}>  $vehicleGroups  trajets regroupés par véhicule
     * @param list<array{vehicule: Vehicule, km: int, amount: float}>   $vehicleTotals  totaux par véhicule
     */
    public function __construct(
        public readonly string $userName,
        public readonly \DateTimeImmutable $firstDay,
        public readonly \DateTimeImmutable $lastDay,
        /** « février 2026 » ou « de janvier 2025 à décembre 2025 » */
        public readonly string $periodLabel,
        public readonly array $vehicleGroups,
        public readonly int $totalKm,
        public readonly float $totalAmount,
        public readonly array $vehicleTotals,
        public readonly string $filename,
    ) {
    }
}
