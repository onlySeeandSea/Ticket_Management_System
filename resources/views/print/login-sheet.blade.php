{{-- Printable Clients' Login Sheet, matching the paper sheet's columns. --}}
@php($code = config('helpdesk.forms.login_sheet.code'))
@extends('print.layout', ['title' => "Clients' Login Sheet", 'pageSize' => 'legal landscape', 'maxWidth' => '330mm'])

@section('styles')
    .hdr { display: flex; align-items: center; gap: 10px; margin-bottom: 6px; position: relative; }
    .hdr img { width: 56px; height: 56px; }
    .hdr .title { flex: 1; text-align: center; }
    .hdr h1 { margin: 0; font-size: 18px; }
    .meta td { border: 1px solid #000; padding: 3px 6px; }
    .meta td:first-child { width: 90px; font-weight: bold; background: #eee; }
    .log th, .log td { border: 1px solid #000; padding: 3px 4px; vertical-align: middle; }
    .log th { background: #e8e8e8; font-size: 9.5px; }
    .log th small { display: block; font-weight: normal; font-style: italic; font-size: 8px; }
    .log td { height: 24px; }
    .c { text-align: center; }
@endsection

@section('content')
<div class="hdr">
    <img src="{{ asset('images/psu-logo-192.png') }}" alt="PSU seal">
    <div class="title">
        <h1>CLIENTS' LOGIN SHEET</h1>
        <div>{{ strtoupper(config('helpdesk.institution_name')) }}</div>
        <div><u>&nbsp;{{ config('helpdesk.campus') }}&nbsp;</u> Campus</div>
    </div>
    <div style="width:56px;font-size:9px;text-align:right">{{ $code }}</div>
</div>

<table class="meta" style="margin-bottom:6px">
    <tr><td>DIVISION</td><td>{{ config('helpdesk.division') }}</td></tr>
    <tr><td>OFFICE</td><td>{{ config('helpdesk.office_name') }}</td></tr>
    <tr><td>PERIOD</td><td>{{ $from->format('Y/m/d') }}{{ $from->ne($to) ? ' – '.$to->format('Y/m/d') : '' }}</td></tr>
</table>

<table class="log">
    <thead>
        <tr>
            <th rowspan="2">DATE OF TRANSACTION<small>(Year/Month/Day)</small></th>
            <th rowspan="2">TIME OF TRANSACTION</th>
            <th rowspan="2">TRANSACTION NUMBER<small>(continuous sequence)</small></th>
            <th rowspan="2">CLIENT NAME<small>(Last Name, First Name, Middle Initial)</small></th>
            <th colspan="2">SEX</th>
            <th rowspan="2">SERVICE AVAILED</th>
            <th rowspan="2">STATUS OF TRANSACTION<small>(Completed, pending, canceled, processing)</small></th>
            <th rowspan="2">CONTACT NUMBER</th>
            <th rowspan="2" style="width:120px">CLIENT SIGNATURE/DATE<small>(Upon completion of transaction)</small></th>
        </tr>
        <tr><th>M</th><th>F</th></tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
            <tr>
                <td class="c">{{ $r['date'] }}</td>
                <td class="c">{{ $r['time'] }}</td>
                <td class="c">{{ $r['number'] }}</td>
                <td>{{ $r['client'] }}</td>
                <td class="c">{{ $r['sex'] === 'M' ? '✓' : '' }}</td>
                <td class="c">{{ $r['sex'] === 'F' ? '✓' : '' }}</td>
                <td>{{ $r['service'] }}</td>
                <td class="c">{{ strtoupper($r['status']) }}</td>
                <td class="c">{{ $r['contact'] }}</td>
                <td style="font-size:8.5px;color:#444">{{ $r['acknowledged'] ? 'Confirmed online '.$r['acknowledged'] : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="10" class="c" style="height:40px">No transactions in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p style="font-size:9px;color:#555;margin-top:6px">Generated {{ now()->format('Y-m-d g:i A') }} · {{ count($rows) }} transaction(s) · {{ config('app.name') }}. Walk-in clients sign in the last column upon completion.</p>
@endsection
