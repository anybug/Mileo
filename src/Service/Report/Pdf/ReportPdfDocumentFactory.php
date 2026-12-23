<?php

declare(strict_types=1);

namespace App\Service\Report\Pdf;

use App\Entity\Report;

/**
 * Construit le document d'une fiche kilométrique à partir des rapports :
 * période couverte, trajets par véhicule, totaux et nom de fichier.
 */
final class ReportPdfDocumentFactory
{
    /**
     * Fiche mensuelle d'un rapport.
     */
    public function createForMonth(Report $report): ReportPdfDocument
    {
        $month = \DateTimeImmutable::createFromInterface($report->getStartDate());
        $firstDay = $month->modify('first day of this month')->setTime(0, 0);
        $lastDay = $month->modify('last day of this month')->setTime(0, 0);

        $filename = sprintf(
            'Fiche_kilometrique_%s_%s_%s.pdf',
            $report->getUser(),
            $this->frenchMonth($firstDay),
            $firstDay->format('Y'),
        );

        return $this->create([$report], $firstDay, $lastDay, $filename);
    }

    /**
     * Fiche sur une période fiscale (filtre « Jan 2025 -> Dec 2025 »).
     *
     * @param list<Report> $reports
     * @param string       $start   mois de début au format « M Y » (ex. « Jan 2025 »)
     * @param string       $end     mois de fin au format « M Y »
     */
    public function createForPeriod(array $reports, string $start, string $end): ReportPdfDocument
    {
        if ($reports === []) {
            throw new \InvalidArgumentException('Aucun rapport à exporter.');
        }

        $from = \DateTimeImmutable::createFromFormat('!M Y', $start);
        $to = \DateTimeImmutable::createFromFormat('!M Y', $end);

        if (!$from || !$to) {
            throw new \InvalidArgumentException(sprintf('Période invalide : "%s -> %s".', $start, $end));
        }

        $firstDay = $from->modify('first day of this month');
        $lastDay = $to->modify('last day of this month');

        $filename = sprintf(
            'Fiche_kilometrique_%s_%s_%s_%s.pdf',
            $reports[0]->getUser(),
            $this->frenchMonth($firstDay),
            $this->frenchMonth($lastDay),
            $lastDay->format('Y'),
        );

        return $this->create($reports, $firstDay, $lastDay, $filename);
    }

    /**
     * @param list<Report> $reports
     */
    private function create(
        array $reports,
        \DateTimeImmutable $firstDay,
        \DateTimeImmutable $lastDay,
        string $filename,
    ): ReportPdfDocument {
        $vehicleGroups = [];
        $vehicleTotals = [];

        foreach ($reports as $report) {
            foreach ($report->getLines() as $line) {
                $vehicule = $line->getVehicule();
                if ($vehicule === null) {
                    continue;
                }
                $key = spl_object_id($vehicule);
                $vehicleGroups[$key] ??= ['vehicule' => $vehicule, 'lines' => []];
                $vehicleGroups[$key]['lines'][] = $line;
            }

            foreach ($report->getVehiculesReports() as $vehiculesReport) {
                $vehicule = $vehiculesReport->getVehicule();
                if ($vehicule === null) {
                    continue;
                }
                $key = spl_object_id($vehicule);
                $vehicleTotals[$key] ??= ['vehicule' => $vehicule, 'km' => 0, 'amount' => 0.0];
                $vehicleTotals[$key]['km'] += (int) $vehiculesReport->getKm();
                $vehicleTotals[$key]['amount'] += (float) $vehiculesReport->getTotal();
            }
        }

        return new ReportPdfDocument(
            userName: (string) $reports[0]->getUser(),
            firstDay: $firstDay,
            lastDay: $lastDay,
            periodLabel: $this->periodLabel($firstDay, $lastDay),
            vehicleGroups: array_values($vehicleGroups),
            totalKm: array_sum(array_column($vehicleTotals, 'km')),
            totalAmount: (float) array_sum(array_column($vehicleTotals, 'amount')),
            vehicleTotals: array_values($vehicleTotals),
            filename: $filename,
        );
    }

    private function periodLabel(\DateTimeInterface $firstDay, \DateTimeInterface $lastDay): string
    {
        $from = $this->frenchMonth($firstDay).' '.$firstDay->format('Y');
        $to = $this->frenchMonth($lastDay).' '.$lastDay->format('Y');

        return $from === $to ? ucfirst($from) : sprintf('%s à %s', ucfirst($from), ucfirst($to));
    }

    private function frenchMonth(\DateTimeInterface $date): string
    {
        $formatter = new \IntlDateFormatter(
            'fr_FR',
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            null,
            'MMMM',
        );

        return (string) $formatter->format($date);
    }
}
