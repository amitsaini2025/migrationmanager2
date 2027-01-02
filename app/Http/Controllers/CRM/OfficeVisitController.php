<?php

namespace App\Http\Controllers\CRM;

use App\Helpers\IconHelper;
use App\Http\Controllers\Controller;
use App\Models\ActivitiesLog;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\CheckinHistory;
use App\Models\CheckinLog;
use App\Models\FrontDeskCheckIn;
use App\Models\Lead;
use App\Models\Notification;
use App\Models\Staff;
use App\Services\OfficeVisitNotificationService;
use App\Support\BranchOffice;
use App\Support\LeadMigrateInviteChannels;
use App\Support\NotificationUrl;
use Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * In Person queue / Front Desk visit actions intentionally skip CRM allocation
 * and 15-minute cross-access gates so all authenticated staff can run the desk.
 * Opening a full client/lead file still uses the normal access gate elsewhere.
 */
class OfficeVisitController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(private OfficeVisitNotificationService $officeVisitNotifications)
    {
        $this->middleware('auth:admin');
    }

    /**
     * All Vendors.
     *
     * @return Response
     */
    public function checkin(Request $request)
    {
        try {
            // Handle enhanced multi-select values - get first value if array
            $contactValue = $request->input('contact');
            if (is_array($contactValue)) {
                $contactValue = ! empty($contactValue) ? $contactValue[0] : null;
            }

            // Validate required fields - use custom validation for contact since it might be array
            $rules = [
                'assignee' => 'required|integer',
                'message' => 'required|string',
                'office' => 'required|integer',
                'utype' => 'required|string',
            ];

            $messages = [
                'assignee.required' => 'Please select an assignee.',
                'assignee.integer' => 'Invalid assignee selected.',
                'message.required' => 'Visit purpose is required.',
                'office.required' => 'Please select an office.',
                'office.integer' => 'Invalid office selected.',
                'utype.required' => 'Contact type is required. Please select a contact.',
            ];

            // Validate contact separately
            if (empty($contactValue)) {
                return redirect()->back()
                    ->withErrors(['contact' => 'Please select a contact.'])
                    ->withInput();
            }

            $contactId = (int) $contactValue;
            if ($contactId <= 0) {
                return redirect()->back()
                    ->withErrors(['contact' => 'Please select a valid contact.'])
                    ->withInput();
            }

            // Validate other fields
            $validated = $request->validate($rules, $messages);

            // Get validated data with null coalescing for safety
            $assigneeId = (int) $validated['assignee'];
            $officeId = (int) $validated['office'];
            $visitPurpose = trim($validated['message'] ?? '');

            // Normalize contact type (handle both lowercase and capitalized)
            $utypeRaw = strtolower(trim($validated['utype'] ?? ''));
            if ($utypeRaw === 'lead') {
                $contactType = 'Lead';
            } elseif ($utypeRaw === 'client') {
                $contactType = 'Client';
            } else {
                // If utype is something unexpected, try to infer from contact
                // Default to Client if we can't determine
                $contactType = 'Client';
            }

            // Verify contact exists based on type
            if ($contactType == 'Lead') {
                $clientExists = Lead::where('id', $contactId)->exists();
            } else {
                $clientExists = Admin::whereIn('type', ['client', 'lead'])->where('id', $contactId)->exists();
            }

            if (! $clientExists) {
                return redirect()->back()->with('error', 'Selected contact does not exist.');
            }

            // Verify assignee exists (staff table)
            $assigneeExists = Staff::where('id', $assigneeId)->exists();
            if (! $assigneeExists) {
                return redirect()->back()->with('error', 'Selected assignee does not exist.');
            }

            $staff = Auth::user();
            $staff = $staff instanceof Staff ? $staff : null;
            if (! BranchOffice::viewerCanInspectAllCheckIns($staff)) {
                $officeId = (int) (BranchOffice::checkInOfficeIdForStaff($staff) ?? $officeId);
            }

            // Verify office exists
            $officeExists = Branch::where('id', $officeId)->exists();
            if (! $officeExists) {
                return redirect()->back()->with('error', 'Selected office does not exist.');
            }

            // Wrap all database operations in a transaction
            DB::beginTransaction();

            try {
                // Create CheckinLog
                $obj = new CheckinLog;
                $obj->client_id = $contactId;
                $obj->user_id = $assigneeId;
                $obj->visit_purpose = $visitPurpose;
                $obj->office = $officeId;
                $obj->contact_type = $contactType;
                $obj->status = 0;
                $obj->date = date('Y-m-d');

                if (! $obj->save()) {
                    throw new \Exception('Failed to save check-in log.');
                }

                $sender = Auth::user();
                if (! $sender instanceof Staff) {
                    throw new \Exception('Failed to save notification.');
                }
                $this->officeVisitNotifications->upsert(
                    $obj,
                    (int) $assigneeId,
                    OfficeVisitNotificationService::ACTION_CHECKED_IN,
                    $sender
                );

                // Create CheckinHistory
                $checkinHistory = new CheckinHistory;
                $checkinHistory->subject = 'has created check-in';
                $checkinHistory->created_by = Auth::user()->id;
                $checkinHistory->checkin_id = $obj->id;

                if (! $checkinHistory->save()) {
                    throw new \Exception('Failed to save check-in history.');
                }

                if ($contactType === 'Client' || $contactType === 'Lead') {
                    ActivitiesLog::create([
                        'client_id' => $contactId,
                        'created_by' => Auth::user()->id,
                        'subject' => 'Office visit check-in created',
                        'description' => 'Check-in created for office visit: '.$visitPurpose,
                        'activity_type' => 'office_visit_checkin',
                        'task_status' => 0,
                        'pin' => 0,
                    ]);
                }

                // Commit transaction
                DB::commit();

                return redirect()->back()->with('success', 'Checkin updated successfully');

            } catch (\Exception $e) {
                // Rollback transaction on any error
                DB::rollBack();

                // Log the error for debugging
                Log::error('Checkin creation failed', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'request_data' => $request->except(['_token']),
                ]);

                return redirect()->back()->with('error', 'Failed to create check-in. Please try again.');
            }

        } catch (ValidationException $e) {
            // Return validation errors
            return redirect()->back()
                ->withErrors($e->errors())
                ->withInput();

        } catch (\Exception $e) {
            // Log unexpected errors
            Log::error('Unexpected error in checkin method', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->except(['_token']),
            ]);

            return redirect()->back()->with('error', config('constants.server_error') ?? 'An unexpected error occurred. Please try again.');
        }
    }

    public function getcheckin(Request $request)
    {
        $CheckinLog = CheckinLog::where('id', '=', $request->id)->first();

        if ($CheckinLog && ! $this->viewerCanAccessVisit($CheckinLog)) {
            $CheckinLog = null;
        }

        if ($CheckinLog) {
            ob_start();
            $walkInDisplay = ($CheckinLog->contact_type === 'Walk-in' || ! $CheckinLog->client_id);
            $client = $walkInDisplay ? null : $CheckinLog->resolveCrmContact();
            $visitNotes = FrontDeskCheckIn::visitNotesForCheckinLogs([(int) $CheckinLog->id]);
            $visitNote = $visitNotes[(int) $CheckinLog->id] ?? '';

            ?>
			<div class="row">
				<div class="col-md-12">
					<?php
                    if ($CheckinLog->status == 0) {
                        ?>
						<h5 class="text-warning">Waiting</h5>
						<?php
                    } elseif ($CheckinLog->status == 2) {
                        ?>
						<h5 class="text-info">Attending</h5>
						<?php
                    } elseif ($CheckinLog->status == 1) {
                        ?>
						<h5 class="text-success">Completed</h5>
						<?php
                    }
            ?>
				</div>
			</div>
			<div class="row">
					<div class="col-md-6">
						<b>Contact</b>
						<div class="clientinfo">
							<?php if ($walkInDisplay) { ?>
								<span class="text-muted">Walk-in (not linked to a CRM record)</span>
								<?php if (! empty($CheckinLog->walk_in_phone)) { ?><br><?php echo e($CheckinLog->walk_in_phone); ?><?php } ?>
								<?php if (! empty($CheckinLog->walk_in_email)) { ?><br><?php echo e($CheckinLog->walk_in_email); ?><?php } ?>
							<?php } elseif ($client) {
							    $clientLabel = CheckinLog::labelForCrmContact($client);
							    $hasName = trim($client->first_name.' '.$client->last_name) !== '';
							    ?>
								<a href="<?php echo \URL::to('/clients/detail/'.base64_encode(convert_uuencode($client->id))); ?>"><?php echo e($clientLabel); ?></a>
								<?php if ($hasName && ! empty($client->email)) { ?>
								<br>
								<?php echo e($client->email); ?>
								<?php } ?>
							<?php } else { ?>
								<span class="text-muted">Contact record unavailable</span>
							<?php } ?>
						</div>
					</div>
					<div class="col-md-6">
						<b><?php echo $CheckinLog->contact_type; ?></b>
						<br>
						<?php
                        $checkin = Branch::where('id', $CheckinLog->office)->first();
            if ($checkin) {
                echo '<a target="_blank" href="'.\URL::to('/branch/view/'.@$checkin->id).'">'.@$checkin->office_name.'</a>';
            }
            ?>

					</div>

					<div class="col-md-12">
						<div class="form-group">
							<label>Visit Purpose</label>
								<textarea class="form-control visitpurpose" data-id="<?php echo $CheckinLog->id; ?>" ><?php echo $CheckinLog->visit_purpose; ?></textarea>
						</div>
					</div>

					<div class="col-md-7">
						<table class="table">
						<thead>
								<tr>
									<th>In Person Date</th>
									<th>Session Start</th>
									<th>Session End</th>
								</tr>
						</thead>
						<tbody>
							<tr>
								<td><?php echo date('Y-m-d', strtotime($CheckinLog->created_at)); ?></td>
								<td><?php if ($CheckinLog->sesion_start != '') {
								    echo date('h:i A', strtotime($CheckinLog->sesion_start));
								} else {
								    echo '-';
								} ?></td>
								<td><?php if ($CheckinLog->sesion_end != '') {
								    echo date('h:i A', strtotime($CheckinLog->sesion_end));
								} else {
								    echo '-';
								} ?></td>
							</tr>

							</tbody>
						</table>
					</div>
					<div class="col-md-5">
						<div style="padding: 6px 8px; border-radius: 4px; background-color: rgb(84, 178, 75); margin-top: 14px;">
						<div class="row">
						<div class="col-md-6">
							<div class="ag-flex col-hr-3" style="flex-direction: column;"><p class="marginNone text-semi-bold text-white">Wait Time</p> <p class="marginNone small  text-white"><?php if ($CheckinLog->status == 0) { ?><span id="waitcount"> 00h 0m 0s </span><?php } elseif ($CheckinLog->status == 2) {
							    echo '<span>'.$CheckinLog->wait_time.'</span>';
							} elseif ($CheckinLog->status == 1) {
							    echo '<span>'.$CheckinLog->wait_time.'</span>';
							} else {
							    echo '<span >-</span>';
							} ?></p></div></div>
							<div class="col-md-6">
							<div class="ag-flex" style="flex-direction: column;"><p class="marginNone text-semi-bold  text-white">Attend Time</p> <p class="marginNone small  text-white"><?php if ($CheckinLog->status == 2) { ?><span id="attendtime"> 00h 0m 0s </span><?php } elseif ($CheckinLog->status == 1) {
							    echo '<span>'.$CheckinLog->attend_time.'</span>';
							} else {
							    echo '<span >-</span>';
							} ?>

							</p></div></div>
							</div>
						</div>
					</div>
					<div class="col-md-7">
						<b>In Person Assignee </b> <a class="openassignee" href="javascript:;" title="Change Person Assignee" aria-label="Change Person Assignee"><?php echo IconHelper::fromLegacy('fa fa-edit'); ?></a>
						<br>
						<?php
                        $admin = Staff::find($CheckinLog->user_id);
            ?>
						<a href=""><?php echo @$admin->first_name.' '.@$admin->last_name; ?></a>
						<br>
						<span><?php echo @$admin->email; ?></span>
						<div class="assignee" style="display:none; margin-top: 8px;">
						    <div class="row align-items-center">
						        <div class="col-md-9">
						            <select class="form-control mm-select" id="changeassignee" name="changeassignee">
						                 <?php
                                foreach (Staff::orderby('first_name', 'ASC')->get() as $staffOption) {
                                    $branchname = Branch::where('id', $staffOption->office_id)->first();
                                    $isSelected = ((int) $staffOption->id === (int) $CheckinLog->user_id);
                                    ?>
												<option value="<?php echo $staffOption->id; ?>"<?php echo $isSelected ? ' selected' : ''; ?>><?php echo $staffOption->first_name.' '.$staffOption->last_name.' ('.@$branchname->office_name.')'; ?></option>
										<?php } ?>
									</select>
								</div>
								<div class="col-md-3" style="display:flex; align-items:center; gap:6px; flex-wrap:nowrap;">
									<a class="saveassignee btn btn-success" data-id="<?php echo $CheckinLog->id; ?>" href="javascript:;" style="white-space:nowrap;">Save</a>
									<a class="closeassignee" href="javascript:;"><?php echo IconHelper::fromLegacy('fa fa-times'); ?></a>
								</div>
							</div>
						</div>
					</div>

					<div class="col-md-5">
					<?php
                    if ($CheckinLog->status == 0) {
                        ?>
						<a data-id="<?php echo $CheckinLog->id; ?>" href="javascript:;" class="btn btn-success attendsession">Attend Session</a>
					<?php } elseif ($CheckinLog->status == 2) { ?>
						<a data-id="<?php echo $CheckinLog->id; ?>" href="javascript:;" class="btn btn-success completesession">Complete Session</a>
					<?php } ?>
					</div>
					<input type="hidden" value="" id="waitcountdata">
					<input type="hidden" value="" id="attendcountdata">
					<div class="col-md-12">
						<div class="form-group">
							<label>Comment</label>
							<textarea class="form-control visit_comment" name="comment"><?php echo e($visitNote); ?></textarea>
						</div>
						<div class="form-group">
							<button data-id="<?php echo $CheckinLog->id; ?>" type="button" class="savevisitcomment btn btn-primary">Save</button>
						</div>
					</div>

					<div class="col-md-12">
						<h4>Logs</h4>
						<div class="logsdata">
						<?php
                            $logslist = CheckinHistory::where('checkin_id', $CheckinLog->id)->orderby('created_at', 'DESC')->get();
            foreach ($logslist as $llist) {
                $admin = Staff::find($llist->created_by);
                ?>
							<div class="logsitem">
								<div class="row">
									<div class="col-md-7">
										<span class="ag-avatar"><?php echo $admin ? substr($admin->first_name ?? '', 0, 1) : '?'; ?></span>
										<span class="text_info"><span><?php echo $admin ? ($admin->first_name ?? '') : 'System'; ?></span><?php echo $llist->subject; ?></span>
									</div>
									<div class="col-md-5">
										<span class="logs_date"><?php echo date('d M Y h:i A', strtotime($llist->created_at)); ?></span>
									</div>
									<?php if ($llist->description != '') { ?>
									<div class="col-md-12 logs_comment">
										<p><?php echo $llist->description; ?></p>
									</div>
									<?php } ?>
								</div>
							</div>
						<?php } ?>
						</div>
					</div>
				</div>
				<script>
				function pretty_time_stringd(num) {
					return ( num < 10 ? "0" : "" ) + num;
				}
				var start = new Date('<?php echo date('Y-m-d H:i:s', strtotime($CheckinLog->created_at)); ?>');
				setInterval(function() {
				  var total_seconds = (new Date - start) / 1000;

				  var hours = Math.floor(total_seconds / 3600);
				  total_seconds = total_seconds % 3600;

				  var minutes = Math.floor(total_seconds / 60);
				  total_seconds = total_seconds % 60;

				  var seconds = Math.floor(total_seconds);

				  hours = pretty_time_stringd(hours);
				  minutes = pretty_time_stringd(minutes);
				  seconds = pretty_time_stringd(seconds);

				  var currentTimeString = hours + "h:" + minutes + "m:" + seconds+'s';

				  $('#waitcount').text(currentTimeString);
				  $('#waitcountdata').val(currentTimeString);
				}, 1000);
				<?php
                if ($CheckinLog->status == 2) {
                    ?>
					var start = new Date('<?php echo date('Y-m-d H:i:s', strtotime($CheckinLog->sesion_start)); ?>');
				setInterval(function() {
				  var total_seconds = (new Date - start) / 1000;

				  var hours = Math.floor(total_seconds / 3600);
				  total_seconds = total_seconds % 3600;

				  var minutes = Math.floor(total_seconds / 60);
				  total_seconds = total_seconds % 60;

				  var seconds = Math.floor(total_seconds);

				  hours = pretty_time_stringd(hours);
				  minutes = pretty_time_stringd(minutes);
				  seconds = pretty_time_stringd(seconds);

				  var currentTimeString = hours + "h:" + minutes + "m:" + seconds+'s';

				  $('#attendtime').text(currentTimeString);
				  $('#attendcountdata').val(currentTimeString);
				}, 1000);
					<?php
                }
            ?>
				</script>
			<?php
            return ob_get_clean();
        }

    }

    public function update_visit_purpose(Request $request)
    {
        $obj = CheckinLog::find($request->id);
        $obj->visit_purpose = $request->visit_purpose;
        $saved = $obj->save();
        if ($saved) {
            $response['status'] = true;
            $response['message'] = 'saved successfully';
        } else {
            $response['status'] = false;
            $response['message'] = 'Please try again';
        }
        echo json_encode($response);
    }

    public function update_visit_comment(Request $request)
    {
        $visit = CheckinLog::query()->find($request->id);
        if (! $visit || ! $this->viewerCanAccessVisit($visit)) {
            echo json_encode(['status' => false, 'message' => 'Visit not found.']);

            return;
        }

        $objs = new CheckinHistory;
        $objs->subject = 'has commented';
        $objs->created_by = Auth::user()->id;
        $objs->checkin_id = $request->id;
        $objs->description = $request->visit_comment;
        $saved = $objs->save();
        if ($saved) {
            $response['status'] = true;
            $response['message'] = 'saved successfully';
        } else {
            $response['status'] = false;
            $response['message'] = 'Please try again';
        }
        echo json_encode($response);
    }

    public function change_assignee(Request $request)
    {
        $objs = CheckinLog::find($request->id);
        if (! $objs || ! $this->viewerCanAccessVisit($objs)) {
            echo json_encode(['status' => false, 'message' => 'Visit not found.']);

            return;
        }
        $objs->user_id = $request->assinee;

        $saved = $objs->save();
        if ($saved) {
            $assignee = Auth::user();
            if ($assignee instanceof Staff) {
                $this->officeVisitNotifications->upsert(
                    $objs,
                    (int) $request->assinee,
                    OfficeVisitNotificationService::ACTION_REASSIGNED,
                    $assignee
                );
            }

            $response['status'] = true;
            $response['message'] = 'Updated successfully';
        } else {
            $response['status'] = false;
            $response['message'] = 'Please try again';
        }
        echo json_encode($response);
    }

    /**
     * Waiting-tab only: assign a migrate-enquiry visit (+ linked lead) to allowlisted staff.
     */
    public function setMigrateEnquiryAssignee(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
            'assignee_id' => ['required', 'integer'],
        ]);

        $visit = CheckinLog::query()->find((int) $validated['id']);
        if (! $visit || ! $this->viewerCanAccessVisit($visit)) {
            return response()->json([
                'status' => false,
                'message' => 'Visit not found.',
            ], 404);
        }

        if ((int) $visit->status !== 0 || ! LeadMigrateInviteChannels::isMigrateEnquiryVisit($visit->visit_purpose)) {
            return response()->json([
                'status' => false,
                'message' => 'Set Assignee is only available for Migration Client Enquiry waiting visits.',
            ], 422);
        }

        $assigneeId = (int) $validated['assignee_id'];
        if (! LeadMigrateInviteChannels::isAllowedMigrateAssigneeStaffId($assigneeId)) {
            return response()->json([
                'status' => false,
                'message' => 'Selected staff is not allowed for this assignment.',
            ], 422);
        }

        $actor = Auth::user();
        if (! $actor instanceof Staff) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        try {
            DB::transaction(function () use ($visit, $assigneeId): void {
                $visit->user_id = $assigneeId;
                $visit->save();

                if ($visit->client_id && $visit->contact_type === 'Lead') {
                    Admin::query()
                        ->whereKey((int) $visit->client_id)
                        ->where('type', 'lead')
                        ->update([
                            'user_id' => $assigneeId,
                            'updated_at' => now(),
                        ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Migrate enquiry set assignee failed', [
                'checkin_id' => $visit->id,
                'assignee_id' => $assigneeId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Please try again.',
            ], 500);
        }

        $visit->refresh();

        try {
            $this->officeVisitNotifications->upsert(
                $visit,
                $assigneeId,
                OfficeVisitNotificationService::ACTION_REASSIGNED,
                $actor
            );
        } catch (\Throwable $e) {
            Log::warning('Migrate enquiry assignee notification failed', [
                'checkin_id' => $visit->id,
                'assignee_id' => $assigneeId,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Assignee updated successfully.',
        ]);
    }

    /**
     * Waiting-tab only: assign a public check-in visit to the same allowlisted staff.
     * Does not change Migration Client Enquiry assignment.
     */
    public function setPublicCheckInAssignee(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
            'assignee_id' => ['required', 'integer'],
        ]);

        $visit = CheckinLog::query()->find((int) $validated['id']);
        if (! $visit || ! $this->viewerCanAccessVisit($visit)) {
            return response()->json([
                'status' => false,
                'message' => 'Visit not found.',
            ], 404);
        }

        if (! in_array((int) $visit->status, [0, 2], true) || ! FrontDeskCheckIn::isPublicCheckInLog((int) $visit->id)) {
            return response()->json([
                'status' => false,
                'message' => 'Set Assignee is only available for open public check-in visits.',
            ], 422);
        }

        $assigneeId = (int) $validated['assignee_id'];
        if (! LeadMigrateInviteChannels::isAllowedMigrateAssigneeStaffId($assigneeId)) {
            return response()->json([
                'status' => false,
                'message' => 'Selected staff is not allowed for this assignment.',
            ], 422);
        }

        $actor = Auth::user();
        if (! $actor instanceof Staff) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        try {
            DB::transaction(function () use ($visit, $assigneeId): void {
                $visit->user_id = $assigneeId;
                $visit->save();

                if ($visit->client_id && $visit->contact_type === 'Lead') {
                    Admin::query()
                        ->whereKey((int) $visit->client_id)
                        ->where('type', 'lead')
                        ->update([
                            'user_id' => $assigneeId,
                            'updated_at' => now(),
                        ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Public check-in set assignee failed', [
                'checkin_id' => $visit->id,
                'assignee_id' => $assigneeId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Please try again.',
            ], 500);
        }

        $visit->refresh();

        try {
            $this->officeVisitNotifications->upsert(
                $visit,
                $assigneeId,
                OfficeVisitNotificationService::ACTION_REASSIGNED,
                $actor
            );
        } catch (\Throwable $e) {
            Log::warning('Public check-in assignee notification failed', [
                'checkin_id' => $visit->id,
                'assignee_id' => $assigneeId,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Assignee updated successfully.',
        ]);
    }

    public function attend_session(Request $request)
    {
        $obj = CheckinLog::find($request->id);
        if (! $obj || ! $this->viewerCanAccessVisit($obj)) {
            echo json_encode(['status' => false, 'message' => 'Visit not found.']);

            return;
        }
        $obj->sesion_start = date('Y-m-d H:i');
        $obj->wait_time = $request->waitcountdata;

        if ($request->waitingtype == 1) { // waiting type = Pls send
            $obj->status = 2; // attending session
        } else {  // waiting type = waiting
            $obj->status = 0; // waiting session
            $obj->wait_type = 1; // waiting type = Pls send
        }

        $saved = $obj->save();

        if ($saved && (int) $request->waitingtype !== 1) {
            $sender = Auth::user();
            $receiverId = (int) (BranchOffice::receptionStaffIdForOffice(
                BranchOffice::resolvedCheckInOfficeId($obj->office)
            ) ?? 0);
            if ($sender instanceof Staff && $receiverId > 0) {
                $this->officeVisitNotifications->upsert(
                    $obj,
                    $receiverId,
                    OfficeVisitNotificationService::ACTION_PLEASE_SEND,
                    $sender
                );
            }
        }

        $objs = new CheckinHistory;
        $objs->subject = 'has started session';
        $objs->created_by = Auth::user()->id;
        $objs->checkin_id = $request->id;
        $saved = $objs->save();
        if ($saved) {
            $crmForLog = $obj->resolveCrmContact();
            if ($crmForLog) {
                ActivitiesLog::create([
                    'client_id' => $crmForLog->id,
                    'created_by' => Auth::user()->id,
                    'subject' => 'Office visit session started',
                    'description' => 'Session started for office visit (check-in #'.$obj->id.')',
                    'activity_type' => 'office_visit_attend',
                    'task_status' => 0,
                    'pin' => 0,
                ]);
            }
            $response['status'] = true;
            $response['message'] = 'saved successfully';
        } else {
            $response['status'] = false;
            $response['message'] = 'Please try again';
        }
        echo json_encode($response);
    }

    public function complete_session(Request $request)
    {
        $obj = CheckinLog::find($request->id);
        if (! $obj || ! $this->viewerCanAccessVisit($obj)) {
            echo json_encode(['status' => false, 'message' => 'Visit not found.']);

            return;
        }
        $obj->sesion_end = date('Y-m-d H:i');
        $obj->attend_time = $request->attendcountdata;
        $obj->status = 1;
        $saved = $obj->save();

        $objs = new CheckinHistory;
        $objs->subject = 'has completed session';
        $objs->created_by = Auth::user()->id;
        $objs->checkin_id = $request->id;
        $saved = $objs->save();
        if ($saved) {
            $crmForLog = $obj->resolveCrmContact();
            if ($crmForLog) {
                ActivitiesLog::create([
                    'client_id' => $crmForLog->id,
                    'created_by' => Auth::user()->id,
                    'subject' => 'Office visit session completed',
                    'description' => 'Session completed for office visit (check-in #'.$obj->id.')',
                    'activity_type' => 'office_visit_complete',
                    'task_status' => 0,
                    'pin' => 0,
                ]);
            }
            $response['status'] = true;
            $response['message'] = 'saved successfully';
        } else {
            $response['status'] = false;
            $response['message'] = 'Please try again';
        }
        echo json_encode($response);
    }

    public function waiting(Request $request)
    {
        return $this->renderOfficeVisitTab($request, 'waiting', 0);
    }

    public function attending(Request $request)
    {
        return $this->renderOfficeVisitTab($request, 'attending', 2);
    }

    public function completed(Request $request)
    {
        return $this->renderOfficeVisitTab($request, 'completed', 1);
    }

    private function renderOfficeVisitTab(Request $request, string $activeTab, int $status): View|RedirectResponse
    {
        if ($request->filled('t')) {
            Notification::markReadIfOwned((int) $request->query('t'), (int) Auth::id());
        }

        $checkinId = (int) $request->query('checkin', 0);
        if ($checkinId > 0) {
            $target = CheckinLog::query()->find($checkinId);
            if ($target && $this->viewerCanAccessVisit($target)) {
                $correctTab = match ((int) $target->status) {
                    2 => 'attending',
                    1 => 'completed',
                    default => 'waiting',
                };
                if ($correctTab !== $activeTab) {
                    return redirect()->to(NotificationUrl::withQuery(
                        url('/office-visits/'.$correctTab),
                        $request->except('page')
                    ));
                }
            }
        }

        $officeId = $this->officeFilterFromRequest($request);
        $query = CheckinLog::where('status', '=', $status)->forOfficeVisitViewer($officeId);
        if ($checkinId > 0) {
            $query->where('id', $checkinId);
        }
        $totalData = (clone $query)->count();
        $lists = $query->with('assignee')->sortable(['id' => 'desc'])->paginate(config('constants.limit'));
        $tabCounts = CheckinLog::officeVisitTabCounts($officeId);
        $checkinLogIds = $lists->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return view('crm.officevisits.index', array_merge(
            compact('lists', 'totalData', 'activeTab'),
            [
                'InPersonCount_waiting_type' => $tabCounts['waiting'],
                'InPersonCount_attending_type' => $tabCounts['attending'],
                'InPersonCount_completed_type' => $tabCounts['completed'],
                'migrateAssigneeStaff' => in_array($activeTab, ['waiting', 'attending'], true)
                    ? LeadMigrateInviteChannels::resolveMigrateAssigneeStaff()
                    : collect(),
                'publicCheckInLogIds' => in_array($activeTab, ['waiting', 'attending'], true)
                    ? FrontDeskCheckIn::publicCheckInLogIds($checkinLogIds)
                    : [],
                'visitNotesByLogId' => FrontDeskCheckIn::visitNotesForCheckinLogs($checkinLogIds),
                'canInspectAllCheckInBranches' => BranchOffice::viewerCanInspectAllCheckIns(
                    Auth::user() instanceof Staff ? Auth::user() : null
                ),
                'viewerCheckInOfficeId' => $officeId,
            ]
        ));
    }

    private function officeFilterFromRequest(Request $request): ?int
    {
        $staff = Auth::user();

        return BranchOffice::checkInOfficeFilterForViewer(
            $staff instanceof Staff ? $staff : null,
            $request->input('office')
        );
    }

    private function viewerCanAccessVisit(CheckinLog $visit): bool
    {
        $staff = Auth::user();

        return BranchOffice::viewerCanAccessCheckInOffice(
            $staff instanceof Staff ? $staff : null,
            $visit->office
        );
    }
}
