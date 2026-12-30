<?php

namespace Database\Factories;

use App\Models\VisaWorkflowRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisaWorkflowRequest>
 */
class VisaWorkflowRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => 1,
            'client_matter_id' => 1,
            'stage_name' => 'Awaiting Decision',
            'status' => 'Open',
            'from_party' => 'Department of Home Affairs',
            'request_type' => 'Further information',
            'request_ref' => fake()->optional()->bothify('RFI-####'),
            'received_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'extension' => 'None',
            'new_due_date' => null,
            'responded_date' => null,
            'checks' => [],
            'created_by' => null,
        ];
    }
}
