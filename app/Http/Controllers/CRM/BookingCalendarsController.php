<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBranchCalendarRequest;
use App\Models\AppointmentConsultant;
use App\Models\Staff;
use App\Support\BranchBookingCalendar;
use App\Support\BranchOffice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingCalendarsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    public function index(Request $request): View
    {
        $staff = $request->user('admin');
        $officeId = BranchBookingCalendar::officeIdForStaff($staff instanceof Staff ? $staff : null);

        $calendars = AppointmentConsultant::query()
            ->where('office_id', $officeId)
            ->orderBy('id')
            ->get();

        return view('crm.booking.calendars.index', [
            'calendars' => $calendars,
            'officeName' => BranchOffice::officeName($officeId),
            'canManage' => BranchBookingCalendar::viewerCanManageCalendars($staff instanceof Staff ? $staff : null),
        ]);
    }

    public function store(StoreBranchCalendarRequest $request): RedirectResponse
    {
        $staff = $request->user('admin');
        $officeId = BranchBookingCalendar::officeIdForStaff($staff instanceof Staff ? $staff : null);

        if ($officeId === null) {
            return redirect()->route('booking.calendars.index')->with('error', 'This staff account has no branch.');
        }

        $calendar = BranchBookingCalendar::createForOffice(
            $officeId,
            (string) $request->validated('name'),
            $request->validated('email')
        );

        return redirect()
            ->route('booking.appointments.calendar', ['type' => $calendar->calendar_type])
            ->with('success', 'Calendar created for this branch.');
    }
}
