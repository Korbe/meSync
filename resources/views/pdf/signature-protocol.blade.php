@php
    $c = \App\Support\InvoiceColors::palette($issuer['invoice_color'] ?? null);
    $at = fn ($date) => $date ? $date->timezone(config('app.timezone'))->format('d.m.Y, H:i:s').' Uhr' : '–';
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>Annahmeprotokoll</title>
<style>
    @page { margin: 40px 56px 40px 56px; }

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
        top: -40px;
        left: -56px;
        right: -56px;
        height: 6px;
        background: {{ $c['base'] }};
    }

    h1 { margin: 0 0 2px; font-size: 17pt; color: #0a0a0a; letter-spacing: -0.3px; }
    .subtitle { color: #737373; font-size: 9pt; }

    .result {
        margin-top: 14px;
        padding: 12px 14px;
        border: 1.5px solid {{ $c['base'] }};
        background: {{ $c['tint'] }};
    }

    .result-title { font-size: 12pt; font-weight: bold; color: {{ $c['dark'] }}; }

    h2 {
        margin: 14px 0 4px;
        font-size: 7pt;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: {{ $c['dark'] }};
    }

    .facts td {
        padding: 3px 0;
        border-bottom: 0.5px solid #e5e5e5;
    }

    .facts td.key { width: 34%; color: #737373; padding-right: 12px; }
    .facts td.value { color: #0a0a0a; }

    .hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt; word-break: break-all; }

    .signature {
        margin-top: 8px;
        padding: 8px 12px;
        border: 0.75px solid #d4d4d4;
        height: 70px;
        text-align: center;
    }

    .signature img { max-height: 66px; max-width: 300px; }

    .note { margin-top: 12px; font-size: 7pt; color: #737373; line-height: 1.55; }
</style>
</head>
<body>
<div class="brand-bar"></div>

<h1>Annahmeprotokoll</h1>
<div class="subtitle">Elektronische Unterschrift zu Angebot {{ $offer->number }} · {{ $offer->title }}</div>

<div class="result">
    <div class="result-title">{{ $decisionLabel }}</div>
    <div>
        @if ($request->decision === 'confirmed')
            Das Angebot wurde am {{ $protocol['paper_accepted_at'] ?? '–' }} auf Papier angenommen und am {{ $request->decided_at->timezone(config('app.timezone'))->format('d.m.Y') }} digital bestätigt.
        @else
            Das Angebot wurde am {{ $request->decided_at->timezone(config('app.timezone'))->format('d.m.Y') }} digital angenommen.
        @endif
    </div>
</div>

<h2>Unterzeichner</h2>
<table class="facts">
    <tr><td class="key">Name</td><td class="value">{{ $request->signer_name }}</td></tr>
    @if ($request->signer_role)
        <tr><td class="key">Funktion</td><td class="value">{{ $request->signer_role }}</td></tr>
    @endif
    <tr><td class="key">Für</td><td class="value">{{ $offer->recipient['name'] ?? '' }}</td></tr>
    <tr><td class="key">Bestätigung an</td><td class="value">{{ $protocol['notify_email'] ?? '–' }}</td></tr>
</table>

<div class="signature">
    @if ($signature)<img src="{{ $signature }}" alt="Unterschrift">@endif
</div>

<h2>Dokumente</h2>
<table class="facts">
    <tr>
        <td class="key">Angebot {{ $offer->number }}</td>
        <td class="value">vom {{ $offer->offer_date->format('d.m.Y') }}, übermittelte Fassung<br><span class="hash">SHA-256 {{ $request->document_hash }}</span></td>
    </tr>
    <tr>
        <td class="key">Allgemeine Geschäftsbedingungen</td>
        <td class="value">{{ ! empty($protocol['terms']) ? 'Stand '.$protocol['terms'] : 'nicht hinterlegt' }}</td>
    </tr>
    @if (! empty($protocol['dpa']))
        <tr>
            <td class="key">Auftragsverarbeitungsvertrag</td>
            <td class="value">
                @if ($request->includes_dpa)
                    mitunterzeichnet (siehe Anlage)<br><span class="hash">SHA-256 {{ $protocol['dpa']['hash'] ?? '' }}</span>
                @else
                    Es gilt der Vertrag vom {{ $protocol['dpa']['date'] ?? '' }}{{ ! empty($protocol['dpa']['offer']) ? ' (Angebot '.$protocol['dpa']['offer'].')' : '' }}
                @endif
            </td>
        </tr>
    @endif
    <tr>
        <td class="key">Datenschutzerklärung</td>
        <td class="value">{{ ! empty($protocol['privacy']) ? 'zur Kenntnis bereitgestellt, Stand '.$protocol['privacy'] : 'nicht hinterlegt' }}</td>
    </tr>
</table>

<h2>Ablauf</h2>
<table class="facts">
    <tr><td class="key">Link erstellt</td><td class="value">{{ $at($request->created_at) }}</td></tr>
    <tr><td class="key">Erstmals geöffnet</td><td class="value">{{ $at($request->first_viewed_at) }}</td></tr>
    <tr><td class="key">Unterschrieben</td><td class="value">{{ $at($request->decided_at) }}</td></tr>
    <tr><td class="key">Art</td><td class="value">{{ $methodLabel }}</td></tr>
    <tr><td class="key">Zustimmung</td><td class="value">„{{ $protocol['consent'] ?? '' }}“</td></tr>
    <tr><td class="key">IP-Adresse</td><td class="value">{{ $request->ip }}</td></tr>
    <tr><td class="key">Gerät / Browser</td><td class="value" style="font-size: 7pt;">{{ $request->user_agent }}</td></tr>
</table>

<div class="note">
    Dieses Protokoll wurde automatisch beim Unterschreiben erstellt. Die Unterschrift ist eine elektronische Signatur im
    Sinne von Art. 3 Z 10 eIDAS-Verordnung. Die Prüfsumme (SHA-256) belegt, welche Fassung des Angebots unterschrieben wurde:
    Eine nachträglich veränderte Datei ergibt eine andere Prüfsumme.
</div>

</body>
</html>
