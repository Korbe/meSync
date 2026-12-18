<?php

namespace App\Mail;

use App\Mail\Concerns\SentByBusiness;
use App\Models\SignatureRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;

/**
 * Asks the customer to sign an offer he accepted on paper again, digitally.
 */
class SignatureRequestMail extends Mailable
{
    use SentByBusiness;

    public function __construct(
        public SignatureRequest $request,
        public string $mailSubject,
        public ?string $personalMessage = null,
    ) {
    }

    protected function document(): Model
    {
        return $this->request->offer;
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.offer-confirm-request',
            with: [
                ...$this->businessViewData(),
                'offer' => $this->request->offer,
                'url' => $this->request->url(),
                'until' => $this->request->expires_at?->format('d.m.Y'),
            ],
        );
    }
}
