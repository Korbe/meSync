@php
    $money = fn ($value) => '€ '.number_format((float) $value, 2, ',', '.');
    $replyTo = $issuer['email'] ?? null;

    // Own logo in the header: embedded, with a fixed size (Outlook ignores max-width)
    $logo = \App\Support\MailLogo::embed($message ?? null, $logoPath, $logoDarkPath ?? null);
@endphp
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header">
@if ($logo)
@include('mail.partials.logo', ['logo' => $logo, 'alt' => $senderName])
@else
<span style="font-size: 22px; font-weight: 700; color: #0a0a0a;">{{ $senderName }}</span>
@endif
</td>
</tr>
</x-slot:header>

# {{ $request->decision === 'confirmed' ? 'Danke für Ihre Bestätigung' : 'Danke für Ihren Auftrag' }}

{{ $salutation }}

@if ($request->decision === 'confirmed')
vielen Dank, dass Sie das **Angebot {{ $offer->number }}** „{{ $offer->title }}“ noch digital unterschrieben haben.
@else
vielen Dank für Ihren Auftrag! Sie haben das **Angebot {{ $offer->number }}** „{{ $offer->title }}“ digital angenommen. Ich melde mich in Kürze mit den nächsten Schritten.
@endif

<x-mail::panel>
**Unterschrieben von:** {{ $request->signer_name }}{{ $request->signer_role ? ', '.$request->signer_role : '' }}<br>
**Am:** {{ $request->decided_at->timezone(config('app.timezone'))->format('d.m.Y, H:i') }} Uhr
</x-mail::panel>

Im Anhang finden Sie das unterschriebene Angebot{{ $request->includes_dpa ? ' samt Auftragsverarbeitungsvertrag' : '' }} und das Annahmeprotokoll als PDF{{ $documents ? ', außerdem '.implode(' und ', $documents) : '' }}. Bitte bewahren Sie die Unterlagen gut auf.

Beste Grüße<br>
{{ $signatureName }}@if ($senderName && $senderName !== $signatureName)<br>
{{ $senderName }}@endif

<x-slot:subcopy>
<x-mail::subcopy>
@if ($replyTo)
**Diese E-Mail wurde automatisch erstellt.** Falls etwas nicht passt oder Sie Fragen zum Angebot haben, antworten Sie einfach auf diese E-Mail oder schreiben Sie an [{{ $replyTo }}](mailto:{{ $replyTo }}).
@else
**Diese E-Mail wurde automatisch erstellt.** Falls etwas nicht passt oder Sie Fragen zum Angebot haben, antworten Sie einfach auf diese E-Mail.
@endif
</x-mail::subcopy>
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>
**{{ $senderName }}**@if ($senderName !== $signatureName) · {{ $signatureName }}@endif<br>
{{ implode(', ', array_filter([$issuer['street'] ?? null, trim(($issuer['zip'] ?? '').' '.($issuer['city'] ?? ''))])) }}<br>
{{ implode(' · ', array_filter([$replyTo, $issuer['phone'] ?? null, $issuer['website'] ?? null])) }}
@if (! empty($issuer['uid_number']))<br>UID: {{ $issuer['uid_number'] }}@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
