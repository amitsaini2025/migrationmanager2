<?php

namespace Database\Factories;

use App\Models\VisaWorkflowHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisaWorkflowHistory>
 */
class VisaWorkflowHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => 1,
            'client_matter_id' => 1,
            'body' => fake()->sentence(),
            'created_by' => null,
        ];
    }
}
