<?php

namespace App\Support;

use Carbon\Carbon;

class Format
{
    public static function money(int|float|null $amount): string
    {
        return 'Rp'.number_format($amount ?? 0, 0, ',', '.');
    }

    public static function date(mixed $date, string $format = 'd M Y'): string
    {
        return $date ? Carbon::parse($date)->locale('id')->translatedFormat($format) : "\u{2014}";
    }

    public static function customerLabel(string $name): string
    {
        return trim(preg_replace('/\b(reseller|mitra)\b/i', '', $name));
    }

    public static function eventDate(mixed $date, string $format = 'd M Y'): string
    {
        return $date ? self::date($date, $format) : 'Belum ditentukan';
    }
}
