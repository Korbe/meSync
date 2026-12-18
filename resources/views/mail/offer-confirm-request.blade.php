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

# Angebot {{ $offer->number }} digital bestätigen

{{ $salutation }}

@if ($personalMessage)
{{ $personalMessage }}

@else
Sie haben mein **Angebot {{ $offer->number }}** „{{ $offer->title }}“ bereits auf Papier unterschrieben – vielen Dank! Damit wir beide alle Unterlagen auch digital haben, bitte ich Sie, es noch einmal digital zu unterschreiben. Das dauert nur eine Minute und geht auch am Handy.

@endif
<x-mail::button :url="$url">Angebot ansehen und bestätigen</x-mail::button>

@if ($until)
Der Link ist bis {{ $until }} gültig. Danach erhalten Sie alles als PDF per E-Mail.
@else
Danach erhalten Sie alles als PDF per E-Mail.
@endif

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
