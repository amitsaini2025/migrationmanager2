<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VisaWorkflowRequest extends Model
{
    use HasFactory;

    protected $table = 'visa_workflow_requests';

    protected $fillable = [
        'client_id',
        'client_matter_id',
        'stage_name',
        'status',
        'from_party',
        'request_type',
        'request_ref',
        'received_date',
        'due_date',
        'extension',
        'new_due_date',
        'responded_date',
        'checks',
        'created_by',
    ];

    protected $casts = [
        'received_date' => 'date',
        'due_date' => 'date',
        'new_due_date' => 'date',
        'responded_date' => 'date',
        'checks' => 'array',
    ];

    protected $attributes = [
        'status' => 'Open',
        'request_type' => 'Further information',
        'extension' => 'None',
    ];
}
