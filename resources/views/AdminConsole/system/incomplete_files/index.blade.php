@extends('layouts.crm_client_detail')
@section('title', 'Incomplete files')

@section('content')
<div class="main-content">
	<section class="section">
		<div class="section-body">
			<div class="server-error">
				@include('../Elements/flash-message')
			</div>
			<div class="row">
				<div class="col-3 col-md-3 col-lg-3">
					@include('../Elements/CRM/setting')
				</div>
				<div class="col-9 col-md-9 col-lg-9">
					<div class="card">
						<div class="card-header">
							<h4>Incomplete files</h4>
							<div class="card-header-action">
								<span>{{ $totalData }} remaining</span>
							</div>
						</div>
						<div class="card-body">
							<form method="GET" action="{{ route('adminconsole.system.incomplete-files.index') }}" class="form-inline mb-3">
								<label class="mr-2" for="incomplete_type">Type</label>
								<select name="type" id="incomplete_type" class="form-control mr-2" onchange="this.form.submit()">
									<option value="">All types</option>
									@foreach($typeLabels as $value => $label)
										<option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
									@endforeach
								</select>
							</form>
							<div class="table-responsive">
								<table class="table text_wrap">
									<thead>
										<tr>
											<th>Type</th>
											<th>Name</th>
											<th>File number</th>
											<th>Current branch</th>
											<th>Missing</th>
											<th>Record</th>
											<th>Assign branch</th>
										</tr>
									</thead>
									<tbody>
										@forelse($rows as $row)
											<tr>
												<td>{{ $row['type_label'] }}</td>
												<td>{{ $row['name'] }}</td>
												<td>{{ $row['file_number'] !== '' ? $row['file_number'] : '—' }}</td>
												<td>{{ $row['current_branch'] }}</td>
												<td>{{ $row['missing'] }}</td>
												<td><a href="{{ $row['url'] }}">Open</a></td>
												<td>
													@if($row['can_assign'])
														<form method="POST" action="{{ route('adminconsole.system.incomplete-files.assign') }}" class="form-inline">
															@csrf
															<input type="hidden" name="type" value="{{ $row['type'] }}">
															<input type="hidden" name="id" value="{{ $row['id'] }}">
															@if($type !== '')
																<input type="hidden" name="type_filter" value="{{ $type }}">
															@endif
															<select name="office_id" class="form-control form-control-sm mr-1" required>
																<option value="">Select branch</option>
																@foreach($offices as $office)
																	<option value="{{ $office->id }}">{{ $office->office_name }}</option>
																@endforeach
															</select>
															<button type="submit" class="btn btn-sm btn-primary">Assign</button>
														</form>
													@else
														<span class="text-muted">Listed until cleaned up</span>
													@endif
												</td>
											</tr>
										@empty
											<tr>
												<td colspan="7" style="text-align:center;">No incomplete files</td>
											</tr>
										@endforelse
									</tbody>
								</table>
							</div>
							@if($totalData > $perPage)
								@php
									$lastPage = (int) ceil($totalData / $perPage);
								@endphp
								<div class="mt-3">
									@if($page > 1)
										<a href="{{ route('adminconsole.system.incomplete-files.index', ['type' => $type, 'page' => $page - 1]) }}">Previous</a>
									@endif
									<span class="mx-2">Page {{ $page }} of {{ $lastPage }}</span>
									@if($page < $lastPage)
										<a href="{{ route('adminconsole.system.incomplete-files.index', ['type' => $type, 'page' => $page + 1]) }}">Next</a>
									@endif
								</div>
							@endif
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
</div>
@endsection
