<?php

namespace App\Services\Baseline;

use App\Models\Master\MasterReports;
use App\Models\Transaksi\LockTransaksiInputs;
use App\Models\Transaksi\PerhitunganReports;
use App\Models\Transaksi\TransaksiInputs;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BaselineReportService
{
    /**
     * Store baseline report outcomes directly into perhitungan_reports for month 12.
     *
     * @param  array<int, int>  $masterReportIds  Array of integer IDs keyed by index
     * @param  array<int, float|null>  $nilais  Array of float values keyed by index
     * @param  array<int, int|null>  $nilaiIndicators  Array of indicator scores keyed by index
     * @param  array<int, float|null>  $nilaiBobots  Array of weights keyed by index
     * @return int Number of upserted records
     */
    public function storeBaselineReports(
        int $year,
        array $masterReportIds,
        array $nilais,
        array $nilaiIndicators,
        array $nilaiBobots
    ): int {
        // Guard: Cannot store baseline if the target year already has active non-baseline transactions
        $hasActiveTransactions = TransaksiInputs::where('year', $year)
            ->where('is_baseline', false)
            ->exists();

        if ($hasActiveTransactions) {
            throw ValidationException::withMessages([
                'year' => "Tahun {$year} memiliki transaksi reguler aktif. Baseline hanya dapat diatur untuk tahun sebelum transaksi aktif dimulai.",
            ]);
        }

        $masterReports = MasterReports::whereIn('id', $masterReportIds)
            ->get()
            ->keyBy('id');

        $records = [];
        $idsToKeep = [];

        foreach ($masterReportIds as $index => $masterReportId) {
            $nilai = $nilais[$index] ?? null;
            if ($nilai === null || $nilai === '') {
                continue;
            }

            $masterReport = $masterReports->get($masterReportId);
            if (! $masterReport) {
                continue;
            }

            $numericNilai = (float) $nilai;
            $numericIndicator = isset($nilaiIndicators[$index]) && $nilaiIndicators[$index] !== '' ? (int) $nilaiIndicators[$index] : 0;
            $numericBobot = isset($nilaiBobots[$index]) && $nilaiBobots[$index] !== '' ? (float) $nilaiBobots[$index] : 0.0;

            $records[] = [
                'master_report_id' => $masterReportId,
                'year' => $year,
                'month' => 12,
                'desc_indicator' => $masterReport->desc_indicator,
                'formula' => $masterReport->formula ?? '-',
                'formula_value' => 'BASELINE',
                'nilai' => $numericNilai,
                'nilai_indicator' => $numericIndicator,
                'formula_nilai_bobot' => "( {$masterReport->weight} * {$numericIndicator} )",
                'nilai_bobot' => $numericBobot,
                'formula_archivement' => $masterReport->formula ?? '-',
                'formula_archivement_value' => 'BASELINE',
                'nilai_archivement' => $numericNilai,
                'nilai_archivement_indicator' => $numericIndicator,
                'formula_nilai_bobot_archivement' => "( {$masterReport->weight} * {$numericIndicator} )",
                'nilai_bobot_archivement' => $numericBobot,
                'is_baseline' => true,
            ];

            $idsToKeep[] = $masterReportId;
        }

        return DB::transaction(function () use ($year, $records, $idsToKeep) {
            // Delete removed baseline reports for month 12
            $deleteQuery = PerhitunganReports::where('year', $year)
                ->where('month', 12)
                ->where('is_baseline', true);

            if (! empty($idsToKeep)) {
                $deleteQuery->whereNotIn('master_report_id', $idsToKeep);
            }

            $deleteQuery->delete();

            if (! empty($records)) {
                PerhitunganReports::upsert(
                    $records,
                    ['master_report_id', 'year', 'month'],
                    [
                        'desc_indicator',
                        'formula',
                        'formula_value',
                        'nilai',
                        'nilai_indicator',
                        'formula_nilai_bobot',
                        'nilai_bobot',
                        'formula_archivement',
                        'formula_archivement_value',
                        'nilai_archivement',
                        'nilai_archivement_indicator',
                        'formula_nilai_bobot_archivement',
                        'nilai_bobot_archivement',
                        'is_baseline',
                    ]
                );
            }

            // Lock period 12 of the baseline year
            LockTransaksiInputs::updateOrCreate(
                ['year' => $year, 'month' => 12],
                ['is_locked' => true]
            );

            return count($records);
        });
    }

    /**
     * Delete all baseline reports for a target year.
     */
    public function destroyBaselineReports(int $year, ?int $reportTypeId = null): int
    {
        return DB::transaction(function () use ($year, $reportTypeId) {
            $query = PerhitunganReports::where('year', $year)
                ->where('month', 12)
                ->where('is_baseline', true);

            if ($reportTypeId) {
                $query->whereHas('masterReport', fn ($q) => $q->where('report_type_id', $reportTypeId));
            }

            return $query->delete();
        });
    }
}
