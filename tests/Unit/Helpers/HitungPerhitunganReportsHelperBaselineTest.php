<?php

namespace Tests\Unit\Helpers;

use App\Helpers\FormulaHelper;
use App\Helpers\HitungPerhitunganReportsHelper;
use Tests\TestCase;

class HitungPerhitunganReportsHelperBaselineTest extends TestCase
{
    public function test_find_missing_prev_kodes(): void
    {
        $formula = '( A - A_Prev ) / A_Prev + B_Prev';
        $inputs = ['A' => 10, 'A_Prev' => 5];

        $missing = HitungPerhitunganReportsHelper::findMissingPrevKodes($formula, $inputs);

        $this->assertEquals(['B'], $missing);
    }

    public function test_formula_helper_does_not_reject_decimal_division(): void
    {
        $formula = '10 / 0.5';
        $result = FormulaHelper::evaluateFormula($formula);

        $this->assertEquals(20.0, $result);
    }

    public function test_formula_helper_rejects_actual_division_by_zero(): void
    {
        $formula = '10 / 0';
        $result = FormulaHelper::evaluateFormula($formula);

        // evaluateFormula catches InvalidArgumentException and returns 0.0 safely
        $this->assertEquals(0.0, $result);
    }
}
