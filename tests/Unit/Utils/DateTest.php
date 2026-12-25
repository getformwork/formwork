<?php

namespace Formwork\Tests\Unit\Utils;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Formwork\Tests\TestCase;
use Formwork\Translations\Translation;
use Formwork\Utils\Date;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Date::class)]
final class DateTest extends TestCase
{
    /**
     * @var array<string, list<string>|string>
     */
    private array $translation = [
        'date.distance.ago'     => '%s fa',
        'date.distance.in'      => 'tra %s',
        'date.duration.days'    => ['giorno', 'giorni'],
        'date.duration.hours'   => ['ora', 'ore'],
        'date.duration.minutes' => ['minuto', 'minuti'],
        'date.duration.months'  => ['mese', 'mesi'],
        'date.duration.seconds' => ['secondo', 'secondi'],
        'date.duration.weeks'   => ['settimana', 'settimane'],
        'date.duration.years'   => ['anno', 'anni'],
        'date.months.long'      => ['Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'],
        'date.months.short'     => ['Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'],
        'date.now'              => 'adesso',
        'date.weekdays.long'    => ['Domenica', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato'],
        'date.weekdays.short'   => ['Dom', 'Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab'],
    ];

    public function testToTimestampAcceptsSeveralFormats(): void
    {
        $this->assertSame(1869436800, Date::toTimestamp('2029-03-29', 'Y-m-d'));
        $this->assertSame(1869436800, Date::toTimestamp('29/03/2029', ['Y-m-d', 'd/m/Y']));
        $this->assertSame(1869436800, Date::toTimestamp('2029-03-29', ''));
    }

    public function testToTimestampRejectsInvalidDates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid date "invalid-date"');
        Date::toTimestamp('invalid-date', 'Y-m-d');
    }

    #[DataProvider('impossibleDateProvider')]
    public function testToTimestampRejectsDatesThatDoNotExist(string $date): void
    {
        $this->expectException(InvalidArgumentException::class);

        Date::toTimestamp($date, 'Y-m-d');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function impossibleDateProvider(): iterable
    {
        yield 'month out of range' => ['2024-13-01'];
        yield 'day out of range' => ['2024-01-32'];
        yield 'both out of range' => ['2024-13-45'];
        yield 'February 30th' => ['2024-02-30'];
        yield 'February 29th of a common year' => ['2023-02-29'];
        yield 'April 31st' => ['2024-04-31'];
    }

    public function testToTimestampAcceptsLeapDays(): void
    {
        $this->assertSame(1709164800, Date::toTimestamp('2024-02-29', 'Y-m-d'));
    }

    public function testToTimestampTreatsDatesAsUtc(): void
    {
        $this->assertSame(0, Date::toTimestamp('1970-01-01', 'Y-m-d'));
        $this->assertSame(86_400, Date::toTimestamp('1970-01-02', 'Y-m-d'));
    }

    public function testToTimestampErrorMentionsTheInvalidDate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid date "abc"');
        Date::toTimestamp('abc', 'Y-m-d');
    }

    public function testToTimestampTriesEveryFormatBeforeFailing(): void
    {
        $this->assertSame(1869436800, Date::toTimestamp('29/03/2029', ['Y-m-d', 'd/m/Y', 'm.d.Y']));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid date "29.03.2029-extra"');
        Date::toTimestamp('29.03.2029-extra', ['Y-m-d', 'd/m/Y']);
    }

    public function testFormatsAreConvertedToPatterns(): void
    {
        $this->assertSame('YYYY-MM-DD', Date::formatToPattern('Y-m-d'));
        $this->assertSame('DD/MM/YYYY hh:mm:ss', Date::formatToPattern('d/m/Y H:i:s'));
        $this->assertSame('DD/MM/YYYY [at] hh:mm:ss', Date::formatToPattern('d/m/Y \a\t H:i:s'));
    }

    public function testPatternsAreConvertedToFormats(): void
    {
        $this->assertSame('Y-m-d', Date::patternToFormat('YYYY-MM-DD'));
        $this->assertSame('d/m/Y H:i:s', Date::patternToFormat('DD/MM/YYYY hh:mm:ss'));
        $this->assertSame('l d F Y \a\t h:i:s A \o\' \c\l\o\c\k', Date::patternToFormat('DDDD DD MMMM YYYY [at] HH:mm:ss A [o\' clock]'));
    }

    public function testMonthsAndWeekdaysAreTranslated(): void
    {
        $dateTime = new DateTime('2029-03-29 15:30:00');

        $translation = new Translation('it', $this->translation);

        $this->assertSame('Gio, 29 Mar 2029 15:30:00 +0000', Date::formatDateTime(new DateTime('2029-03-29 15:30:00'), 'r', $translation));
        $this->assertSame('Giovedì 29 Marzo 2029', Date::formatDateTime($dateTime, 'l d F Y', $translation));
    }

