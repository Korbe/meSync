<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\SignatureRequest;
use App\Support\PdfPageNumbers;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the offer PDF in the look of the invoices. Once the offer went to the customer the PDF
 * is frozen (see OfferSigning::freeze) and served from the stored file.
 */
class OfferPdf
{
    /**
     * From sending on the stored PDF (exactly what the customer got), before that a fresh one.
     */
    public function render(Offer $offer): string
    {
        $document = $offer->getFirstMedia('document');

        if ($document && is_file($document->getPath())) {
            return file_get_contents($document->getPath());
        }

        return $this->renderFresh($offer);
    }

    /**
     * With $signed: the version for the signed PDF, the customer's signature on the lines and
     * no QR code any more.
     */
    public function renderFresh(Offer $offer, ?SignatureRequest $signed = null): string
    {
        $offer->loadMissing(['items', 'user.businessProfile']);

        $issuer = $offer->issuer;
        $issuer['invoice_color'] ??= $offer->user->businessProfile?->invoice_color;
        $issuer['payment_terms_days'] ??= $offer->user->businessProfile?->payment_terms_days ?? 14;

        // Drafts from before the UID was in the profile
        if ($offer->hasContractTerms() && empty($issuer['uid_number'])) {
            $issuer['uid_number'] = $offer->user->businessProfile?->uid_number;
        }

        $logo = $offer->user->getFirstMedia('logo');
        $signature = $offer->user->getFirstMedia('signature');
        $image = fn ($media) => $media && is_file($media->getPath())
            ? 'data:'.$media->mime_type.';base64,'.base64_encode(file_get_contents($media->getPath()))
            : null;

        $pdf = Pdf::loadView('pdf.offer', [
            'offer' => $offer,
            'issuer' => $issuer,
            'recipient' => $offer->recipient,
            'logo' => $image($logo),
            // Own handwritten signature from the profile (private), printed on the line
            'signature' => $image($signature),
            'types' => config('offers.types'),
            'packages' => collect(config('offers.packages'))->where('type', $offer->type->value)->all(),
            'features' => config('offers.features'),
            'integrations' => config('offers.integrations'),
            'contentDelivery' => config('offers.content_delivery'),
            'paymentTerms' => config('offers.payment_terms'),
            'hints' => config('offers.hints'),
            'contract' => config('offers.contract'),
            // Uploaded in the profile: goes along with the offer mail
            'termsAttached' => $offer->user->getFirstMedia('terms') !== null,
            'services' => $offer->type->services(),
            'signing' => $signed ? null : $this->signing($offer),
            'signed' => $signed ? [
                'place' => 'elektronisch, '.$signed->decided_at->timezone(config('app.timezone'))->format('d.m.Y'),
                'name' => implode(', ', array_filter([$signed->signer_name, $signed->signer_role])),
                'image' => $image($signed->getFirstMedia('signature')),
            ] : null,
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        PdfPageNumbers::draw($pdf->getDomPDF(), "Seite {PAGE_NUM} von {PAGE_COUNT} von Angebot {$offer->number}");

        return $pdf->output();
    }

    /**
     * QR code and link for signing digitally: on open offers, and on accepted ones that the
     * customer is asked to confirm. Not on offers accepted before without a link.
     *
     * @return array<string, mixed>|null
     */
    private function signing(Offer $offer): ?array
    {
        $request = $offer->accepted_at === null ? $offer->ensureSignatureRequest() : $offer->signatureRequest()->first();

        if (! $request || $request->isDecided()) {
            return null;
        }

        $confirm = $offer->accepted_at !== null;
        $until = $confirm ? $request->expires_at : $offer->valid_until;

        return [
            'url' => $request->url(),
            'qr' => QrCode::dataUri($request->url(), 240),
            'confirm' => $confirm,
            'until' => $until?->format('d.m.Y'),
        ];
    }

    public function download(Offer $offer): Response
    {
        $name = $offer->fileName();

        return response($this->render($offer), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $name, Str::ascii($name)),
        ]);
    }
}
