<?php

namespace App\Notifications;

use App\Models\SignatureRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The customer decided through the link: accepted, confirmed or declined.
 */
class OfferDecidedNotification extends Notification
{
    use Queueable;

    public function __construct(public SignatureRequest $request)
    {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $offer = $this->request->offer;
        $customer = $offer->recipient['name'] ?? '';
        $signer = implode(', ', array_filter([$this->request->signer_name, $this->request->signer_role]));
        $at = $this->request->decided_at->timezone(config('app.timezone'))->format('d.m.Y H:i');

        $message = (new MailMessage)->action('Angebot öffnen', route('offers.edit', $offer));

        return match ($this->request->decision) {
            'declined' => $message
                ->error()
                ->subject("Angebot {$offer->number} wurde abgelehnt")
                ->greeting('Angebot abgelehnt')
                ->line("**{$customer}** hat das Angebot {$offer->number} „{$offer->title}“ am {$at} Uhr online abgelehnt.")
                ->lineIf(filled($this->request->decline_reason), 'Grund: '.$this->request->decline_reason),
            'confirmed' => $message
                ->subject("✅ Angebot {$offer->number} digital bestätigt")
                ->greeting('Angebot digital bestätigt')
                ->line("**{$customer}** hat das auf Papier angenommene Angebot {$offer->number} „{$offer->title}“ am {$at} Uhr digital unterschrieben.")
                ->line("Unterschrieben von: {$signer}")
                ->lineIf($this->request->includes_dpa, 'Der Auftragsverarbeitungsvertrag wurde mitunterschrieben.'),
            default => $message
                ->subject("🎉 Angebot {$offer->number} angenommen")
                ->greeting('Angebot angenommen')
                ->line("**{$customer}** hat das Angebot {$offer->number} „{$offer->title}“ am {$at} Uhr digital angenommen.")
                ->line("Unterschrieben von: {$signer}")
                ->lineIf($this->request->includes_dpa, 'Der Auftragsverarbeitungsvertrag wurde mitunterschrieben.')
                ->line('Nächster Schritt: Projekt und Rechnung anlegen.'),
        };
    }
}
