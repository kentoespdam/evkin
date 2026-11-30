<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BaselineInputRequest;
use App\Http\Resources\MasterInputsCollection;
use App\Models\Master\MasterInputs;
use App\Models\Transaksi\LockTransaksiInputs;
use App\Models\Transaksi\RekapInputTahunans;
use App\Models\Transaksi\TransaksiInputs;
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

        $isBaselineConfigured = RekapInputTahunans::where('year', $year)
            ->where('is_baseline', true)
            ->exists();

        $hasActiveFutureTransactions = TransaksiInputs::where('year', $year + 1)
            ->where('is_baseline', false)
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
            'isBaselineConfigured' => $isBaselineConfigured,
            'isLocked' => $isLocked,
            'canEdit' => ! $hasActiveFutureTransactions,
        ]);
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

                $desemberNilai = $validated['desember_nilais'][$index] ?? 0.0;
                $rekapNilai = $validated['rekap_nilais'][$index] ?? 0.0;

                $transaksiData[] = [
                    'periode' => $periode,
                    'year' => $year,
                    'month' => 12,
                    'master_input_id' => $masterInputId,
                    'nilai' => $desemberNilai,
                    'is_baseline' => true,
                    'is_locked' => true,
                ];

                $rekapData[] = [
                    'seq' => $masterInput->seq ?? ($index + 1),
                    'kode' => $masterInput->kode,
                    'description' => $masterInput->description ?? '',
                    'satuan' => $masterInput->satuan ?? '',
                    'master_source_id' => $masterInput->master_source_id,
                    'master_input_id' => $masterInputId,
                    'year' => $year,
                    'nilai' => $rekapNilai,
                    'is_baseline' => true,
                ];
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
            ->with('success', "Setup baseline tahun {$year} berhasil disimpan dan dikunci.");
    }
}
