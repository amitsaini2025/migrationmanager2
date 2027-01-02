<?php

namespace App\Http\Requests;

use App\Models\Staff;
use App\Support\BranchBookingCalendar;
use Illuminate\Foundation\Http\FormRequest;

class StoreBranchCalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('admin');

        return $staff instanceof Staff && BranchBookingCalendar::viewerCanManageCalendars($staff);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191'],
        ];
    }
}
