@php
    $c = \App\Support\InvoiceColors::palette($contractor['invoice_color'] ?? null);
    $line = fn (array $parts, string $glue = ', ') => implode($glue, array_filter($parts));
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>Auftragsverarbeitungsvertrag</title>
<style>
    @page { margin: 46px 56px 70px 56px; }

    body {
        font-family: 'DejaVu Sans', sans-serif;
        font-size: 8.5pt;
        color: #262626;
        line-height: 1.5;
    }

    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; }

    .brand-bar {
        position: fixed;
        top: -46px;
        left: -56px;
        right: -56px;
        height: 6px;
        background: {{ $c['base'] }};
    }

    .logo { max-height: 56px; max-width: 190px; }

    h1 {
        margin: 26px 0 2px;
        font-size: 17pt;
        color: #0a0a0a;
        letter-spacing: -0.3px;
    }

    .subtitle { color: #737373; font-size: 9pt; }

    .parties { margin-top: 18px; }

    .parties td {
        width: 50%;
        padding: 10px 12px;
        background: #f5f5f5;
        border-left: 3px solid #ffffff;
        line-height: 1.55;
    }

    .parties td.first { border-left: 0; }

    .label {
        font-size: 6.5pt;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: {{ $c['dark'] }};
        font-weight: bold;
        padding-bottom: 3px;
    }

    .party-name { font-weight: bold; color: #0a0a0a; }
    .muted { color: #737373; }

    .body h2 {
        margin: 18px 0 4px;
        font-size: 10pt;
        color: #0a0a0a;
        page-break-after: avoid;
    }

    .body p { margin: 0 0 7px; text-align: justify; }
    .body ul { margin: 0 0 7px; padding-left: 16px; }
    .body li { margin-bottom: 2px; }
    .body strong { color: #0a0a0a; }

    .signatures {
        margin-top: 36px;
        page-break-inside: avoid;
    }

    .signatures td {
        width: 30%;
        padding: 6px 12px 0 0;
        border-top: 0.75px solid #404040;
        font-size: 7.5pt;
        color: #525252;
    }

    .signatures td.gap { width: 5%; border-top: 0; }

    .signatures tr.sign td {
        height: 54px;
        padding: 0 0 2px;
        border-top: 0;
        vertical-align: bottom;
        font-size: 8.5pt;
        color: #262626;
    }

    .signatures img { max-height: 52px; max-width: 160px; }

    .page-number {
        position: fixed;
        bottom: -40px;
        left: 0;
        right: 0;
        font-size: 7pt;
        color: #a3a3a3;
        text-align: center;
    }
</style>
</head>
<body>
<div class="brand-bar"></div>

@if ($logo)
    <img class="logo" src="{{ $logo }}" alt="Logo">
@endif

<h1>Vereinbarung über eine Auftragsverarbeitung</h1>
<div class="subtitle">gemäß Art. 28 Abs. 3 Datenschutz-Grundverordnung (DSGVO) · zu {{ $reference }}</div>

<table class="parties">
    <tr>
        <td class="first">
            <div class="label">Verantwortlicher (Auftraggeber)</div>
            <div class="party-name">{{ $client['name'] ?? '' }}</div>
            @if (! empty($client['street'])){{ $client['street'] }}<br>@endif
            @if ($line([$client['zip'] ?? null, $client['city'] ?? null], ' ')){{ $line([$client['zip'] ?? null, $client['city'] ?? null], ' ') }}<br>@endif
            @if ($line([$client['email'] ?? null, $client['phone'] ?? null], ' · '))<span class="muted">{{ $line([$client['email'] ?? null, $client['phone'] ?? null], ' · ') }}</span>@endif
        </td>
        <td>
            <div class="label">Auftragsverarbeiter (Auftragnehmer)</div>
            <div class="party-name">{{ $contractor['brand_name'] ?: ($contractor['name'] ?? '') }}</div>
            @if (! empty($contractor['brand_name']) && ! empty($contractor['name'])){{ $contractor['name'] }}<br>@endif
            @if (! empty($contractor['street'])){{ $contractor['street'] }}<br>@endif
            @if ($line([$contractor['zip'] ?? null, $contractor['city'] ?? null], ' ')){{ $line([$contractor['zip'] ?? null, $contractor['city'] ?? null], ' ') }}<br>@endif
            @if ($line([$contractor['email'] ?? null, $contractor['phone'] ?? null], ' · '))<span class="muted">{{ $line([$contractor['email'] ?? null, $contractor['phone'] ?? null], ' · ') }}</span>@endif
        </td>
    </tr>
</table>

<div class="body">
    {!! $body !!}
</div>

<table class="signatures">
    <tr class="sign">
        <td>{{ $signedPlace }}</td>
        <td class="gap"></td>
        <td>@if ($clientSignature)<img src="{{ $clientSignature }}" alt="Unterschrift Auftraggeber">@endif</td>
        <td class="gap"></td>
        <td>@if ($ownSignature)<img src="{{ $ownSignature }}" alt="Unterschrift Auftragnehmer">@endif</td>
    </tr>
    <tr>
        <td>Ort, Datum</td>
        <td class="gap"></td>
        <td>Unterschrift Auftraggeber{!! $signer ? '<br><span style="color:#262626;">'.e($signer).'</span>' : '' !!}</td>
        <td class="gap"></td>
        <td>Unterschrift Auftragnehmer{!! ! empty($contractor['name']) ? '<br><span style="color:#262626;">'.e($contractor['name']).'</span>' : '' !!}</td>
    </tr>
</table>

</body>
</html>
