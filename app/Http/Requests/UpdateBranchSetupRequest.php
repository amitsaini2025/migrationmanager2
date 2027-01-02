<?php

namespace App\Http\Requests;

use App\Models\Staff;
use App\Support\BranchOffice;
use App\Support\BranchSetupChecklist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('admin');

        return $staff instanceof Staff && (new BranchSetupChecklist)->shouldPrompt($staff);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'principal_staff_id' => ['nullable', 'integer', Rule::exists('staff', 'id')],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:64'],
            'invoice_legal_name' => ['nullable', 'string', 'max:255'],
            'invoice_abn' => ['nullable', 'string', 'max:32'],
            'invoice_email' => ['nullable', 'email', 'max:255'],
            'invoice_phone' => ['nullable', 'string', 'max:64'],
            'sms_sender_id' => ['nullable', 'string', 'max:32'],
            'hubdoc_email' => ['nullable', 'email', 'max:255'],
            'mailbox_email' => ['nullable', 'email', 'max:255'],
            'mailbox_display_name' => ['nullable', 'string', 'max:255'],
            'team_name' => ['nullable', 'string', 'max:255'],
            'consultant_name' => ['nullable', 'string', 'max:191'],
            'consultant_email' => ['nullable', 'email', 'max:191'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $staff = $this->user('admin');
            $branch = (new BranchSetupChecklist)->branchFor($staff instanceof Staff ? $staff : null);
            $principalId = $this->filled('principal_staff_id') ? (int) $this->input('principal_staff_id') : null;

            if ($principalId && $branch && ! BranchOffice::isValidPrincipal($principalId, (int) $branch->id)) {
                $validator->errors()->add('principal_staff_id', 'Principal MARA agent must be an active MARA agent in this branch.');
            }
        });
    }
}
