<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/favicon-64.png') }}" type="image/png">
    <style>
        @page { size: {{ $pageSize ?? 'A4 portrait' }}; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000; background: #e5e5e5; }
        .sheet { background: #fff; margin: 16px auto; padding: 10mm; max-width: {{ $maxWidth ?? '210mm' }}; box-shadow: 0 1px 4px rgba(0,0,0,.2); }
        .toolbar { max-width: {{ $maxWidth ?? '210mm' }}; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button { font: inherit; font-size: 13px; padding: 6px 14px; border: 1px solid #555; background: #fff; border-radius: 4px; cursor: pointer; }
        table { border-collapse: collapse; width: 100%; }
        .box { display: inline-block; width: 10px; height: 10px; border: 1px solid #000; margin-right: 4px; vertical-align: -1px; text-align: center; line-height: 9px; font-size: 10px; font-weight: bold; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; } .toolbar { display: none; } }
        @yield('styles')
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print</button><button type="button" onclick="window.close()">Close</button></div>
    <div class="sheet">@yield('content')</div>
</body>
</html>