    public function testFormatAcceptsImmutableDateTimesAndPreservesTheirTimeZone(): void
    {
        $translation = new Translation('it', $this->translation);
        $dateTime = new DateTimeImmutable('2029-03-29 15:30:00', new DateTimeZone('Europe/Rome'));

        $this->assertSame('Gio, 29 Mar 2029 15:30:00 +0200', Date::formatDateTime($dateTime, 'r', $translation));
        $this->assertSame('15:30', Date::formatDateTime($dateTime, 'H:i', $translation));
    }

    public function testFormatDoesNotModifyTheGivenDateTime(): void
    {
        $translation = new Translation('it', $this->translation);
        $dateTime = new DateTimeImmutable('2029-03-29 15:30:00');

        Date::formatDateTime($dateTime, 'l d F Y', $translation);

        $this->assertSame('2029-03-29 15:30:00', $dateTime->format('Y-m-d H:i:s'));
    }

    public function testFormatDistanceAcceptsImmutableDateTimes(): void
    {
        $translation = new Translation('it', $this->translation);

        $this->assertSame('5 giorni fa', Date::formatDateTimeAsDistance(new DateTimeImmutable('@' . (time() - 5 * 86400)), $translation));
        $this->assertSame('tra 3 ore', Date::formatDateTimeAsDistance(new DateTimeImmutable('@' . (time() + 3 * 3600)), $translation));
    }

    public function testTimestampsAreFormattedLikeDates(): void
    {
        $translation = new Translation('it', $this->translation);

        $this->assertSame('Gio, 29 Mar 2029 10:10:00 +0000', Date::formatTimestamp(1869473400, 'r', $translation));
        $this->assertSame('Giovedì 29 Marzo 2029', Date::formatTimestamp(1869473400, 'l d F Y', $translation));
    }

    public function testFormatWithTimestampUsesDefaultTimeZone(): void
    {
        $translation = new Translation('it', $this->translation);

        $previous = date_default_timezone_get();
        date_default_timezone_set('Europe/Rome');

        try {
            $this->assertSame('Gio, 29 Mar 2029 12:10:00 +0200', Date::formatTimestamp(1869473400, 'r', $translation));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testDistancesAreTranslated(): void
    {
        $translation = new Translation('it', $this->translation);

        $now = time();

        $this->assertSame('adesso', Date::formatDateTimeAsDistance(new DateTime('@' . $now), $translation));
        $this->assertSame('5 giorni fa', Date::formatDateTimeAsDistance(new DateTime('@' . ($now - 5 * 86400)), $translation));
        $this->assertSame('tra 3 ore', Date::formatDateTimeAsDistance(new DateTime('@' . ($now + 3 * 3600)), $translation));
    }

    public function testFormatDistanceWithTimestamp(): void
    {
        $translation = new Translation('it', $this->translation);

        $now = time();

        $this->assertSame('adesso', Date::formatTimestampAsDistance($now, $translation));
        $this->assertSame('2 mesi fa', Date::formatTimestampAsDistance($now - 60 * 86400, $translation));
        $this->assertSame('tra 10 minuti', Date::formatTimestampAsDistance($now + 10 * 60, $translation));
    }

    #[DataProvider('dateErrorProvider')]
    public function testDateErrorsDescribeEachProblemWithItsPositions(string $date, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        Date::toTimestamp($date, 'Y-m-d');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dateErrorProvider(): iterable
    {
        yield 'warning' => ['2024-02-30', 'Invalid date "2024-02-30": the parsed date was invalid at position 11'];
        yield 'error' => ['2024-13-01', 'Invalid date "2024-13-01": unexpected character at position 6'];
        yield 'repeated error' => ['!!', 'Invalid date "!!": unexpected character at position 0, 1'];
    }

    public function testShortMonthsAndWeekdaysAreTranslated(): void
    {
        $translation = new Translation('it', $this->translation);

        $this->assertSame('Mar 01 Mag 2029', Date::formatDateTime(new DateTime('2029-05-01'), 'D d M Y', $translation));
    }

    public function testSingleUnitDistancesUseTheSingularForm(): void
    {
        $translation = new Translation('it', $this->translation);

        $this->assertSame('1 ora fa', Date::formatTimestampAsDistance(time() - 3600, $translation));
    }

    public function testToTimestampWithoutFormatsParsesTheDateFreely(): void
    {
        $this->assertSame(1861920000, Date::toTimestamp('2029-01-01', []));
    }
}
