<?php

namespace Tests\Unit\Services;

use App\Models\Master\Aspects;
use App\Models\Master\MasterInputs;
use App\Models\Master\MasterReports;
use App\Models\Master\ReportTypes;
use App\Models\Transaksi\TransaksiInputs;
use App\Services\Baseline\BaselinePrevExtractor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BaselinePrevExtractorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_extracts_tokens_ending_with_prev_from_formulas(): void
    {
        $reportType = ReportTypes::first() ?? ReportTypes::create(['name' => 'Test Report', 'template_name' => 'TEMPLATE_KEPMENDAGRI']);
        $aspect = Aspects::firstOrCreate(['report_type_id' => $reportType->id], ['name' => 'Keuangan', 'max_score' => 50, 'weight' => 25]);

        MasterReports::create([
            'seq' => 991,
            'urut' => 1,
            'report_type_id' => $reportType->id,
            'aspect_id' => $aspect->id,
            'desc_indicator' => 'Pertumbuhan Pelanggan Test',
            'desc_formula' => '( JmlPelanggan - JmlPelanggan_Prev ) / JmlPelanggan_Prev',
            'formula' => '( JmlPelanggan - JmlPelanggan_Prev ) / JmlPelanggan_Prev',
            'formula_archivement' => '( JmlPelanggan - JmlPelanggan_Prev ) / JmlPelanggan_Prev',
            'unit' => '%',
            'weight' => 2.0,
        ]);

        $tokens = BaselinePrevExtractor::extractPrevTokens();

        $this->assertArrayHasKey('JmlPelanggan', $tokens);
        $this->assertEquals('JmlPelanggan', $tokens['JmlPelanggan']['kode']);
        $this->assertContains('Pertumbuhan Pelanggan Test', $tokens['JmlPelanggan']['report_names']);
    }

    public function test_detects_missing_prev_tokens_accurately(): void
    {
        $reportType = ReportTypes::first() ?? ReportTypes::create(['name' => 'Test Report', 'template_name' => 'TEMPLATE_KEPMENDAGRI']);
        $aspect = Aspects::firstOrCreate(['report_type_id' => $reportType->id], ['name' => 'Keuangan', 'max_score' => 50, 'weight' => 25]);

        MasterReports::create([
            'seq' => 992,
            'urut' => 2,
            'report_type_id' => $reportType->id,
            'aspect_id' => $aspect->id,
            'desc_indicator' => 'Pertumbuhan Laba Test',
            'desc_formula' => 'Laba_Prev + 10',
            'formula' => 'Laba_Prev + 10',
            'formula_archivement' => 'Laba_Prev + 10',
            'unit' => '%',
            'weight' => 1.0,
        ]);

        $source = \App\Models\Master\MasterSources::create(['name' => 'Sumber Keuangan']);

        $input = MasterInputs::create([
            'seq' => 992,
            'kode' => 'Laba',
            'description' => 'Laba Bersih',
            'satuan' => 'Rp',
            'master_source_id' => $source->id,
            'formula' => 'SUM',
        ]);

        // When no transaction exists for December 2024, Laba should be in missing tokens
        $missing = BaselinePrevExtractor::getMissingPrevTokens(2024);
        $this->assertContains('Laba', $missing);

        // When transaction exists for December 2024 (even with 0.0 value), it is no longer missing
        TransaksiInputs::create([
            'periode' => '2024-12-01',
            'year' => 2024,
            'month' => 12,
            'master_input_id' => $input->id,
            'nilai' => 0.0,
            'is_baseline' => true,
        ]);

        $missingAfter = BaselinePrevExtractor::getMissingPrevTokens(2024);
        $this->assertNotContains('Laba', $missingAfter);
    }
}
