<?php
// src/Service/TripDuplicationService.php
namespace App\Service;

use App\Entity\Report;
use App\Entity\ReportLine;
use App\Entity\VehiculesReport;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityUpdatedEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * @phpstan-type PreviewTrip array<string, mixed>
 */
class TripDuplicationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @return list<PreviewTrip>
     */
    public function generatePreviewTrips(Report $report, string $action, ?int $source, string $destination, ?string $copyMode = 'week_for_week'): array
    {

        $previewTrips = [];

        if ($action === 'duplicate_week') {
            // Récupérer les trajets de la semaine source
            $sourceWeekLines = $source !== null ? $report->getReportLinesForWeek($source) : [];
            $firstDate = $sourceWeekLines !== [] ? $sourceWeekLines[0]->getTravelDate() : null;
            if ($firstDate === null) {
                return [];
            }

            // Décalage par dates (et non par numéro de semaine ISO, faux à cheval
            // sur deux années : le 29/12/2025 est en semaine 1 de 2026)
            $sourceMonday = $this->mondayOf($firstDate);
            $targetMondays = $this->getTargetMondays($sourceMonday, $destination, $report);

            foreach ($sourceWeekLines as $line) {
                $originalDate = $line->getTravelDate();
                if ($originalDate === null) {
                    continue;
                }
                $dayOffset = (int) $originalDate->format('N') - 1; // 0 (lundi) à 6 (dimanche)

                foreach ($targetMondays as $targetMonday) {
                    $targetDate = (clone $targetMonday)->modify("+{$dayOffset} days");

                    // Vérifier que la date cible est dans le mois du rapport
                    if ($this->isDateInReportMonth($targetDate, $report)) {
                        $previewTrips[] = $this->createPreviewTrip($line, $targetDate->format('Y-m-d'));
                    }
                }
            }
        }

        elseif ($action === 'duplicate_trip') {
            // Récupérer le trajet source
            $trip = $source !== null ? $report->getReportLineById($source) : null;
            $originalDate = $trip?->getTravelDate();
            if ($trip === null || $originalDate === null) {
                return [];
            }

            switch ($destination) {
                case 'whole_week':
                    $previewTrips = $this->duplicateToWholeWeek($trip, $originalDate);
                    break;
                case 'all_weeks_same_day':
                    $previewTrips = $this->duplicateToAllWeeksSameDay($trip, $originalDate, $report);
                    break;
                case 'all_working_days':
                    $previewTrips = $this->duplicateToAllWorkingDays($trip, $originalDate, $report);
                    break;
            }
        }

        elseif ($action === 'duplicate_report') {
            // Extraire l'année et le mois de la période cible (format : YYYY-MM)
            [$targetYear, $targetMonth] = array_map('intval', explode('-', $destination));

            // Même calcul que duplicateReport() : l'aperçu montre exactement ce qui sera créé
            foreach ($this->planReportDuplication($report, $targetYear, $targetMonth, $copyMode) as [$line, $targetDate]) {
                $preview = $this->createPreviewTrip($line, $targetDate->format('Y-m-d'));
                $preview['amount'] = $this->recalculatedAmount($line);
                $previewTrips[] = $preview;
            }
        }

        // Trier les trajets par date ascendante
        usort($previewTrips, function($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        return $previewTrips;
    }

    /**
     * Lundis des semaines cibles (hors semaine source).
     *
     * @return list<DateTime>
     */
    private function getTargetMondays(DateTime $sourceMonday, string $destination, Report $report): array
    {
        if ($destination === 'next_week') {
            return [(clone $sourceMonday)->modify('+7 days')];
        }

        if ($destination !== 'full_month') {
            return [];
        }

        // Toutes les semaines qui touchent le mois du rapport
        $monthStart = DateTime::createFromInterface($report->getStartDate() ?? $sourceMonday)->modify('first day of this month');
        $monthEnd = (clone $monthStart)->modify('last day of this month');

        $mondays = [];
        for ($monday = $this->mondayOf($monthStart); $monday <= $monthEnd; $monday = (clone $monday)->modify('+7 days')) {
            if ($monday != $sourceMonday) {
                $mondays[] = $monday;
            }
        }

        return $mondays;
    }

    private function mondayOf(\DateTimeInterface $date): DateTime
    {
        return DateTime::createFromInterface($date)->setTime(0, 0)->modify('monday this week');
    }

    private function isDateInReportMonth(DateTime $date, Report $report): bool
    {
        $reportStart = $report->getStartDate();
        $reportEnd = $report->getEndDate();

        return $date >= $reportStart && $date <= $reportEnd;
    }

    /**
     * @return list<PreviewTrip>
     */
    private function duplicateToWholeWeek(ReportLine $trip, \DateTimeInterface $originalDate): array
    {
        $originalDate = DateTime::createFromInterface($originalDate);
        $previewTrips = [];
        $startOfWeek = (clone $originalDate)->modify('this week monday');
        $originalDayOfWeek = (int)$originalDate->format('N'); // Jour de la semaine du trajet source (1-7)

        // Parcourir chaque jour de la semaine (lundi à samedi)
        for ($day = 0; $day < 6; $day++) { // 0=lundi, 5=samedi
            $targetDate = (clone $startOfWeek)->modify("+{$day} days");
            $currentDayOfWeek = (int)$targetDate->format('N');

            // Exclure le dimanche (7) et le jour du trajet source
            if ($currentDayOfWeek !== 7 && $currentDayOfWeek !== $originalDayOfWeek) {
                $previewTrips[] = $this->createPreviewTrip($trip, $targetDate->format('Y-m-d'));
            }
        }

        return $previewTrips;
    }

    /**
     * @return list<PreviewTrip>
     */
    private function duplicateToAllWeeksSameDay(ReportLine $trip, \DateTimeInterface $originalDate, Report $report): array
    {
        $originalDate = DateTime::createFromInterface($originalDate);
        $previewTrips = [];
        $dayOfWeek = (int)$originalDate->format('N');
        $originalDateString = $originalDate->format('Y-m-d');
        $startOfMonth = (clone $originalDate)->modify('first day of this month');
        $endOfMonth = (clone $originalDate)->modify('last day of this month');

        $period = new \DatePeriod($startOfMonth, new \DateInterval('P1D'), $endOfMonth->modify('+1 day'));
        foreach ($period as $currentDate) {
            if ((int)$currentDate->format('N') === $dayOfWeek) {
                $currentDateString = $currentDate->format('Y-m-d');
                if ($currentDateString !== $originalDateString) {
                    $previewTrips[] = $this->createPreviewTrip($trip, $currentDateString);
                }
            }
        }

        return $previewTrips;
    }

    // Dupliquer le trajet sur tous les jours ouvrables du mois
    /**
     * @return list<PreviewTrip>
     */
    private function duplicateToAllWorkingDays(ReportLine $trip, \DateTimeInterface $originalDate, Report $report): array
    {
        $originalDate = DateTime::createFromInterface($originalDate);
        $previewTrips = [];
        $originalDateString = $originalDate->format('Y-m-d');
        $startOfMonth = (clone $originalDate)->modify('first day of this month');
        $endOfMonth = (clone $originalDate)->modify('last day of this month');

        $period = new \DatePeriod($startOfMonth, new \DateInterval('P1D'), $endOfMonth->modify('+1 day'));
        foreach ($period as $currentDate) {
            $dayOfWeek = (int)$currentDate->format('N');
            $currentDateString = $currentDate->format('Y-m-d');
            if ($dayOfWeek <= 6 && $currentDateString !== $originalDateString) {
                $previewTrips[] = $this->createPreviewTrip($trip, $currentDateString);
            }
        }

        return $previewTrips;
    }

    /**
     * Associe chaque trajet du rapport source à sa date dans le mois cible.
     * Source unique pour l'aperçu et pour la duplication réelle.
     *
     * - day_for_day : même numéro de jour ; les jours absents du mois cible
     *   (ex. 31 → avril) sont ignorés plutôt qu'empilés sur le dernier jour.
     * - week_for_week (défaut) : on part de chaque jour du mois cible et on y
     *   copie les trajets du même jour de semaine, de même rang, dans le mois
     *   source (2e mardi → 2e mardi). Si ce rang n'existe pas dans la source
     *   (5e mercredi), on reprend le dernier mercredi de la source : la fin du
     *   mois cible est ainsi toujours couverte.
     *
     * @return list<array{0: ReportLine, 1: \DateTime}> triés par date
     */
    public function planReportDuplication(Report $sourceReport, int $targetYear, int $targetMonth, ?string $copyMode = null): array
    {
        $firstDayOfTarget = new DateTime(sprintf('%04d-%02d-01', $targetYear, $targetMonth));
        $daysInTarget = (int) $firstDayOfTarget->format('t');

        // Trajets source regroupés par date
        $linesByDate = [];
        foreach ($sourceReport->getLines() as $line) {
            $date = $line->getTravelDate();
            if ($date !== null) {
                $linesByDate[$date->format('Y-m-d')][] = $line;
            }
        }
        ksort($linesByDate);

        if ($linesByDate === []) {
            return [];
        }

        $plan = [];

        if ($copyMode === 'day_for_day') {
            foreach ($linesByDate as $date => $lines) {
                $day = (int) substr($date, 8, 2);
                if ($day > $daysInTarget) {
                    continue;
                }
                foreach ($lines as $line) {
                    $plan[] = [$line, (clone $firstDayOfTarget)->setDate($targetYear, $targetMonth, $day)];
                }
            }

            return $plan;
        }

        // week_for_week : dates du mois source par jour de semaine (1-7), dans l'ordre
        $sourceStart = $sourceReport->getStartDate() !== null
            ? DateTime::createFromInterface($sourceReport->getStartDate())->modify('first day of this month')
            : new DateTime(array_key_first($linesByDate).' first day of this month');
        $sourceStart->setTime(0, 0);
        $daysInSource = (int) $sourceStart->format('t');

        $sourceDatesByWeekday = [];
        for ($day = 1; $day <= $daysInSource; $day++) {
            $date = (clone $sourceStart)->setDate((int) $sourceStart->format('Y'), (int) $sourceStart->format('m'), $day);
            $sourceDatesByWeekday[(int) $date->format('N')][] = $date->format('Y-m-d');
        }

        for ($day = 1; $day <= $daysInTarget; $day++) {
            $targetDate = (clone $firstDayOfTarget)->setDate($targetYear, $targetMonth, $day);
            $weekday = (int) $targetDate->format('N');
            $rank = (int) ceil($day / 7); // 1er, 2e… lundi du mois

            $candidates = $sourceDatesByWeekday[$weekday];
            $sourceDate = $candidates[min($rank, count($candidates)) - 1];

            foreach ($linesByDate[$sourceDate] ?? [] as $line) {
                $plan[] = [$line, clone $targetDate];
            }
        }

        return $plan;
    }

    /**
     * Montant du trajet avec le barème actuel du véhicule (comme à la création
     * réelle), à défaut le montant du trajet source.
     */
    private function recalculatedAmount(ReportLine $line): ?string
    {
        $rate = $line->getVehicule()?->getScale()?->getRate();

        if ($rate === null) {
            return $line->getAmount();
        }

        return (string) round($rate * $line->getKmTotal(), 2);
    }

    /**
     * @return PreviewTrip
     */
    private function createPreviewTrip(ReportLine $trip, string $targetDate): array
    {
        return [
            'date' => $targetDate,
            'start' => $trip->getStartAdress(),
            'end' => $trip->getEndAdress(),
            'formattedStart' => $trip->formatAddressWithName($trip->getStartAdress()),
            'formattedEnd' => $trip->formatAddressWithName($trip->getEndAdress()),
            'km' => $trip->getKm(),
            'km_total' => $trip->getKmTotal(),
            'is_return' => $trip->getIsReturn(),
            'vehicule_id' => $trip->getVehicule()->getId(),
            'amount' => $trip->getAmount(),
            'comment' => $trip->getComment(),
        ];
    }

    private function findExistingReportForPeriod(Report $sourceReport, int $targetYear, int $targetMonth): ?Report
    {
        $startDate = new \DateTime(sprintf('%04d-%02d-01', $targetYear, $targetMonth));

        return $this->entityManager->getRepository(Report::class)->findOneBy([
            'user' => $sourceReport->getUser(),
            'start_date' => $startDate,
        ]);
    }

    public function duplicateReport(Report $sourceReport, string $targetPeriod, ?string $copyMode = null): Report
    {
        [$year, $month] = explode('-', $targetPeriod);
        $targetYear = (int) $year;
        $targetMonth = (int) $month;

        $existingReport = $this->findExistingReportForPeriod($sourceReport, $targetYear, $targetMonth);

        if ($existingReport !== null) {
            throw new \LogicException(sprintf(
                'Un rapport existe déjà pour %02d/%04d.',
                $targetMonth,
                $targetYear
            ));
        }

        $newReport = new Report();

        // Définir la nouvelle période via start_date et end_date
        $startDate = new \DateTime("first day of $targetYear-$targetMonth");
        $endDate = new \DateTime("last day of $targetYear-$targetMonth");
        $newReport->setStartDate($startDate);
        $newReport->setEndDate($endDate);
        $newReport->setUser($sourceReport->getUser());
        $newReport->calculateKm();
        $newReport->calculateTotal();
        $this->entityManager->persist($newReport);
        $this->entityManager->flush();

        /* Clone des lignes (même calcul de dates que l'aperçu) */
        foreach ($this->planReportDuplication($sourceReport, $targetYear, $targetMonth, $copyMode) as [$line, $targetDate]) {
            $newLine = new ReportLine();
            $newLine->setKm($line->getKm());
            $newLine->setIsReturn($line->getIsReturn());
            $newLine->setKmTotal($line->getKmTotal());
            $newLine->setStartAdress($line->getStartAdress());
            $newLine->setEndAdress($line->getEndAdress());
            $newLine->setComment($line->getComment());
            $newLine->setVehicule($line->getVehicule());
            $newLine->setTravelDate($targetDate);
            // Barème actuel du véhicule, montant recalculé
            $newLine->setScale($newLine->getVehicule()->getScale());
            $newLine->calculateAmount();
            $newLine->setReport($newReport);

            $this->entityManager->persist($newLine);
        }

        $this->entityManager->flush();

        if ($this->entityManager->contains($newReport)) {
            $this->entityManager->refresh($newReport); 
        }

        $this->dispatcher->dispatch(new AfterEntityUpdatedEvent($newReport));

        return $newReport;
    }

}
