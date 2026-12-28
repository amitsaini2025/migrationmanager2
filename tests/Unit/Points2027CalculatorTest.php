<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Services\Points2027Calculator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Points2027CalculatorTest extends TestCase
{
    #[Test]
    public function it_keeps_current_points_and_adds_2027_values(): void
    {
        $client = new Admin;
        $client->dob = now()->subYears(30)->toDateString();
        $client->setRelation('experiences', collect());
        $client->setRelation('occupations', collect());
        $client->setRelation('partner', null);

        $result = (new Points2027Calculator)->apply($client, '190', [
            'breakdown' => [
                'age' => ['detail' => '30 years 0 months', 'points' => 30],
                'english' => ['detail' => 'Proficient English', 'points' => 10, 'level' => 'proficient'],
                'australian_work_experience' => ['detail' => 'Not claimed', 'points' => 0, 'years' => 0],
                'overseas_work_experience' => ['detail' => 'Not claimed', 'points' => 0, 'years' => 0],
                'education' => ['detail' => 'Bachelor', 'points' => 15],
                'partner' => ['detail' => 'Single (10 pts)', 'points' => 10, 'category' => 'single'],
                'nomination' => ['detail' => 'Subclass 190 nomination (5 pts)', 'points' => 5],
            ],
        ]);

        $this->assertSame(32, $result['breakdown']['age']['points_2027']);
        $this->assertSame(20, $result['breakdown']['english']['points_2027']);
        $this->assertSame(20, $result['breakdown']['education']['points_2027']);
        $this->assertSame(20, $result['breakdown']['partner']['points_2027']);
        $this->assertSame('5–25', $result['breakdown']['nomination']['points_2027']);
        $this->assertSame(30, $result['breakdown']['age']['points']);
        $this->assertSame('97–117', $result['total_2027_display']);
    }

    #[Test]
    public function subclass_189_uses_a_single_2027_total(): void
    {
        $client = new Admin;
        $client->dob = now()->subYears(30)->toDateString();
        $client->setRelation('experiences', collect());
        $client->setRelation('occupations', collect());
        $client->setRelation('partner', null);

        $result = (new Points2027Calculator)->apply($client, '189', [
            'breakdown' => [
                'age' => ['detail' => '30 years 0 months', 'points' => 30],
                'nomination' => ['detail' => 'Subclass 189 - no nomination', 'points' => 0],
            ],
        ]);

        $this->assertSame(0, $result['breakdown']['nomination']['points_2027']);
        $this->assertSame('32', $result['total_2027_display']);
    }
}
