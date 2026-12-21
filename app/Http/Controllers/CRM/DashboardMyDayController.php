<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Concerns\EnsuresCrmRecordAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffFileTime\DoneStaffFileTimeRequest;
use App\Http\Requests\StaffFileTime\LogStaffFileTimeRequest;
use App\Http\Requests\StaffFileTime\StartStaffFileTimeRequest;
use App\Http\Requests\StaffFileTime\UpdateStaffFileTimeRequest;
use App\Models\ClientMatter;
use App\Models\Staff;
use App\Models\StaffDaySummary;
use App\Models\StaffFileTimeEntry;
use App\Services\StaffDayCrmEventsService;
use App\Services\StaffDayHoursService;
use App\Services\StaffDaySummaryService;
use App\Services\StaffFileTimeService;
use App\Services\StaffMatterSessionService;
use App\Support\StaffClientVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardMyDayController extends Controller
{
    use EnsuresCrmRecordAccess;

    public function __construct(
        protected StaffFileTimeService $fileTime,
        protected StaffDayCrmEventsService $crmEvents,
        protected StaffDayHoursService $hours,
        protected StaffMatterSessionService $matterSessions,
        protected StaffDaySummaryService $daySummaries,
    ) {
        $this->middleware('auth:admin');
    }

    public function index(Request $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $crmLimit = $this->crmLimitFromRequest($request);

        $staffId = (int) $staff->id;
        $dayEvents = $this->crmEvents->loadDayEvents($staffId);
        $board = $this->fileTime->boardForStaff($staffId);
        $sessions = $this->matterSessions->sessionsForBoard($staffId, null, $dayEvents);
        $crmEvents = $this->fileTime->attachMinutesToCrmEvents(
            $this->crmEvents->forStaff($staffId, null, $crmLimit, $dayEvents),
            $sessions,
            $board,
        );

        return response()->json([
            'success' => true,
            'hours' => $this->hours->forStaff($staffId),
            'crm_events' => $crmEvents,
            'activity_counts' => $this->crmEvents->activityCountsForStaff(
                $staffId,
                null,
                $dayEvents,
                (int) ($staff->role ?? 0) === 1,
            ),
            'board' => array_merge($board, [
                'sessions' => $sessions,
            ]),
        ]);
    }

    public function start(StartStaffFileTimeRequest $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $data = $request->validated();

        if (! empty($data['client_matter_id'])) {
            $this->ensureMatterAccess((int) $data['client_matter_id']);
        }

        $entry = $this->fileTime->start((int) $staff->id, $data);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($entry->load('clientMatter')),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function log(LogStaffFileTimeRequest $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $data = $request->validated();

        if (! empty($data['client_matter_id'])) {
            $this->ensureMatterAccess((int) $data['client_matter_id']);
        }

        $entry = $this->fileTime->logCompleted((int) $staff->id, $data);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($entry),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function pause(Request $request, StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $clock = $this->optionalClockSeconds($request);
        $updated = $this->fileTime->pause((int) $staff->id, $entry, $clock);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function park(Request $request, StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $clock = $this->optionalClockSeconds($request);
        $updated = $this->fileTime->park((int) $staff->id, $entry, $clock);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function resume(StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $updated = $this->fileTime->resume((int) $staff->id, $entry);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function done(DoneStaffFileTimeRequest $request, StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $data = $request->validated();
        $updated = $this->fileTime->done(
            (int) $staff->id,
            $entry,
            (int) $data['confirmed_minutes'],
            isset($data['clock_seconds']) ? (int) $data['clock_seconds'] : null,
        );

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function reopen(StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $updated = $this->fileTime->reopen((int) $staff->id, $entry);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function update(UpdateStaffFileTimeRequest $request, StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $data = $request->validated();

        if (! empty($data['client_matter_id'])) {
            $this->ensureMatterAccess((int) $data['client_matter_id']);
        }

        $updated = $this->fileTime->updateOpen((int) $staff->id, $entry, $data);

        return response()->json([
            'success' => true,
            'entry' => $this->fileTime->serialize($updated),
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function destroy(StaffFileTimeEntry $entry): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $this->fileTime->deleteOpen((int) $staff->id, $entry);

        return response()->json([
            'success' => true,
            'board' => $this->fileTime->boardForStaff((int) $staff->id),
        ]);
    }

    public function matterSearch(Request $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'results' => []]);
        }

        $query = ClientMatter::query()
            ->with([
                'client:id,first_name,last_name,type,client_id',
                'matter:id,title,nick_name',
                'workflowStage:id,name',
            ])
            ->matchingFileSearch($q)
            ->orderByDesc('updated_at')
            ->limit(24);

        $rows = $query->get()->filter(function (ClientMatter $matter) use ($staff) {
            $client = $matter->client;
            if (! $client || (int) $matter->client_id <= 0) {
                return false;
            }

            if (! StaffClientVisibility::isSuperAdminOnlyLockedClient($client->type ?? null, $client->client_id ?? null)) {
                return true;
            }

            return (int) ($staff->role ?? 0) === 1;
        })->take(8)->values();

        $results = $rows->map(function (ClientMatter $matter) use ($staff): array {
            $client = $matter->client;
            $clientName = $client
                ? trim(($client->first_name ?? '').' '.($client->last_name ?? ''))
                : '';
            $matterTitle = $matter->matter?->nick_name ?: ($matter->matter?->title ?: '');
            $stage = $matter->workflowStage?->name;

            $clientCode = $client ? trim((string) ($client->client_id ?? '')) : '';
            $matterNo = trim((string) ($matter->client_unique_matter_no ?? ''));
            $ref = ($clientCode !== '' && $matterNo !== '')
                ? $clientCode.'-'.$matterNo
                : ($matterNo !== '' ? $matterNo : $clientCode);

            return [
                'id' => $matter->id,
                'client_id' => $matter->client_id,
                'ref' => $ref,
                'client' => $clientName,
                'matter' => $matterTitle,
                'stage' => $stage,
                'can_open' => StaffClientVisibility::canAccessClientOrLead((int) $matter->client_id, $staff),
            ];
        })->all();

        return response()->json([
            'success' => true,
            'results' => $results,
            'empty_hint' => $results === []
                ? 'No matters found.'
                : null,
        ]);
    }

    public function copySummary(Request $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $summary = $this->fileTime->copySummary(
            (int) $staff->id,
            $this->crmEvents,
            $this->hours,
            $this->matterSessions,
            null,
            $this->crmLimitFromRequest($request),
        );

        return response()->json([
            'success' => true,
            'summary' => $summary,
        ]);
    }

    public function saveCopySummary(Request $request): JsonResponse
    {
        $staff = $this->staffOrAbort();
        $row = $this->daySummaries->snapshotStaff(
            (int) $staff->id,
            StaffDaySummary::SOURCE_COPY,
            null,
            $this->crmLimitFromRequest($request),
        );

        return response()->json([
            'success' => true,
            'saved' => true,
            'summary' => $this->daySummaries->payload($row),
        ]);
    }

    protected function crmLimitFromRequest(Request $request): int
    {
        $crmLimit = $request->integer('crm_limit', StaffDayCrmEventsService::LIST_CAP);
        if ($crmLimit < 1) {
            $crmLimit = StaffDayCrmEventsService::LIST_CAP;
        }

        return min($crmLimit, StaffDayCrmEventsService::EXPAND_CAP);
    }

    protected function staffOrAbort(): Staff
    {
        $staff = Auth::guard('admin')->user();
        if (! $staff instanceof Staff) {
            abort(403, 'Unauthorized');
        }

        return $staff;
    }

    protected function ensureMatterAccess(int $matterId): void
    {
        $matter = ClientMatter::query()->find($matterId);
        if (! $matter) {
            abort(404, 'Matter not found');
        }
        $this->ensureCrmRecordAccess((int) $matter->client_id);
    }

    protected function optionalClockSeconds(Request $request): ?int
    {
        if (! $request->exists('clock_seconds')) {
            return null;
        }

        return $request->integer('clock_seconds');
    }
}
