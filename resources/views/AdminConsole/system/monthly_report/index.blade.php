@extends('layouts.crm_client_detail')
@section('title', 'Monthly report')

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
							<h4>Monthly report</h4>
						</div>
						<div class="card-body">
							<p>Review of branch earnings for {{ $period['label'] }}. Australia/Melbourne time. This report does not freeze the month or invoice a branch.</p>
							<form method="GET" action="{{ route('adminconsole.system.monthly-report.index') }}" class="form-inline mb-3">
								<label class="mr-2" for="report_month">Month</label>
								<input type="month" id="report_month" name="month" class="form-control mr-2" value="{{ $period['month'] }}">
								<button type="submit" class="btn btn-primary">Show</button>
							</form>
							<div class="table-responsive">
								<table class="table text_wrap">
									<thead>
										<tr>
											<th>Branch</th>
											<th>Invoiced</th>
											<th>Fees collected</th>
											<th>Office receipts</th>
											<th>Refunds</th>
											<th>Deposits</th>
											<th>Disbursements</th>
											<th>GST</th>
											<th></th>
										</tr>
									</thead>
									<tbody>
										@foreach($rows as $row)
											<tr>
												<td>{{ $row['name'] }}</td>
												<td>{{ number_format($row['invoiced'], 2) }}</td>
												<td>{{ number_format($row['fees_collected'], 2) }}</td>
												<td>{{ number_format($row['office_receipts'], 2) }}</td>
												<td>{{ number_format($row['refunds'], 2) }}</td>
												<td>{{ number_format($row['deposits'], 2) }}</td>
												<td>{{ number_format($row['disbursements'], 2) }}</td>
												<td>{{ number_format($row['gst'], 2) }}</td>
												<td>
													<a href="{{ route('adminconsole.system.monthly-report.show', ['branch' => $row['key'], 'month' => $period['month']]) }}">Listing</a>
												</td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
							@if(($datesToCorrect ?? collect())->isNotEmpty())
								<h5 class="mt-4">Dates to correct</h5>
								<p>These receipts have a missing or unreadable date, so they are not included in the month totals.</p>
								<div class="table-responsive">
									<table class="table text_wrap">
										<thead>
											<tr>
												<th>Date</th>
												<th>Type</th>
												<th>Reference</th>
												<th>Client</th>
												<th>Matter</th>
												<th>Branch</th>
											</tr>
										</thead>
										<tbody>
											@foreach($datesToCorrect as $row)
												<tr>
													<td>{{ $row['date'] }}</td>
													<td>{{ $row['type'] }}</td>
													<td>{{ $row['reference'] }}</td>
													<td>{{ $row['client'] !== '' ? $row['client'] : '—' }}</td>
													<td>{{ $row['matter'] !== '' ? $row['matter'] : '—' }}</td>
													<td>{{ $row['branch'] }}</td>
												</tr>
											@endforeach
										</tbody>
									</table>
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
