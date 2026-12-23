@extends('layouts.crm_client_detail')
@section('title', 'Monthly report listing')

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
							<h4>{{ $branchName }} listing — {{ $period['label'] }}</h4>
							<div class="card-header-action">
								<a href="{{ route('adminconsole.system.monthly-report.index', ['month' => $period['month']]) }}" class="btn btn-primary">Back to monthly report</a>
							</div>
						</div>
						<div class="card-body">
							<div class="table-responsive">
								<table class="table text_wrap">
									<thead>
										<tr>
											<th>Date</th>
											<th>Type</th>
											<th>Reference</th>
											<th>Client</th>
											<th>Matter</th>
											<th>Amount</th>
											<th>GST</th>
										</tr>
									</thead>
									<tbody>
										@forelse($lines as $line)
											<tr>
												<td>{{ $line['date'] }}</td>
												<td>{{ $line['type'] }}</td>
												<td>{{ $line['reference'] }}</td>
												<td>{{ $line['client'] !== '' ? $line['client'] : '—' }}</td>
												<td>{{ $line['matter'] !== '' ? $line['matter'] : '—' }}</td>
												<td>{{ number_format($line['amount'], 2) }}</td>
												<td>{{ number_format($line['gst'], 2) }}</td>
											</tr>
										@empty
											<tr>
												<td colspan="7" style="text-align:center;">No money recorded for this branch and month</td>
											</tr>
										@endforelse
									</tbody>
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
