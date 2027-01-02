@extends('layouts.crm_client_detail')
@section('title', 'Branch setup')

@section('content')
<div class="main-content">
    <section class="section">
        <div class="section-body">
            <div class="card">
                <div class="card-header">
                    <h4>Complete {{ $branch->office_name ?? 'branch' }} setup</h4>
                </div>
                <div class="card-body">
                    <p>This branch still needs the items below before it can run as its own CRM. Only the missing details are shown. Principal MARA agent is optional for now.</p>
                    <ul>
                        @foreach ($missing as $item)
                            <li>{{ $item['label'] }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <form action="{{ route('branch-setup.update') }}" method="POST" autocomplete="off">
                @csrf
                <div class="card">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 col-md-6">
                                @include('AdminConsole.partials.principal_mara_select', [
                                    'principalCandidates' => $principalCandidates ?? collect(),
                                    'selectedPrincipalId' => old('principal_staff_id', $branch->principal_staff_id ?? null),
                                ])
                                <small class="form-text text-muted">Optional for now. You can save the other missing details without choosing a principal.</small>
                            </div>
                            @if (in_array('address', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="address">Address</label>
                                        <input type="text" name="address" id="address" class="form-control" value="{{ old('address', $branch->address ?? '') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <div class="form-group">
                                        <label for="city">City</label>
                                        <input type="text" name="city" id="city" class="form-control" value="{{ old('city', $branch->city ?? '') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <div class="form-group">
                                        <label for="state">State</label>
                                        <input type="text" name="state" id="state" class="form-control" value="{{ old('state', $branch->state ?? '') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('phone', $missingKeys, true))
                                <div class="col-12 col-md-4">
                                    <div class="form-group">
                                        <label for="phone">Phone</label>
                                        <input type="text" name="phone" id="phone" class="form-control" value="{{ old('phone', $branch->phone ?? '') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('invoice', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="invoice_legal_name">Invoice legal name</label>
                                        <input type="text" name="invoice_legal_name" id="invoice_legal_name" class="form-control" value="{{ old('invoice_legal_name', $branch->invoice_legal_name ?? '') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="invoice_abn">Invoice ABN</label>
                                        <input type="text" name="invoice_abn" id="invoice_abn" class="form-control" value="{{ old('invoice_abn', $branch->invoice_abn ?? '') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="invoice_email">Invoice email</label>
                                        <input type="email" name="invoice_email" id="invoice_email" class="form-control" value="{{ old('invoice_email', $branch->invoice_email ?? '') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="invoice_phone">Invoice phone</label>
                                        <input type="text" name="invoice_phone" id="invoice_phone" class="form-control" value="{{ old('invoice_phone', $branch->invoice_phone ?? '') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('sms', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="sms_sender_id">SMS sender</label>
                                        <input type="text" name="sms_sender_id" id="sms_sender_id" class="form-control" value="{{ old('sms_sender_id', $branch->sms_sender_id ?? '') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('hubdoc', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="hubdoc_email">Hubdoc email</label>
                                        <input type="email" name="hubdoc_email" id="hubdoc_email" class="form-control" value="{{ old('hubdoc_email', $branch->hubdoc_email ?? '') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('mailbox', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="mailbox_email">Sender mailbox</label>
                                        <input type="email" name="mailbox_email" id="mailbox_email" class="form-control" value="{{ old('mailbox_email') }}" placeholder="branch@example.com">
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="mailbox_display_name">Mailbox display name</label>
                                        <input type="text" name="mailbox_display_name" id="mailbox_display_name" class="form-control" value="{{ old('mailbox_display_name') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('team', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="team_name">Team name</label>
                                        <input type="text" name="team_name" id="team_name" class="form-control" value="{{ old('team_name') }}">
                                    </div>
                                </div>
                            @endif
                            @if (in_array('booking', $missingKeys, true))
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="consultant_name">Booking consultant</label>
                                        <input type="text" name="consultant_name" id="consultant_name" class="form-control" value="{{ old('consultant_name') }}">
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="form-group">
                                        <label for="consultant_email">Consultant email</label>
                                        <input type="email" name="consultant_email" id="consultant_email" class="form-control" value="{{ old('consultant_email') }}">
                                    </div>
                                </div>
                            @endif
                        </div>
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                {{ $errors->first() }}
                            </div>
                        @endif
                        <button type="submit" class="btn btn-primary">Save branch setup</button>
                    </div>
                </div>
            </form>
        </div>
    </section>
</div>
@endsection
