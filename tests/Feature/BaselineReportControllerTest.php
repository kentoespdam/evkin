<?php

namespace Tests\Feature;

use App\Models\Master\Aspects;
use App\Models\Master\MasterReports;
use App\Models\Master\ReportTypes;
use App\Models\Master\Roles;
use App\Models\Transaksi\TransaksiInputs;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BaselineReportControllerTest extends TestCase
{
    use DatabaseTransactions;

    private User $adminUser;

    private User $regularUser;

    private MasterReports $masterReport;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Roles::firstOrNew(['name' => 'Admin']);
        $adminRole->id = 1;
        $adminRole->save();

        $userRole = Roles::firstOrNew(['name' => 'User']);
        $userRole->id = 2;
        $userRole->save();

        $this->adminUser = User::factory()->create([
            'role_id' => $adminRole->id,
        ]);

        $this->regularUser = User::factory()->create([
            'role_id' => $userRole->id,
        ]);

        $reportType = ReportTypes::first() ?? ReportTypes::create(['name' => 'Kepmendagri', 'template_name' => 'TEMPLATE_KEPMENDAGRI']);
        $aspect = Aspects::firstOrCreate(['report_type_id' => $reportType->id], ['name' => 'Keuangan', 'max_score' => 50, 'weight' => 25]);

        $this->masterReport = MasterReports::create([
            'seq' => 999,
            'urut' => 1,
            'report_type_id' => $reportType->id,
            'aspect_id' => $aspect->id,
            'desc_indicator' => 'Rasio Keuangan',
            'desc_formula' => 'Formula test',
            'unit' => '%',
            'weight' => 2.5,
            'formula' => '100',
            'formula_archivement' => '100',
            'formula_indicator' => 'value > 50 : 5; 1',
        ]);
    }

    public function test_regular_user_cannot_store_baseline_reports(): void
    {
        $response = $this->actingAs($this->regularUser)
            ->post('/master/baseline/reports', [
                'year' => 2024,
                'master_report_ids' => [$this->masterReport->sqid],
                'nilais' => [85.5],
                'nilai_indicators' => [5],
                'nilai_bobots' => [12.5],
            ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_store_and_destroy_baseline_reports(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post('/master/baseline/reports', [
                'year' => 2024,
                'master_report_ids' => [$this->masterReport->sqid],
                'nilais' => [85.5],
                'nilai_indicators' => [5],
                'nilai_bobots' => [12.5],
            ]);

        $response->assertRedirect('/master/baseline?year=2024');

        $this->assertDatabaseHas('perhitungan_reports', [
            'master_report_id' => $this->masterReport->id,
            'year' => 2024,
            'month' => 12,
            'nilai' => 85.5,
            'nilai_indicator' => 5,
            'nilai_bobot' => 12.5,
            'is_baseline' => true,
        ]);

        $this->assertDatabaseHas('table_lock_transaksi_inputs', [
            'year' => 2024,
            'month' => 12,
            'is_locked' => true,
        ]);

        // Destroy baseline reports for 2024
        $destroyResponse = $this->actingAs($this->adminUser)
            ->delete('/master/baseline/reports/2024');

        $destroyResponse->assertRedirect('/master/baseline?year=2024');

        $this->assertDatabaseMissing('perhitungan_reports', [
            'master_report_id' => $this->masterReport->id,
            'year' => 2024,
            'month' => 12,
            'is_baseline' => true,
        ]);
    }

    public function test_cannot_store_baseline_reports_if_year_has_active_transactions(): void
    {
        $source = \App\Models\Master\MasterSources::create(['name' => 'Sumber Test']);
        $input = \App\Models\Master\MasterInputs::create([
            'seq' => 1,
            'kode' => 'TEST_IN',
            'description' => 'Test Input',
            'satuan' => 'm3',
            'master_source_id' => $source->id,
            'formula' => 'SUM',
        ]);

        TransaksiInputs::create([
            'periode' => '2024-05-01',
            'year' => 2024,
            'month' => 5,
            'master_input_id' => $input->id,
            'nilai' => 100,
            'is_baseline' => false,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post('/master/baseline/reports', [
                'year' => 2024,
                'master_report_ids' => [$this->masterReport->sqid],
                'nilais' => [85.5],
            ]);

        $response->assertSessionHasErrors(['year']);
    }
}
