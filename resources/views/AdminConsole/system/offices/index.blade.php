@extends('layouts.crm_client_detail')
@section('title', 'Branches')

@section('styles')
<style>
    .offices-list-page .card-body,
    .offices-list-page .table-responsive,
    .offices-list-page .table-responsive table,
    .offices-list-page .table-responsive td {
        overflow: visible !important;
    }
    .offices-list-page .table-responsive .dropdown-menu {
        z-index: 1050;
    }
    .offices-list-page .dropdown-menu form {
        margin: 0;
    }
    .offices-list-page .dropdown-menu button.dropdown-item {
        width: 100%;
    }
</style>
@endsection

@section('content')

<!-- Main Content -->
<div class="main-content">
	<section class="section">
		<div class="section-body">
			<div class="server-error">
				@include('../Elements/flash-message')
			</div>
			<div class="custom-error-msg">
			</div>
			<div class="row">
				<div class="col-3 col-md-3 col-lg-3">
					@include('../Elements/CRM/setting')
				</div>
				<div class="col-9 col-md-9 col-lg-9 offices-list-page">
					<div class="card">
						<div class="card-header">
							<h4>All Branches</h4>
							<div class="card-header-action">
								<a href="{{route('adminconsole.system.offices.create')}}" class="btn btn-primary">Create Branch</a>
							</div>
						</div>
						<div class="card-body">
							<div class="table-responsive"> 
								<table class="table text_wrap">
									<thead>
										<tr>
											<th>Name</th>
											<th>City</th>
											<th>Country</th>
											<th>Mobile</th>
											<th>Phone</th>
											<th>Contact Person</th>
											<th>Principal MARA agent</th>
											<th>Action</th>
										</tr> 
									</thead>
									@if(@$totalData !== 0)
									@foreach (@$lists as $list)
									<tbody class="tdata">	
										<tr id="id_{{@$list->id}}">
											<td><a href="{{route('adminconsole.system.offices.view', $list->id)}}">{{ @$list->office_name == "" ? config('constants.empty') : Str::limit(@$list->office_name, '50', '...') }}</a></td> 
											<td>{{ @$list->city == "" ? config('constants.empty') : Str::limit(@$list->city, '50', '...') }}</td> 
											<td>{{ @$list->country == "" ? config('constants.empty') : Str::limit(@$list->country, '50', '...') }}</td> 
											<td>{{ @$list->mobile == "" ? config('constants.empty') : Str::limit(@$list->mobile, '50', '...') }}</td> 
											<td>{{ @$list->phone == "" ? config('constants.empty') : Str::limit(@$list->phone, '50', '...') }}</td> 
											<td>{{ @$list->contact_person == "" ? config('constants.empty') : Str::limit(@$list->contact_person, '50', '...') }}</td>
											<td>
												{{ $list->principal ? trim($list->principal->first_name.' '.$list->principal->last_name) : config('constants.empty') }}
												@if($list->principal && \App\Support\BranchOffice::principalNeedsReplacement((int) $list->principal_staff_id, (int) $list->id))
													<br><small class="text-warning">Needs replacement</small>
												@endif
											</td>
											<td>
												<div class="dropdown d-inline" data-bs-display="static">
													<button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-haspopup="true" aria-expanded="false">Action</button>
													<div class="dropdown-menu dropdown-menu-end">
														<a class="dropdown-item has-icon" href="{{route('adminconsole.system.offices.edit', base64_encode(convert_uuencode(@$list->id)))}}">@icon('fa-edit') Edit</a>
														<form method="post" action="{{ route('adminconsole.system.offices.destroy', $list->id) }}" onsubmit="return confirm('Are you sure you want to delete this branch?');">
															@csrf
															@method('DELETE')
															<button type="submit" class="dropdown-item has-icon">@icon('fa-trash') Delete</button>
														</form>
													</div>
												</div>								  
											</td>
										</tr>	
									@endforeach	
									</tbody>
									@else
									<tbody>
										<tr>
											<td style="text-align:center;" colspan="8">
												No Record found
											</td>
										</tr>
									</tbody>
									@endif
								</table> 
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
</div>

@endsection