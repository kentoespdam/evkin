<?php

namespace App\Jobs;

use App\Helpers\HitungInputTahunanHelper;
use App\Helpers\HitungPerhitunganReportsHelper;
use App\Models\Transaksi\RekapInputTahunans;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class HitungJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    private int $year;

    private int $month;

    /**
     * Create a new job instance.
     */
    public function __construct(int $year, int $month)
    {
        $this->year = $year;
        $this->month = $month;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $isBaselineYear = RekapInputTahunans::where('year', $this->year)
            ->where('is_baseline', true)
            ->exists() || (
                PerhitunganReports::where('year', $this->year)
                    ->where('month', $this->month)
                    ->where('is_baseline', true)
                    ->exists() &&
                ! TransaksiInputs::where('year', $this->year)
                    ->where('is_baseline', false)
                    ->exists()
            );

        if ($isBaselineYear) {
            Log::info("HitungJob skipped: year {$this->year} is marked as baseline.");

            return;
        }

        // First, calculate yearly input totals - must complete before reports
        HitungInputTahunanHelper::calculate($this->year);

        // Then, calculate report metrics using the yearly data
        HitungPerhitunganReportsHelper::calculate($this->year, $this->month);
    }
}
