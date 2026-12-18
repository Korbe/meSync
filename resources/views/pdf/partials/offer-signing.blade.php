{{-- Digital acceptance: QR code and short link to the signing page --}}
@if (! empty($signing))
    <table class="signing">
        <tr>
            <td class="qr"><img src="{{ $signing['qr'] }}" alt="QR-Code"></td>
            <td>
                <div class="signing-title">{{ $signing['confirm'] ? 'Digital bestätigen' : 'Digital annehmen' }}</div>
                <div>{{ $signing['confirm']
                    ? 'QR-Code mit dem Handy scannen oder den Link öffnen und das Angebot digital unterschreiben.'
                    : 'Statt auf Papier: QR-Code mit dem Handy scannen oder den Link öffnen, Angebot ansehen und digital unterschreiben.' }}</div>
                <div class="signing-link">{{ $signing['url'] }}</div>
                @if ($signing['until'])
                    <div class="muted">Gültig bis {{ $signing['until'] }}</div>
                @endif
            </td>
        </tr>
    </table>
@endif
