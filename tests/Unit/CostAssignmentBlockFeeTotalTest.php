<?php

namespace Tests\Unit;

use App\Traits\ClientCostAssignments;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CostAssignmentBlockFeeTotalTest extends TestCase
{
    #[Test]
    public function a_blank_block_fee_counts_as_zero_when_added(): void
    {
        $total = $this->totalBlockFee([
            'Block_1_Ex_Tax' => '1200',
            'Block_2_Ex_Tax' => '',
            'Block_3_Ex_Tax' => null,
        ]);

        $this->assertSame(1200.0, $total);
    }

    #[Test]
    public function plain_block_fee_amounts_still_add_up(): void
    {
        $total = $this->totalBlockFee([
            'Block_1_Ex_Tax' => '100.50',
            'Block_2_Ex_Tax' => '200',
            'Block_3_Ex_Tax' => '50.25',
        ]);

        $this->assertSame(350.75, $total);
    }

    #[Test]
    public function a_missing_block_fee_counts_as_zero(): void
    {
        $total = $this->totalBlockFee([
            'Block_1_Ex_Tax' => '80',
        ]);

        $this->assertSame(80.0, $total);
    }

    /**
     * @param  array<string, mixed>  $fees
     */
    private function totalBlockFee(array $fees): float
    {
        $calculator = new class
        {
            use ClientCostAssignments;

            /**
             * @param  array<string, mixed>  $fees
             */
            public function total(array $fees): float
            {
                return $this->blockFeeAmountForTotal($fees['Block_1_Ex_Tax'] ?? null)
                    + $this->blockFeeAmountForTotal($fees['Block_2_Ex_Tax'] ?? null)
                    + $this->blockFeeAmountForTotal($fees['Block_3_Ex_Tax'] ?? null);
            }
        };

        return $calculator->total($fees);
    }
}
