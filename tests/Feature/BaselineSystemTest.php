<?php

namespace Tests\Feature;

use App\Helpers\HitungInputTahunanHelper;
use App\Jobs\HitungJob;
use App\Models\Master\MasterInputs;
use App\Models\Master\MasterSources;
use App\Models\Master\Roles;
use App\Models\Transaksi\RekapInputTahunans;
use App\Models\Transaksi\TransaksiInputs;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BaselineSystemTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $regularUser;

    private MasterSources $source;

    private MasterInputs $masterInput;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Roles::firstOrNew(['name' => 'Admin']);
        $adminRole->id = 1;
        $adminRole->save();

        $userRole = Roles::firstOrNew(['name' => 'User']);
        $userRole->id = 2;
        $userRole->save();

        $this->admin = User::factory()->create(['role_id' => $adminRole->id]);
        $this->regularUser = User::factory()->create(['role_id' => $userRole->id]);

        $this->source = MasterSources::create(['name' => 'Sumber Utama']);
        $this->masterInput = MasterInputs::create([
            'kode' => 'VOL_PROD',
            'seq' => 1,
            'description' => 'Volume Produksi Air',
            'satuan' => 'm3',
            'master_source_id' => $this->source->id,
            'formula' => 'SUM',
        ]);
    }

    public function test_baseline_access_control(): void
    {
        $guestResponse = $this->get('/master/baseline');
        $guestResponse->assertRedirect('/login');

        $userResponse = $this->actingAs($this->regularUser)->get('/master/baseline');
        $userResponse->assertStatus(403);

        $adminResponse = $this->actingAs($this->admin)->get('/master/baseline');
        $adminResponse->assertStatus(200);
    }

    public function test_can_store_baseline_data_atomically(): void
    {
        $payload = [
            'year' => 2024,
            'master_input_ids' => [$this->masterInput->sqid],
            'desember_nilais' => [15000.50],
            'rekap_nilais' => [180000.00],
        ];

        $response = $this->actingAs($this->admin)->post('/master/baseline', $payload);

        $response->assertRedirect('/master/baseline?year=2024');
        $response->assertSessionHas('success');

        // Check TransaksiInputs Desember 2024
        $this->assertDatabaseHas('transaksi_inputs', [
            'year' => 2024,
            'month' => 12,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 15000.50,
            'is_baseline' => true,
            'is_locked' => true,
        ]);

        // Check RekapInputTahunans 2024
        $this->assertDatabaseHas('rekap_input_tahunans', [
            'year' => 2024,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 180000.00,
            'is_baseline' => true,
        ]);

        // Check Lock on December 2024
        $this->assertDatabaseHas('table_lock_transaksi_inputs', [
            'year' => 2024,
            'month' => 12,
            'is_locked' => true,
        ]);
    }

    public function test_cannot_modify_baseline_if_next_year_has_active_transactions(): void
    {
        // Setup existing baseline 2024
        RekapInputTahunans::create([
            'master_input_id' => $this->masterInput->id,
            'year' => 2024,
            'seq' => 1,
            'kode' => 'VOL_PROD',
            'description' => 'Volume Produksi Air',
            'satuan' => 'm3',
            'master_source_id' => $this->source->id,
            'nilai' => 180000.00,
            'is_baseline' => true,
        ]);

        // Year 2025 has active (non-baseline) transactions
        TransaksiInputs::create([
            'periode' => '2025-01-01',
            'year' => 2025,
            'month' => 1,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 12000,
            'is_baseline' => false,
        ]);

        $payload = [
            'year' => 2024,
            'master_input_ids' => [$this->masterInput->sqid],
            'desember_nilais' => [99999.00],
            'rekap_nilais' => [99999.00],
        ];

        $response = $this->actingAs($this->admin)->post('/master/baseline', $payload);

        $response->assertSessionHas('error');

        // Assert data was NOT updated
        $this->assertDatabaseHas('rekap_input_tahunans', [
            'year' => 2024,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 180000.00,
        ]);
    }

    public function test_hitung_job_skips_baseline_year(): void
    {
        // Mark 2024 as baseline with fixed value 250000
        RekapInputTahunans::create([
            'master_input_id' => $this->masterInput->id,
            'year' => 2024,
            'seq' => 1,
            'kode' => 'VOL_PROD',
            'description' => 'Volume Produksi Air',
            'satuan' => 'm3',
            'master_source_id' => $this->source->id,
            'nilai' => 250000.00,
            'is_baseline' => true,
        ]);

        // Execute HitungJob for baseline year
        $job = new HitungJob(2024, 12);
        $job->handle();

        // Rekap value must remain untouched
        $rekap = RekapInputTahunans::where('year', 2024)
            ->where('master_input_id', $this->masterInput->id)
            ->first();

        $this->assertNotNull($rekap);
        $this->assertEquals(250000.00, $rekap->nilai);
    }

    public function test_store_results_does_not_overwrite_baseline_records(): void
    {
        RekapInputTahunans::create([
            'master_input_id' => $this->masterInput->id,
            'year' => 2024,
            'seq' => 1,
            'kode' => 'VOL_PROD',
            'description' => 'Volume Produksi Air',
            'satuan' => 'm3',
            'master_source_id' => $this->source->id,
            'nilai' => 300000.00,
            'is_baseline' => true,
        ]);

        $calculatedResults = [
            [
                'master_input_id' => $this->masterInput->id,
                'year' => 2024,
                'seq' => 1,
                'kode' => 'VOL_PROD',
                'description' => 'Volume Produksi Air',
                'satuan' => 'm3',
                'master_source_id' => $this->source->id,
                'nilai' => 12345.00, // New calculated value that shouldn't overwrite
            ],
        ];

        HitungInputTahunanHelper::storeResults($calculatedResults);

        $rekap = RekapInputTahunans::where('year', 2024)
            ->where('master_input_id', $this->masterInput->id)
            ->first();

        $this->assertEquals(300000.00, $rekap->nilai);
        $this->assertTrue($rekap->is_baseline);
    }

    public function test_hitung_total_tahunan_excludes_baseline_transactions_from_aggregation(): void
    {
        // Normal monthly transaction in month 1: 50.0
        TransaksiInputs::create([
            'periode' => '2024-01-01',
            'year' => 2024,
            'month' => 1,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 50.0,
            'is_baseline' => false,
        ]);

        // Baseline seeded transaction in month 12: 5000.0
        TransaksiInputs::create([
            'periode' => '2024-12-01',
            'year' => 2024,
            'month' => 12,
            'master_input_id' => $this->masterInput->id,
            'nilai' => 5000.0,
            'is_baseline' => true,
        ]);

        $results = HitungInputTahunanHelper::hitungTotalTahunan(2024);

        $itemResult = collect($results)->firstWhere('master_input_id', $this->masterInput->id);

        $this->assertNotNull($itemResult);
        // SUM must be 50.0, not 5050.0!
        $this->assertEquals(50.0, $itemResult['nilai']);
    }
}
