<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateBranchSetupRequest;
use App\Models\Email;
use App\Models\Staff;
use App\Models\Team;
use App\Support\BranchOffice;
use App\Support\BranchSetupChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BranchSetupController extends Controller
{
    public function __construct(private BranchSetupChecklist $checklist)
    {
        $this->middleware('auth:admin');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $staff = $request->user('admin');
        if (! $staff instanceof Staff || ! $this->checklist->shouldPrompt($staff)) {
            return redirect()->route('dashboard');
        }

        $missing = $this->checklist->missingItems($staff);
        if ($missing === []) {
            return redirect()->route('dashboard');
        }

        $branch = $this->checklist->branchFor($staff);

        return view('crm.branch-setup', [
            'branch' => $branch,
            'missing' => $missing,
            'principalCandidates' => BranchOffice::principalCandidates(
                $branch?->id ? (int) $branch->id : null,
                $branch?->principal_staff_id ? (int) $branch->principal_staff_id : null
            ),
        ]);
    }

    public function update(UpdateBranchSetupRequest $request): RedirectResponse
    {
        $staff = $request->user('admin');
        $branch = $this->checklist->branchFor($staff instanceof Staff ? $staff : null);
        if (! $branch) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validated();

        $branch->fill([
            'principal_staff_id' => $validated['principal_staff_id'] ?? $branch->principal_staff_id,
            'address' => $validated['address'] ?? $branch->address,
            'city' => $validated['city'] ?? $branch->city,
            'state' => $validated['state'] ?? $branch->state,
            'zip' => $validated['zip'] ?? $branch->zip,
            'phone' => $validated['phone'] ?? $branch->phone,
        ]);

        foreach (['invoice_legal_name', 'invoice_abn', 'invoice_email', 'invoice_phone', 'sms_sender_id', 'hubdoc_email'] as $column) {
            if (Schema::hasColumn('branches', $column) && array_key_exists($column, $validated) && $validated[$column] !== null) {
                $branch->{$column} = $validated[$column];
            }
        }

        if (! empty($validated['principal_staff_id'])) {
            $branch->principal_staff_id = (int) $validated['principal_staff_id'];
        }

        $branch->save();

        $this->storeMailbox($branch->id, $validated);
        $this->storeTeam($branch->id, $validated);
        $this->storeConsultant($branch, $validated);

        if ($this->checklist->isComplete($staff instanceof Staff ? $staff->fresh() : null)) {
            return redirect()->route('dashboard')->with('success', 'Branch setup is complete.');
        }

        return redirect()->route('branch-setup.show')->with('success', 'Saved. Complete the remaining items to finish branch setup.');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function storeMailbox(int $branchId, array $validated): void
    {
        if (empty($validated['mailbox_email']) || ! Schema::hasTable('emails')) {
            return;
        }

        $email = Email::query()->firstOrNew(['email' => $validated['mailbox_email']]);
        $email->display_name = $validated['mailbox_display_name'] ?? $email->display_name;
        $email->status = 1;
        if (Schema::hasColumn('emails', 'office_id')) {
            $email->office_id = $branchId;
        }
        $email->save();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function storeTeam(int $branchId, array $validated): void
    {
        if (empty($validated['team_name']) || ! Schema::hasTable('teams')) {
            return;
        }

        $team = new Team;
        $team->name = $validated['team_name'];
        if (Schema::hasColumn('teams', 'office_id')) {
            $team->office_id = $branchId;
        }
        $team->save();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function storeConsultant(object $branch, array $validated): void
    {
        if (empty($validated['consultant_name']) || ! Schema::hasTable('appointment_consultants')) {
            return;
        }

        $location = strtolower(trim((string) $branch->office_name));
        if (! in_array($location, ['melbourne', 'adelaide', 'sydney'], true)) {
            $location = 'melbourne';
        }

        $row = [
            'name' => $validated['consultant_name'],
            'email' => $validated['consultant_email'] ?? null,
            'calendar_type' => 'ajay',
            'location' => $location,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('appointment_consultants', 'office_id')) {
            $row['office_id'] = $branch->id;
        }

        DB::table('appointment_consultants')->insert($row);
    }
}
