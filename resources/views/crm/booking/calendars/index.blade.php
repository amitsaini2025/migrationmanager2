@extends('layouts.crm_client_detail')
@section('title', 'Branch calendars')

@section('content')
<div class="section-body">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h4>
                        @icon('fa-calendar-alt', ['class' => 'mr-2'])
                        {{ $officeName }} calendars
                    </h4>
                    <div class="card-header-action">
                        <a href="{{ route('booking.appointments.index') }}" class="btn btn-sm btn-secondary">
                            @icon('fa-list') Bookings
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted">These calendars belong to {{ $officeName }} only. Other branches cannot see them.</p>

                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif

                    @if($canManage)
                        <form method="POST" action="{{ route('booking.calendars.store') }}" class="mb-4">
                            @csrf
                            <div class="row">
                                <div class="col-md-5">
                                    <label for="calendar_name">Calendar name</label>
                                    <input type="text" name="name" id="calendar_name" class="form-control" value="{{ old('name') }}" required maxlength="191">
                                </div>
                                <div class="col-md-5">
                                    <label for="calendar_email">Email (optional)</label>
                                    <input type="email" name="email" id="calendar_email" class="form-control" value="{{ old('email') }}" maxlength="191">
                                </div>
                                <div class="col-md-2">
                                    <label>&nbsp;</label>
                                    <button type="submit" class="btn btn-primary btn-block">Create calendar</button>
                                </div>
                            </div>
                            @if($errors->any())
                                <div class="text-danger mt-2">{{ $errors->first() }}</div>
                            @endif
                        </form>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Calendar</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($calendars as $calendar)
                                    <tr>
                                        <td>{{ $calendar->name }}</td>
                                        <td>{{ $calendar->calendar_type }}</td>
                                        <td>{{ $calendar->is_active ? 'Active' : 'Inactive' }}</td>
                                        <td>
                                            @if($calendar->is_active && ! in_array($calendar->calendar_type, ['paid'], true))
                                                <a href="{{ route('booking.appointments.calendar', ['type' => $calendar->calendar_type]) }}" class="btn btn-sm btn-primary">Open</a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4">No calendars yet. Create the first calendar for this branch.</td>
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
@endsection
