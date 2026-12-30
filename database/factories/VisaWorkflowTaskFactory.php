<?php

namespace Database\Factories;

use App\Models\VisaWorkflowTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisaWorkflowTask>
 */
class VisaWorkflowTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => 1,
            'client_matter_id' => 1,
            'title' => fake()->sentence(3),
            'task_type' => 'Task',
            'due_date' => fake()->optional()->date(),
            'officer_staff_id' => null,
            'is_done' => false,
            'created_by' => null,
        ];
    }
}
