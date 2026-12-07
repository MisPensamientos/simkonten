<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class TimezoneService
{
    /**
     * Zona waktu pengguna aplikasi SIMKONTEN (WITA / UTC+8).
     */
    public const TIMEZONE_WITA = 'Asia/Makassar';

    /**
     * Zona waktu penyimpanan database (UTC).
     */
    public const TIMEZONE_UTC = 'UTC';

    /**
     * Konversi input datetime dari user (WITA) ke Carbon UTC untuk penyimpanan database.
     */
    public static function toUtcFromWita(string|CarbonInterface|null $value): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->setTimezone(self::TIMEZONE_UTC);
        }

        $trimmed = trim($value);

        if (preg_match('/[Z+-]\d{2}:?\d{2}$/i', $trimmed)) {
            return Carbon::parse($trimmed)->setTimezone(self::TIMEZONE_UTC);
        }

        return Carbon::parse($trimmed, self::TIMEZONE_WITA)->setTimezone(self::TIMEZONE_UTC);
    }

    /**
     * Konversi datetime UTC dari database ke Carbon WITA untuk presentasi UI.
     */
    public static function toWita(string|CarbonInterface|null $value): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->setTimezone(self::TIMEZONE_WITA);
        }

        return Carbon::parse(trim($value), self::TIMEZONE_UTC)->setTimezone(self::TIMEZONE_WITA);
    }

    /**
     * Format nilai datetime UTC ke string format datetime-local HTML (YYYY-MM-DDTHH:mm) dalam WITA.
     */
    public static function formatForDateTimeLocal(string|CarbonInterface|null $value): ?string
    {
        $wita = self::toWita($value);

        return $wita?->format('Y-m-d\TH:i');
    }

    /**
     * Format nilai datetime UTC ke representasi teks human WITA.
     */
    public static function formatHumanWita(string|CarbonInterface|null $value, string $format = 'd M Y, H:i'): ?string
    {
        $wita = self::toWita($value);

        return $wita?->format($format);
    }
}
