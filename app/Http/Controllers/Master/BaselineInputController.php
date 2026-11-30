<?php

namespace App\Http\Controllers\Master;

use App\Helpers\RecalcCascadeHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BaselineInputRequest;
use App\Http\Requests\Master\BaselinePrevRequest;
use App\Http\Resources\MasterInputsCollection;
use App\Models\Master\MasterInputs;
use App\Models\Master\MasterReports;
use App\Models\Transaksi\LockTransaksiInputs;
use App\Models\Transaksi\PerhitunganReports;
use App\Models\Transaksi\RekapInputTahunans;
use App\Models\Transaksi\TransaksiInputs;
use App\Services\Baseline\BaselinePrevExtractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BaselineInputController extends Controller
{
    public function index(Request $request): Response
    {
        $year = $request->integer('year', (int) date('Y') - 1);
        $nextYear = $year + 1;

        $masterInputs = MasterInputs::with('masterSource', 'aspect')
            ->orderBy('seq')
            ->get();

        $desemberRaw = TransaksiInputs::where('year', $year)
            ->where('month', 12)
            ->where('is_baseline', true)
            ->pluck('nilai', 'master_input_id');

        $rekapRaw = RekapInputTahunans::where('year', $year)
            ->where('is_baseline', true)
            ->pluck('nilai', 'master_input_id');

        $desemberInputs = [];
        $rekapInputs = [];
        foreach ($masterInputs as $input) {
            $desemberInputs[$input->sqid] = $desemberRaw->get($input->id, 0.0);
            $rekapInputs[$input->sqid] = $rekapRaw->get($input->id, 0.0);
        }

        // Master reports for Tab 1 (Baseline Laporan Akhir)
        $masterReports = MasterReports::with(['reportType', 'aspects'])
            ->orderBy('report_type_id')
            ->orderBy('aspect_id')
            ->orderBy('seq')
            ->orderBy('urut')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->sqid,
                'report_type_id' => $r->report_type_id,
                'report_type_name' => $r->reportType?->name ?? '-',
                'aspect_id' => $r->aspect_id,
                'aspect_name' => $r->aspects?->name ?? '-',
                'seq' => $r->seq,
                'urut' => $r->urut,
                'desc_indicator' => $r->desc_indicator,
                'desc_formula' => $r->desc_formula,
                'unit' => $r->unit,
                'weight' => (float) ($r->weight ?? 0),
                'formula' => $r->formula,
                'formula_indicator' => $r->formula_indicator,
                'with_rules' => (bool) $r->with_rules,
                'rules' => $r->rules,
            ]);

        $baselineReportsRaw = PerhitunganReports::where('year', $year)
            ->where('month', 12)
            ->where('is_baseline', true)
            ->get()
            ->keyBy('master_report_id');

        $baselineReports = [];
        foreach ($masterReports as $r) {
            // Find underlying integer ID to map from DB
            $dbReport = MasterReports::whereSqid($r['id'])->first();
            $existing = $dbReport ? $baselineReportsRaw->get($dbReport->id) : null;

            $baselineReports[$r['id']] = [
                'nilai' => $existing?->nilai,
                'nilai_indicator' => $existing?->nilai_indicator,
                'nilai_bobot' => $existing?->nilai_bobot,
            ];
        }

        // Prev tokens inputs for Tab 2
        $prevInputs = BaselinePrevExtractor::getPrevInputsWithValues($year);
        $missingPrevTokens = BaselinePrevExtractor::getMissingPrevTokens($year);

        $isBaselineConfigured = RekapInputTahunans::where('year', $year)
            ->where('is_baseline', true)
            ->exists() || PerhitunganReports::where('year', $year)->where('month', 12)->where('is_baseline', true)->exists();

        $hasActiveFutureTransactions = TransaksiInputs::where('year', $nextYear)
            ->where('is_baseline', false)
            ->exists();

        $hasNextYearLocked = LockTransaksiInputs::where('year', $nextYear)
            ->where('is_locked', true)
            ->exists();

        $isLocked = LockTransaksiInputs::where('year', $year)
            ->where('month', 12)
            ->where('is_locked', true)
            ->exists();

        return Inertia::render('master/baseline/index', [
            'year' => $year,
            'inputs' => new MasterInputsCollection($masterInputs),
            'desemberNilais' => $desemberInputs,
            'rekapNilais' => $rekapInputs,
            'masterReports' => $masterReports,
            'baselineReports' => $baselineReports,
            'prevInputs' => $prevInputs,
            'missingPrevTokens' => $missingPrevTokens,
            'isBaselineConfigured' => $isBaselineConfigured,
            'isLocked' => $isLocked,
            'canEdit' => ! $hasActiveFutureTransactions,
            'canEditReports' => ! TransaksiInputs::where('year', $year)->where('is_baseline', false)->exists(),
            'canEditPrev' => ! $hasNextYearLocked,
            'hasNextYearLocked' => $hasNextYearLocked,
        ]);
    }

    public function storePrev(BaselinePrevRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $year = $validated['year'];
        $nextYear = $year + 1;

        if (LockTransaksiInputs::where('year', $nextYear)->where('is_locked', true)->exists()) {
            return redirect()->back()->with(
                'error',
                "Tahun {$nextYear} memiliki periode yang terkunci. Parameter pembanding tidak dapat diubah."
            );
        }

        DB::transaction(function () use ($validated, $year) {
            $masterInputs = MasterInputs::whereIn('id', $validated['master_input_ids'])
                ->get()
                ->keyBy('id');

            $periode = sprintf('%04d-12-01', $year);
            $transaksiData = [];
            $idsToKeep = [];

            foreach ($validated['master_input_ids'] as $index => $masterInputId) {
                $masterInput = $masterInputs->get($masterInputId);
                if (! $masterInput) {
                    continue;
                }

                $nilai = $validated['nilais'][$index] ?? null;
                if ($nilai === null || $nilai === '') {
                    continue;
                }

                $transaksiData[] = [
                    'periode' => $periode,
                    'year' => $year,
                    'month' => 12,
                    'master_input_id' => $masterInputId,
                    'nilai' => (float) $nilai,
                    'is_baseline' => true,
                    'is_locked' => true,
                ];

                $idsToKeep[] = $masterInputId;
            }

            // Remove baseline prev records not included or cleared
            $deleteQuery = TransaksiInputs::where('year', $year)
                ->where('month', 12)
                ->where('is_baseline', true)
                ->whereIn('master_input_id', $validated['master_input_ids']);

            if (! empty($idsToKeep)) {
                $deleteQuery->whereNotIn('master_input_id', $idsToKeep);
            }

            $deleteQuery->delete();

            if (! empty($transaksiData)) {
                TransaksiInputs::upsert(
                    $transaksiData,
                    ['master_input_id', 'year', 'month'],
                    ['periode', 'nilai', 'is_baseline', 'is_locked']
                );
            }

            LockTransaksiInputs::updateOrCreate(
                ['year' => $year, 'month' => 12],
                ['is_locked' => true]
            );
        });

        // If next year already has active transactions, cascade recalculate from month 1
        if (TransaksiInputs::where('year', $nextYear)->where('is_baseline', false)->exists()) {
            RecalcCascadeHelper::dispatchFrom($nextYear, 1);
        }

        return redirect()->route('master.baseline', ['year' => $year])
            ->with('success', "Berhasil menyimpan parameter pembanding _Prev untuk Desember {$year}.");
    }

    public function store(BaselineInputRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $year = $validated['year'];
        $nextYear = $year + 1;

        if (TransaksiInputs::where('year', $nextYear)->where('is_baseline', false)->exists()) {
            return redirect()->back()->with(
                'error',
                "Tahun {$nextYear} sudah memiliki transaksi aktif. Setup baseline tidak dapat diubah."
            );
        }

        DB::transaction(function () use ($validated, $year) {
            $masterInputs = MasterInputs::whereIn('id', $validated['master_input_ids'])
                ->get()
                ->keyBy('id');

            $periode = sprintf('%04d-12-01', $year);
            $transaksiData = [];
            $rekapData = [];

            foreach ($validated['master_input_ids'] as $index => $masterInputId) {
                $masterInput = $masterInputs->get($masterInputId);
                if (! $masterInput) {
                    continue;
                }

                $desemberNilai = $validated['desember_nilais'][$index] ?? null;
                $rekapNilai = $validated['rekap_nilais'][$index] ?? null;

                if ($desemberNilai !== null) {
                    $transaksiData[] = [
                        'periode' => $periode,
                        'year' => $year,
                        'month' => 12,
                        'master_input_id' => $masterInputId,
                        'nilai' => (float) $desemberNilai,
                        'is_baseline' => true,
                        'is_locked' => true,
                    ];
                }

                if ($rekapNilai !== null) {
                    $rekapData[] = [
                        'seq' => $masterInput->seq ?? ($index + 1),
                        'kode' => $masterInput->kode,
                        'description' => $masterInput->description ?? '',
                        'satuan' => $masterInput->satuan ?? '',
                        'master_source_id' => $masterInput->master_source_id,
                        'master_input_id' => $masterInputId,
                        'year' => $year,
                        'nilai' => (float) $rekapNilai,
                        'is_baseline' => true,
                    ];
                }
            }

            if (! empty($transaksiData)) {
                TransaksiInputs::upsert(
                    $transaksiData,
                    ['master_input_id', 'year', 'month'],
                    ['periode', 'nilai', 'is_baseline', 'is_locked']
                );
            }

            if (! empty($rekapData)) {
                RekapInputTahunans::upsert(
                    $rekapData,
                    ['master_input_id', 'year'],
                    ['seq', 'kode', 'description', 'satuan', 'master_source_id', 'nilai', 'is_baseline']
                );
            }

            LockTransaksiInputs::updateOrCreate(
                ['year' => $year, 'month' => 12],
                ['is_locked' => true]
            );
        });

        return redirect()->route('master.baseline', ['year' => $year])
            ->with('success', "Baseline tahun {$year} berhasil disimpan.");
    }
}
