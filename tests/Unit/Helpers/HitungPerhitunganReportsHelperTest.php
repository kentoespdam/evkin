<?php

namespace Tests\Unit\Helpers;

use App\Helpers\HitungPerhitunganReportsHelper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class HitungPerhitunganReportsHelperTest extends TestCase
{
    private function callReplaceKodeWithNilai(string $formula, array $currentInputs, array $previousInputs): string
    {
        $reflection = new ReflectionClass(HitungPerhitunganReportsHelper::class);
        $method = $reflection->getMethod('replaceKodeWithNilai');

        return $method->invoke(null, $formula, $currentInputs, $previousInputs);
    }

    public function test_replaces_current_and_previous_tokens_correctly(): void
    {
        $formula = 'A + B_Prev * 100';
        $current = ['A' => 10];
        $previous = ['B' => 5];

        $result = $this->callReplaceKodeWithNilai($formula, $current, $previous);

        $this->assertSame('10 + 5 * 100', $result);
    }

    public function test_gracefully_falls_back_to_zero_when_prev_token_is_missing(): void
    {
        // When previousInputs is empty or missing token (e.g. initial setup),
        // B_Prev should become '0', NOT remain 'B'
        $formula = 'A - B_Prev';
        $current = ['A' => 15];
        $previous = [];

        $result = $this->callReplaceKodeWithNilai($formula, $current, $previous);

        $this->assertSame('15 - 0', $result);
    }

    public function test_gracefully_falls_back_to_zero_when_current_token_is_missing(): void
    {
        $formula = 'C / D * 100';
        $current = ['C' => 50]; // D is missing
        $previous = [];

        $result = $this->callReplaceKodeWithNilai($formula, $current, $previous);

        $this->assertSame('50 / 0 * 100', $result);
    }

    public function test_preserves_numeric_constants_and_operators(): void
    {
        $formula = '( A + 25.5 ) / 100';
        $current = ['A' => 74.5];
        $previous = [];

        $result = $this->callReplaceKodeWithNilai($formula, $current, $previous);

        $this->assertSame('( 74.5 + 25.5 ) / 100', $result);
    }
}
