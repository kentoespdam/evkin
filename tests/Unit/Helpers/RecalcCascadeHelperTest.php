<?php

namespace Tests\Unit\Helpers;

use App\Helpers\RecalcCascadeHelper;
use App\Models\Master\MasterInputs;
use App\Models\Master\MasterSources;
use App\Models\Transaksi\LockTransaksiInputs;
use App\Models\Transaksi\TransaksiInputs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecalcCascadeHelperTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_last_unlocked_month_returns_start_month_when_no_later_data(): void
    {
        $lastMonth = RecalcCascadeHelper::getLastUnlockedMonth(2026, 3);

        $this->assertSame(3, $lastMonth);
    }

    public function test_get_last_unlocked_month_returns_max_active_month(): void
    {
        $source = MasterSources::create(['name' => 'Source Test']);
        $input = MasterInputs::create([
            'kode' => 'IN_01',
            'seq' => 1,
            'description' => 'Test Input',
            'satuan' => 'm3',
            'master_source_id' => $source->id,
            'formula' => 'SUM',
        ]);

        TransaksiInputs::create([
            'periode' => '2026-01-01',
            'year' => 2026,
            'month' => 1,
            'master_input_id' => $input->id,
            'nilai' => 10,
        ]);

        TransaksiInputs::create([
            'periode' => '2026-05-01',
            'year' => 2026,
            'month' => 5,
            'master_input_id' => $input->id,
            'nilai' => 20,
        ]);

        $lastMonth = RecalcCascadeHelper::getLastUnlockedMonth(2026, 2);

        $this->assertSame(5, $lastMonth);
    }

    public function test_get_last_unlocked_month_stops_before_locked_month(): void
    {
        $source = MasterSources::create(['name' => 'Source Test 2']);
        $input = MasterInputs::create([
            'kode' => 'IN_02',
            'seq' => 2,
            'description' => 'Test Input 2',
            'satuan' => 'm3',
            'master_source_id' => $source->id,
            'formula' => 'SUM',
        ]);

        TransaksiInputs::create([
            'periode' => '2026-06-01',
            'year' => 2026,
            'month' => 6,
            'master_input_id' => $input->id,
            'nilai' => 10,
        ]);

        // Lock month 4
        LockTransaksiInputs::create([
            'year' => 2026,
            'month' => 4,
            'is_locked' => true,
        ]);

        $lastMonth = RecalcCascadeHelper::getLastUnlockedMonth(2026, 2);

        // Month 4 is locked, so recalculation must stop at month 3
        $this->assertSame(3, $lastMonth);
    }
}
