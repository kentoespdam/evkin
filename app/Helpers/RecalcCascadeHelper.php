<?php

namespace App\Helpers;

use App\Jobs\HitungJob;
use App\Models\Transaksi\LockTransaksiInputs;
use App\Models\Transaksi\TransaksiInputs;

class RecalcCascadeHelper
{
    /**
     * Dispatch HitungJob cascading from startMonth to the latest unlocked active month in the year.
     * If December is recalculated, also triggers cascade for January of the following year if active.
     */
    public static function dispatchFrom(int $year, int $startMonth): void
    {
        $lastUnlockedMonth = self::getLastUnlockedMonth($year, $startMonth);

        for ($month = $startMonth; $month <= $lastUnlockedMonth; $month++) {
            HitungJob::dispatch($year, $month)
                ->delay(now()->addSeconds(($month - $startMonth) * 2));
        }

        // If December is recalculated, check if January of next year exists and is not locked
        if ($startMonth === 12 || $lastUnlockedMonth === 12) {
            $nextYear = $year + 1;
            $hasJanuaryNextYear = TransaksiInputs::where('year', $nextYear)
                ->where('month', 1)
                ->where('is_baseline', false)
                ->exists();

            if ($hasJanuaryNextYear) {
                $isJanuaryLocked = LockTransaksiInputs::where('year', $nextYear)
                    ->where('month', 1)
                    ->where('is_locked', true)
                    ->exists();

                if (! $isJanuaryLocked) {
                    $delayOffset = ($lastUnlockedMonth - $startMonth + 1) * 2;
                    self::dispatchNextYearFromJanuary($nextYear, $delayOffset);
                }
            }
        }
    }

    /**
     * Dispatch cascade for the following year starting from January.
     */
    private static function dispatchNextYearFromJanuary(int $nextYear, int $delayOffset): void
    {
        $lastUnlockedMonth = self::getLastUnlockedMonth($nextYear, 1);

        for ($month = 1; $month <= $lastUnlockedMonth; $month++) {
            HitungJob::dispatch($nextYear, $month)
                ->delay(now()->addSeconds($delayOffset + ($month - 1) * 2));
        }
    }

    /**
     * Determine the latest unlocked active month for the given year starting from startMonth.
     */
    public static function getLastUnlockedMonth(int $year, int $startMonth): int
    {
        $lastActiveMonth = TransaksiInputs::where('year', $year)
            ->where('is_baseline', false)
            ->max('month');

        $targetMonth = max($startMonth, (int) ($lastActiveMonth ?? $startMonth));

        // Check if there are any locked months between startMonth and targetMonth
        $firstLockedMonth = LockTransaksiInputs::where('year', $year)
            ->where('month', '>', $startMonth)
            ->where('month', '<=', $targetMonth)
            ->where('is_locked', true)
            ->min('month');

        if ($firstLockedMonth !== null) {
            return max($startMonth, $firstLockedMonth - 1);
        }

        return min(12, $targetMonth);
    }
}
