<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BaselineReportRequest;
use App\Services\Baseline\BaselineReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BaselineReportController extends Controller
{
    public function store(BaselineReportRequest $request, BaselineReportService $service): RedirectResponse
    {
        $validated = $request->validated();

        $count = $service->storeBaselineReports(
            $validated['year'],
            $validated['master_report_ids'],
            $validated['nilais'],
            $validated['nilai_indicators'] ?? [],
            $validated['nilai_bobots'] ?? []
        );

        return redirect()->route('master.baseline', ['year' => $validated['year']])
            ->with('success', "Berhasil menyimpan {$count} baseline laporan akhir Desember {$validated['year']}.");
    }

    public function destroy(Request $request, int $year, BaselineReportService $service): RedirectResponse
    {
        $reportTypeId = $request->query('report_type_id') ? (int) $request->query('report_type_id') : null;

        $deleted = $service->destroyBaselineReports($year, $reportTypeId);

        return redirect()->route('master.baseline', ['year' => $year])
            ->with('success', "Berhasil mereset {$deleted} baseline laporan akhir tahun {$year}.");
    }
}
