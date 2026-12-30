<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VisaWorkflowHistory extends Model
{
    use HasFactory;

    protected $table = 'visa_workflow_histories';

    protected $fillable = [
        'client_id',
        'client_matter_id',
        'body',
        'created_by',
    ];
}
