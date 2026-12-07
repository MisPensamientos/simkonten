<?php

namespace Tests\Unit;

use App\Services\TimezoneService;
use Carbon\Carbon;
use Tests\TestCase;

class TimezoneServiceTest extends TestCase
{
    public function test_application_storage_timezone_remains_utc(): void
    {
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', TimezoneService::TIMEZONE_UTC);
        self::assertSame('Asia/Makassar', TimezoneService::TIMEZONE_WITA);
    }

    public function test_naive_datetime_input_is_treated_as_wita_then_stored_as_utc(): void
    {
        $utc = TimezoneService::toUtcFromWita('2026-09-30 10:30');

        self::assertNotNull($utc);
        self::assertSame('UTC', $utc->timezoneName);
        self::assertSame('2026-09-30 02:30:00', $utc->format('Y-m-d H:i:s'));
    }

    public function test_datetime_local_input_is_treated_as_wita(): void
    {
        $utc = TimezoneService::toUtcFromWita('2026-09-30T00:00');

        self::assertNotNull($utc);
        self::assertSame('2026-09-29 16:00:00', $utc->format('Y-m-d H:i:s'));
    }

    public function test_input_with_explicit_offset_is_honored_instead_of_assumed_wita(): void
    {
        $withOffset = TimezoneService::toUtcFromWita('2026-09-30T10:30:00+07:00');
        $zulu = TimezoneService::toUtcFromWita('2026-09-30T10:30:00Z');

        self::assertSame('2026-09-30 03:30:00', $withOffset?->format('Y-m-d H:i:s'));
        self::assertSame('2026-09-30 10:30:00', $zulu?->format('Y-m-d H:i:s'));
    }

    public function test_carbon_instance_is_converted_to_utc_without_shifting_the_instant(): void
    {
        $wita = Carbon::parse('2026-09-30 10:30:00', TimezoneService::TIMEZONE_WITA);

        $utc = TimezoneService::toUtcFromWita($wita);

        self::assertSame('UTC', $utc?->timezoneName);
        self::assertSame('2026-09-30 02:30:00', $utc?->format('Y-m-d H:i:s'));
        self::assertSame('Asia/Makassar', $wita->timezoneName);
    }

    public function test_empty_input_returns_null(): void
    {
        self::assertNull(TimezoneService::toUtcFromWita(null));
        self::assertNull(TimezoneService::toUtcFromWita(''));
        self::assertNull(TimezoneService::toWita(null));
        self::assertNull(TimezoneService::formatHumanWita(null));
        self::assertNull(TimezoneService::formatForDateTimeLocal(null));
    }

    public function test_utc_value_is_rendered_as_wita_human_text(): void
    {
        $rendered = TimezoneService::formatHumanWita(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        self::assertSame('30 Sep 2026, 00:00', $rendered);
    }

    public function test_human_wita_format_can_be_customized(): void
    {
        $rendered = TimezoneService::formatHumanWita(Carbon::parse('2026-09-29 16:00:00', 'UTC'), 'd M Y');

        self::assertSame('30 Sep 2026', $rendered);
    }

    public function test_datetime_local_format_uses_wita_clock(): void
    {
        $rendered = TimezoneService::formatForDateTimeLocal(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        self::assertSame('2026-09-30T00:00', $rendered);
    }

    public function test_wita_input_and_human_rendering_are_symmetric(): void
    {
        $storedUtc = TimezoneService::toUtcFromWita('2026-09-30T00:00');

        self::assertSame('2026-09-30T00:00', TimezoneService::formatForDateTimeLocal($storedUtc));
        self::assertSame('30 Sep 2026, 00:00', TimezoneService::formatHumanWita($storedUtc));
    }
}
