<?php

namespace App\Mail;

use App\Mail\Concerns\SentByBusiness;
use App\Models\SignatureRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;

/**
 * Confirmation for the customer after signing digitally: the signed PDF (offer, data
 * processing agreement, record) plus terms and privacy policy.
 */
class OfferSignedMail extends Mailable
{
    use SentByBusiness;

    public string $mailSubject;

    public ?string $personalMessage = null;

    public function __construct(public SignatureRequest $request)
    {
        $offer = $request->offer;
        $this->mailSubject = $request->decision === 'confirmed'
            ? "Bestätigung: Angebot {$offer->number} digital unterschrieben"
            : "Auftragsbestätigung: Angebot {$offer->number} angenommen";
    }

    protected function document(): Model
    {
        return $this->request->offer;
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.offer-signed',
            with: [
                ...$this->businessViewData(),
                'offer' => $this->request->offer,
                'request' => $this->request,
                'documents' => array_values(array_intersect_key(User::DOCUMENTS, $this->request->offer->user->documents())),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $signed = $this->request->getFirstMedia('signed');

        return [
            ...($signed ? [Attachment::fromPath($signed->getPath())->as($this->request->signedFileName())->withMime('application/pdf')] : []),
            ...collect($this->request->offer->user->documents())
                ->map(fn ($media, $collection) => Attachment::fromPath($media->getPath())
                    ->as(User::DOCUMENTS[$collection].'.pdf')
                    ->withMime('application/pdf'))
                ->values()
                ->all(),
        ];
    }
}
