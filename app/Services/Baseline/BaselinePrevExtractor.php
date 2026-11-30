<?php

namespace App\Services\Baseline;

use App\Models\Master\MasterInputs;
use App\Models\Master\MasterReports;
use App\Models\Transaksi\TransaksiInputs;
use Illuminate\Support\Collection;

class BaselinePrevExtractor
{
    /**
     * Extract unique kode list that has '_Prev' in master_reports formula.
     *
     * @return array<string, array{kode: string, report_names: array<string>}>
     */
    public static function extractPrevTokens(): array
    {
        $reports = MasterReports::select(['id', 'desc_indicator', 'formula'])->get();
        $prevMap = [];

        foreach ($reports as $report) {
            $formula = $report->formula ?? '';
            if (! str_contains($formula, '_Prev')) {
                continue;
            }

            $tokens = explode(' ', $formula);
            foreach ($tokens as $token) {
                $cleaned = trim($token, " \t\n\r\0\x0B()");
                if (str_ends_with($cleaned, '_Prev')) {
                    $kode = substr($cleaned, 0, -5);
                    if (! isset($prevMap[$kode])) {
                        $prevMap[$kode] = [
                            'kode' => $kode,
                            'report_names' => [],
                        ];
                    }
                    if (! in_array($report->desc_indicator, $prevMap[$kode]['report_names'], true)) {
                        $prevMap[$kode]['report_names'][] = $report->desc_indicator;
                    }
                }
            }
        }

        return $prevMap;
    }

    /**
     * Get MasterInputs matching extracted prev tokens along with current values for given year.
     */
    public static function getPrevInputsWithValues(int $year): Collection
    {
        $prevMap = self::extractPrevTokens();
        $kodes = array_keys($prevMap);

        if (empty($kodes)) {
            return collect();
        }

        $masterInputs = MasterInputs::with(['aspect.reportType', 'masterSource'])
            ->whereIn('kode', $kodes)
            ->get();

        $existingInputs = TransaksiInputs::where('year', $year)
            ->where('month', 12)
            ->whereIn('master_input_id', $masterInputs->pluck('id'))
            ->get()
            ->keyBy('master_input_id');

        return $masterInputs->map(function ($input) use ($prevMap, $existingInputs) {
            $existing = $existingInputs->get($input->id);

            return [
                'id' => $input->sqid,
                'kode' => $input->kode,
                'description' => $input->description,
                'satuan' => $input->satuan,
                'report_type_name' => $input->aspect?->reportType?->name ?? '-',
                'aspect_name' => $input->aspect?->name ?? '-',
                'used_in_reports' => $prevMap[$input->kode]['report_names'] ?? [],
                'nilai' => $existing?->nilai,
                'is_baseline' => $existing?->is_baseline ?? false,
            ];
        });
    }

    /**
     * Get missing prev tokens for a target year (month 12).
     *
     * @return array<string>
     */
    public static function getMissingPrevTokens(int $year): array
    {
        $prevMap = self::extractPrevTokens();
        $kodes = array_keys($prevMap);

        if (empty($kodes)) {
            return [];
        }

        $inputs = TransaksiInputs::where('year', $year)
            ->where('month', 12)
            ->join('master_inputs', 'master_inputs.id', '=', 'transaksi_inputs.master_input_id')
            ->whereIn('master_inputs.kode', $kodes)
            ->pluck('master_inputs.kode')
            ->all();

        return array_values(array_diff($kodes, $inputs));
    }
}
