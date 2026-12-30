<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaWorkflowTask extends Model
{
    use HasFactory;

    protected $table = 'visa_workflow_tasks';

    protected $fillable = [
        'client_id',
        'client_matter_id',
        'title',
        'task_type',
        'due_date',
        'officer_staff_id',
        'is_done',
        'created_by',
    ];

    protected $casts = [
        'due_date' => 'date',
        'is_done' => 'boolean',
    ];

    public function officer(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'officer_staff_id');
    }
}
