<?php

namespace App\Tests\Service;

use App\Entity\Report;
use App\Entity\User;
use App\Entity\Vehicule;
use App\Service\CalendarReportImporter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class CalendarReportImporterTest extends TestCase
{
    private string $previousTimeZone;

    protected function setUp(): void
    {
        $this->previousTimeZone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimeZone);
    }

    /**
     * @dataProvider provideCalendars
     *
     * @param list<string>                $events
     * @param list<array{string, string}> $expectedTrips date et adresse d'arrivée
     */
    public function testPreviewTripsForNovember(array $events, array $expectedTrips, int $expectedUnrecognized = 0): void
    {
        $preview = $this->preview($events);

        $trips = array_map(
            static fn (array $trip): array => [$trip['date'], $trip['end']],
            $preview['trips']
        );

        self::assertSame($expectedTrips, $trips);
        self::assertSame($expectedUnrecognized, $preview['unrecognized_count']);
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: list<array{string, string}>, 2?: int}>
     */
    public static function provideCalendars(): iterable
    {
        yield 'série du soir commencée avant la période' => [
            [<<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20260914T183000
                DTEND;TZID=Europe/Paris:20260914T193000
                RRULE:FREQ=WEEKLY
                ICS],
            [
                ['2026-11-02', 'Lyon'],
                ['2026-11-09', 'Lyon'],
                ['2026-11-16', 'Lyon'],
                ['2026-11-23', 'Lyon'],
                ['2026-11-30', 'Lyon'],
            ],
        ];

        yield 'série commencée dans la période et finissant après minuit' => [
            [<<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20261117T230000
                DTEND;TZID=Europe/Paris:20261118T003000
                RRULE:FREQ=WEEKLY
                ICS],
            [['2026-11-17', 'Lyon'], ['2026-11-24', 'Lyon']],
        ];

        yield 'occurrence supprimée et occurrence déplacée' => [
            [
                <<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20261102T180000
                DTEND;TZID=Europe/Paris:20261102T190000
                RRULE:FREQ=WEEKLY
                EXDATE;TZID=Europe/Paris:20261109T180000
                ICS,
                <<<ICS
                UID:serie
                LOCATION:Paris
                RECURRENCE-ID;TZID=Europe/Paris:20261116T180000
                DTSTART;TZID=Europe/Paris:20261117T180000
                DTEND;TZID=Europe/Paris:20261117T190000
                ICS,
            ],
            [
                ['2026-11-02', 'Lyon'],
                ['2026-11-17', 'Paris'],
                ['2026-11-23', 'Lyon'],
                ['2026-11-30', 'Lyon'],
            ],
        ];

        yield 'série avec date de fin' => [
            [<<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20261005T180000
                DTEND;TZID=Europe/Paris:20261005T190000
                RRULE:FREQ=WEEKLY;UNTIL=20261109T170000Z
                ICS],
            [['2026-11-02', 'Lyon'], ['2026-11-09', 'Lyon']],
        ];

        yield 'série terminée avant la période' => [
            [<<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20260105T180000
                RRULE:FREQ=WEEKLY;COUNT=3
                ICS],
            [],
        ];

        yield 'série de journées entières' => [
            [<<<ICS
                UID:serie
                LOCATION:Lyon
                DTSTART;VALUE=DATE:20261001
                DTEND;VALUE=DATE:20261002
                RRULE:FREQ=MONTHLY
                ICS],
            [['2026-11-01', 'Lyon']],
        ];

        yield 'occurrence modifiée sans événement maître' => [
            [<<<ICS
                UID:orpheline
                LOCATION:Lyon
                RECURRENCE-ID;TZID=Europe/Paris:20261110T180000
                DTSTART;TZID=Europe/Paris:20261110T180000
                DTEND;TZID=Europe/Paris:20261110T190000
                ICS],
            [['2026-11-10', 'Lyon']],
        ];

        yield 'règle illisible : date d\'origine conservée' => [
            [
                <<<ICS
                UID:invalide
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20261102T180000
                RRULE:FREQ=BIDON
                ICS,
                <<<ICS
                UID:valide
                LOCATION:Paris
                DTSTART;TZID=Europe/Paris:20261103T180000
                ICS,
            ],
            [['2026-11-02', 'Lyon'], ['2026-11-03', 'Paris']],
        ];

        yield 'événement simple le dernier soir de la période' => [
            [<<<ICS
                UID:simple
                LOCATION:Lyon
                DTSTART;TZID=Europe/Paris:20261130T233000
                DTEND;TZID=Europe/Paris:20261130T235900
                ICS],
            [['2026-11-30', 'Lyon']],
        ];

        yield 'événement UTC daté au jour local' => [
            [<<<ICS
                UID:utc
                LOCATION:Lyon
                DTSTART:20261110T233000Z
                DTEND:20261110T235900Z
                ICS],
            [['2026-11-11', 'Lyon']],
        ];

        yield 'série sans lieu : chaque occurrence est non reconnue' => [
            [<<<ICS
                UID:serie
                DTSTART;TZID=Europe/Paris:20261117T180000
                RRULE:FREQ=WEEKLY
                ICS],
            [],
            2,
        ];
    }

    /**
     * @param list<string> $events
     *
     * @return array{trips: list<array<string, mixed>>, unrecognized_count: int}
     */
    private function preview(array $events): array
    {
        $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Mileo//Tests//FR\n";

        foreach ($events as $event) {
            $ics .= "BEGIN:VEVENT\nDTSTAMP:20260101T000000Z\n".$event."\nEND:VEVENT\n";
        }

        $ics = str_replace("\n", "\r\n", $ics."END:VCALENDAR\n");

        $user = new User();
        $user->addVehicule((new Vehicule())->setIsDefault(true));

        $report = new Report();
        $report->setUser($user);
        $report->setStartDate(new \DateTime('2026-11-01'));
        $report->setEndDate(new \DateTime('2026-11-30'));

        $importer = new CalendarReportImporter(
            new MockHttpClient(new MockResponse($ics)),
            $this->createMock(EntityManagerInterface::class)
        );

        return $importer->previewTrips(
            $report,
            CalendarReportImporter::MODE_RETURN,
            'Dijon',
            'https://calendar.example.test/calendar.ics'
        );
    }
}
