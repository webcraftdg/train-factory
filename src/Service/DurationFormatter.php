<?php

namespace App\Service;

final class DurationFormatter
{
    public static function format(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        $parts = [];

        if ($hours > 0) {
            $parts[] = $hours . ' h';
        }

        if ($minutes > 0) {
            $parts[] = $minutes . ' min';
        }

        if ($remainingSeconds > 0) {
            $parts[] = $remainingSeconds . ' s';
        }

        return empty($parts) ? '0 s' : implode(' ', $parts);
    }
}
