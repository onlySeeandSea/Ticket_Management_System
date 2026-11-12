{{-- Printable replica of the paper Transactions Form (FM-TM-MIS-03), filled from the record. --}}
@php
    $form = config('helpdesk.forms.transaction_form');
    $t = $ticket;
    $chk = fn (bool $on) => '<span class="box">'.($on ? '&#10003;' : '').'</span>';
    $specify = collect($t->category_details ?? [])->firstWhere('key', 'specify')['value'] ?? null;
@endphp
@extends('print.layout', ['title' => 'Transactions Form '.$t->ticket_number])

@section('styles')
    .frame { border: 1.5px solid #000; }
    .hdr { display: flex; align-items: center; padding: 8px 10px; border-bottom: 1.5px solid #000; position: relative; }
    .hdr img { width: 70px; height: 70px; }
    .hdr .title { flex: 1; text-align: center; }
    .hdr h1 { margin: 0; font-size: 20px; letter-spacing: 1px; }
    .doc { position: absolute; top: -34px; right: 0; font-size: 9px; text-align: right; line-height: 1.2; }
    .row { display: flex; border-bottom: 1px solid #000; }
    .row > div { padding: 5px 8px; }
    .line { border-bottom: 1px solid #000; display: inline-block; min-width: 120px; padding: 0 4px; font-weight: bold; }
    .cols { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 6px 18px; padding: 6px 10px; }
    .cols div > div { margin: 2px 0 2px 10px; }
    .muted { color: #333; font-style: italic; }
    .sig { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; border-top: 1.5px solid #000; }
    .sig > div { padding: 5px 8px; border-right: 1px solid #000; min-height: 38px; }
    .sig > div:last-child { border-right: 0; }
    .remarks { min-height: 70px; padding: 4px 10px; white-space: pre-line; border-bottom: 1px solid #000; }
@endsection

@section('content')
<div class="frame">
    <div class="hdr">
        <div class="doc"><strong>{{ $form['code'] }}</strong><br>{{ $form['revision'] }}<br>{{ $form['effectivity'] }}</div>
        <img src="{{ asset('images/psu-logo-192.png') }}" alt="PSU seal">
        <div class="title">
            <h1>TRANSACTIONS FORM</h1>
            <div>{{ strtoupper(config('helpdesk.institution_name')) }}</div>
            <div><span class="line" style="min-width:80px">{{ config('helpdesk.campus') }}</span> Campus</div>
        </div>
        <div style="width:70px;text-align:right;font-size:10px">No.<br><strong>{{ $t->sequence_label }}</strong></div>
    </div>

    <div class="row">
        <div style="flex:1;border-right:1px solid #000">Date: <span class="line">{{ $t->created_at->format('M. j, Y') }}</span></div>
        <div style="flex:1">Time: <span class="line">{{ $t->created_at->format('g:i A') }}</span></div>
    </div>
    <div class="row"><div style="flex:1;text-align:center"><strong>Directions:</strong> Please fill this form <strong>LEGIBLY</strong> and check the appropriate check box.</div></div>

    <div style="padding:6px 10px">
        <strong><em>Basic Profile:</em></strong>
        <div style="margin:6px 0 6px 14px">
            @foreach (\App\Enums\UserType::cases() as $type)
                <span style="margin-right:18px">{!! $chk($t->client_type === $type) !!}{{ $type->label() }}</span>
            @endforeach
            Student/Employee No.: <span class="line">{{ $t->client_id_number }}</span>
        </div>
        <div style="display:grid;grid-template-columns:2fr 0.6fr 2fr;gap:16px;text-align:center">
            <div><span class="line" style="display:block">{{ $t->client_first_name }}</span>First Name</div>
            <div><span class="line" style="display:block;min-width:0">{{ $t->client_middle_initial ? $t->client_middle_initial.'.' : '' }}</span>M.I.</div>
            <div><span class="line" style="display:block">{{ $t->client_last_name }}</span>Last Name</div>
        </div>
    </div>

    <div style="padding:2px 10px"><strong><em>Transaction Type:</em></strong></div>
    <div class="cols" style="grid-template-columns:repeat({{ min(4, max(1, $groups->count())) }}, 1fr)">
        @foreach ($groups as $group)
            <div>
                <strong>{{ strtoupper($group->name) }}:</strong>
                @foreach ($group->children as $type)
                    <div>{!! $chk($t->category_id === $type->id) !!}{{ $type->name }}@if ($type->slug === 'others') <span class="line" style="min-width:60px">{{ $specify }}</span>@endif</div>
                @endforeach
            </div>
        @endforeach
    </div>

    <div style="padding:6px 10px;border-top:1px solid #000">
        <strong>RESULTS:</strong> <em>(To be accomplished by MIS Staff)</em>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:2px 20px;margin:4px 0 0 14px">
            <div>{!! $chk($t->result === \App\Enums\TicketResult::AccomplishedFirst) !!}Accomplished <em>(1st transaction/request)</em></div>
            <div>{!! $chk($t->result === \App\Enums\TicketResult::ForFollowUp) !!}For Follow-up</div>
            <div>{!! $chk($t->result === \App\Enums\TicketResult::AccomplishedFollowUp) !!}Accomplished <em>(after follow-up)</em></div>
            <div>{!! $chk($t->result === \App\Enums\TicketResult::ForEndorsement) !!}For Approval of/Endorsement to <span class="line" style="min-width:90px">{{ $t->endorsed_to }}</span></div>
            <div style="grid-column:1 / -1">{!! $chk($t->result === \App\Enums\TicketResult::Unaccomplished) !!}Unaccomplished <em>(Please state reason(s))</em>:</div>
        </div>
    </div>
    <div class="remarks">{{ $t->resolution_summary }}@if ($t->description && $t->source === \App\Enums\TicketSource::Staff)

Details: {{ $t->description }}@endif</div>

    <div class="sig">
        <div><strong>Assisted by:</strong><br>{{ $t->assignee?->name }}</div>
        <div>Date/Time:<br>{{ $t->accepted_at?->format('M j, Y g:i A') }}</div>
        <div><strong>Accomplished by:</strong><br>{{ $t->resolvedBy?->name }}</div>
        <div>Date/Time:<br>{{ $t->resolved_at?->format('M j, Y g:i A') ?? ($t->result === \App\Enums\TicketResult::Unaccomplished ? $t->closed_at?->format('M j, Y g:i A') : '') }}</div>
    </div>
</div>
<p style="font-size:9px;color:#555;margin-top:6px">System record {{ $t->ticket_number }} · printed {{ now()->format('Y-m-d g:i A') }} · {{ config('app.name') }}</p>
@endsection
