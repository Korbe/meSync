<?php

namespace App\Services;

use App\Jobs\SendSignatureMails;
use App\Models\BusinessProfile;
use App\Models\Offer;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Support\PdfPageNumbers;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Digital signature of offers: freezes the PDF the customer gets, keeps the link valid or
 * revokes it, and records the signature (with the data processing agreement for customers
 * without one) as one signed PDF: offer + DPA + record.
 */
class OfferSigning
{
    public const CONSENT = 'Ich habe das Angebot und die AGB gelesen und nehme das Angebot verbindlich an. Ich bin berechtigt, für das Unternehmen zu unterschreiben.';

    public const CONSENT_DPA = 'Ich habe das Angebot, die AGB und den Auftragsverarbeitungsvertrag gelesen und nehme beides verbindlich an. Ich bin berechtigt, für das Unternehmen zu unterschreiben.';

    public const CONFIRM_DAYS = 30;

    public function __construct(private OfferPdf $pdf)
    {
    }

    /**
     * Store the PDF as it goes to the customer. From then on downloads, mails and the signing
     * page serve exactly this file, its SHA-256 goes into the record.
     */
    public function freeze(Offer $offer): void
    {
        if ($offer->isFrozen()) {
            return;
        }

        $content = $this->pdf->renderFresh($offer);

        $offer->addMediaFromString($content)
            ->usingFileName(Str::slug(pathinfo($offer->fileName(), PATHINFO_FILENAME)).'.pdf')
            ->toMediaCollection('document');

        $offer->forceFill(['document_hash' => hash('sha256', $content)])->save();
        $offer->unsetRelation('media');
    }

    /**
     * Draft changed: a printout of the old version must not be signed any more, it gets a new link.
     */
    public function rotate(Offer $offer): void
    {
        if ($offer->isFrozen()) {
            return;
        }

        $offer->signatureRequests()->whereNull('revoked_at')->whereNull('decision')->update(['revoked_at' => now()]);
        $offer->unsetRelation('signatureRequest');
    }

    /**
     * Offer withdrawn (revised or agreed otherwise): it can't be accepted any more, the link and
     * QR code show "no longer valid". Reopened, the same link works again.
     */
    public function withdraw(Offer $offer): void
    {
        $offer->forceFill(['withdrawn_at' => now()])->save();
    }

    /**
     * Block the link for now, the offer stays open (e.g. the mail went to the wrong person).
     */
    public function lock(Offer $offer): void
    {
        $offer->signatureRequest()->whereNull('decision')->update(['locked_at' => now()]);
    }

    /**
     * Release the link again: the same link and the QR code on the printed offer work.
     */
    public function unlock(Offer $offer): void
    {
        $offer->signatureRequest()->whereNull('decision')->update(['locked_at' => null]);
    }

    /**
     * Offer accepted on paper: the customer signs it again digitally, the link is valid for
     * 30 days. The PDF is frozen with the QR code on it.
     */
    public function requestConfirmation(Offer $offer): SignatureRequest
    {
        $request = $offer->signatureRequest()->first();

        if (! $request || $request->isDecided()) {
            $request = $offer->signatureRequests()->make();
            $request->token = SignatureRequest::newToken();
        }

        $request->expires_at = now()->addDays(self::CONFIRM_DAYS)->endOfDay();
        $request->save();
        $offer->setRelation('signatureRequest', $request);

        $this->freeze($offer);

        return $request;
    }

    /**
     * Data processing agreement of the customer: the last one signed digitally.
     */
    public function customerDpa(Offer $offer): ?SignatureRequest
    {
        return $this->dpaOf($offer->user_id, $offer->customer_id);
    }

    public function dpaOf(int $userId, ?int $customerId): ?SignatureRequest
    {
        if ($customerId === null) {
            return null;
        }

        return SignatureRequest::query()
            ->where('includes_dpa', true)
            ->whereIn('decision', ['accepted', 'confirmed'])
            ->whereHas('offer', fn ($query) => $query->where('user_id', $userId)->where('customer_id', $customerId))
            ->with('offer')
            ->latest('decided_at')
            ->first();
    }

    /**
     * The customer signs the DPA along: switched on in the profile, and he has none yet (or
     * is to sign the current text again).
     */
    public function needsDpa(Offer $offer): bool
    {
        $enabled = $offer->user->businessProfile?->dpa_enabled ?? true;

        return $enabled && ($offer->renew_dpa || $this->customerDpa($offer) === null);
    }

    /**
     * Accept, confirm or decline through the link. The signature comes as PNG data URI.
     *
     * @param  array{decision: string, signer_name?: ?string, signer_role?: ?string, signature?: ?string, reason?: ?string}  $data
     */
    public function complete(SignatureRequest $request, array $data, string $method, ?string $ip, ?string $userAgent): SignatureRequest
    {
        $request = DB::transaction(function () use ($request, $data, $method, $ip, $userAgent) {
            // Two taps / two devices at once: only the first one counts
            $request = SignatureRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $offer = $request->offer;
            $state = $request->state();

            if (! in_array($state, ['sign', 'confirm'], true) || ($state === 'confirm' && $data['decision'] === 'decline')) {
                throw ValidationException::withMessages(['decision' => 'Dieses Angebot kann nicht mehr unterschrieben werden.']);
            }

            $this->freeze($offer);

            $request->forceFill([
                'method' => $method,
                'ip' => $ip,
                'user_agent' => Str::limit((string) $userAgent, 490, ''),
                'decided_at' => now(),
                'document_hash' => $offer->document_hash,
                'signer_name' => $data['signer_name'] ?? null,
                'signer_role' => $data['signer_role'] ?? null,
            ]);

            if ($data['decision'] === 'decline') {
                $request->forceFill(['decision' => 'declined', 'decline_reason' => $data['reason'] ?? null])->save();
                $offer->decline();

                return $request;
            }

            $includesDpa = $this->needsDpa($offer);
            $existingDpa = $includesDpa ? null : $this->customerDpa($offer);
            $paperAcceptedAt = $state === 'confirm' ? $offer->accepted_at : null;

            $request->forceFill([
                'decision' => $state === 'confirm' ? 'confirmed' : 'accepted',
                'includes_dpa' => $includesDpa,
                'protocol' => [
                    'consent' => $includesDpa ? self::CONSENT_DPA : self::CONSENT,
                    'terms' => $this->documentDate($offer->user, 'terms'),
                    'privacy' => $this->documentDate($offer->user, 'privacy'),
                    'paper_accepted_at' => $paperAcceptedAt?->format('d.m.Y'),
                    'notify_email' => $this->customerEmail($offer),
                    'dpa' => $existingDpa ? [
                        'date' => $existingDpa->decided_at->format('d.m.Y'),
                        'offer' => $existingDpa->offer->number,
                    ] : ($includesDpa ? [] : null),
                ],
            ])->save();

            $request->addMediaFromBase64($data['signature'], 'image/png')
                ->usingFileName('unterschrift.png')
                ->toMediaCollection('signature');

            if ($state === 'sign') {
                $offer->accept();
                $offer->forceFill(['sent_at' => $offer->sent_at ?? now(), 'renew_dpa' => false])->save();
            } else {
                $offer->forceFill(['renew_dpa' => false])->save();
            }

            $this->storeSignedPdf($request->fresh());

            return $request;
        });

        SendSignatureMails::dispatch($request->fresh());

        return $request;
    }

    /**
     * One PDF with everything: the frozen offer as it was signed, the DPA with both signatures
     * (when signed along) and the record. The offer pages are taken over unchanged.
     */
    public function storeSignedPdf(SignatureRequest $request): void
    {
        $offer = $request->offer;
        // The offer with the customer's signature on it; the hash in the record is the one of
        // the version he got (frozen PDF), which stays stored as it was
        $parts = [$this->pdf->renderFresh($offer, $request)];

        if ($request->includes_dpa) {
            $dpa = $this->dpaPdf($offer, $request);
            $parts[] = $dpa;
            $request->protocol = [...$request->protocol, 'dpa' => ['hash' => hash('sha256', $dpa)]];
            $request->save();
        }

        $parts[] = $this->protocolPdf($request);
        $content = $this->merge($parts);

        $request->addMediaFromString($content)
            ->usingFileName(Str::slug(pathinfo($request->signedFileName(), PATHINFO_FILENAME)).'.pdf')
            ->toMediaCollection('signed');

        $request->forceFill(['signed_hash' => hash('sha256', $content)])->save();
    }

    /**
     * The DPA with the customer's data. Unsigned for reading on the signing page, with both
     * signatures once signed.
     */
    public function dpaPdf(Offer $offer, ?SignatureRequest $signed = null): string
    {
        $offer->loadMissing('user.businessProfile', 'customer');
        $profile = $offer->user->businessProfile;
        $date = $signed?->decided_at ?? now();

        $reference = "Angebot {$offer->number} vom {$offer->offer_date->format('d.m.Y')}";
        $body = str_replace(
            ['{angebot}', '{auftraggeber}', '{auftragnehmer}'],
            [$reference, $offer->recipient['name'] ?? '', $profile?->displayName() ?? ''],
            $profile?->dpaTemplate() ?? BusinessProfile::defaultDpaTemplate(),
        );

        $client = [
            ...$offer->recipient,
            'email' => $offer->recipient['email'] ?? $offer->customer?->email,
            'phone' => $offer->recipient['phone'] ?? $offer->customer?->phone,
        ];

        $pdf = Pdf::loadView('pdf.dpa', [
            'client' => $client,
            'contractor' => [...($profile?->toIssuer() ?? $offer->issuer), 'brand_name' => $profile?->brand_name],
            'reference' => $reference,
            'body' => Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            'logo' => $this->image($offer->user->getFirstMedia('logo')),
            'ownSignature' => $this->image($offer->user->getFirstMedia('signature')),
            'clientSignature' => $signed ? $this->image($signed->getFirstMedia('signature')) : null,
            'signer' => $signed ? implode(', ', array_filter([$signed->signer_name, $signed->signer_role])) : null,
            'signedPlace' => $signed ? 'elektronisch, '.$date->timezone(config('app.timezone'))->format('d.m.Y') : '',
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        PdfPageNumbers::draw($pdf->getDomPDF(), 'Seite {PAGE_NUM} von {PAGE_COUNT} · Auftragsverarbeitungsvertrag zu Angebot '.$offer->number);

        return $pdf->output();
    }

    public function protocolPdf(SignatureRequest $request): string
    {
        $offer = $request->offer;

        $pdf = Pdf::loadView('pdf.signature-protocol', [
            'offer' => $offer,
            'request' => $request,
            'protocol' => $request->protocol ?? [],
            'issuer' => array_filter($offer->issuer ?? []) + ['invoice_color' => $offer->user->businessProfile?->invoice_color],
            'signature' => $this->image($request->getFirstMedia('signature')),
            'decisionLabel' => SignatureRequest::DECISIONS[$request->decision] ?? $request->decision,
            'methodLabel' => SignatureRequest::METHODS[$request->method] ?? $request->method,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        return $pdf->output();
    }

    /**
     * @param  array<int, string>  $documents  PDF contents
     */
    public function merge(array $documents): string
    {
        $merged = new Fpdi();
        $merged->SetAutoPageBreak(false);

        foreach ($documents as $document) {
            $pages = $merged->setSourceFile(StreamReader::createByString($document));

            for ($page = 1; $page <= $pages; $page++) {
                $template = $merged->importPage($page);
                $size = $merged->getTemplateSize($template);
                $merged->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $merged->useTemplate($template);
            }
        }

        return $merged->Output('S');
    }

    /**
     * Address that gets the confirmation: the one stored with the customer.
     */
    public function customerEmail(Offer $offer): ?string
    {
        return $offer->customer?->email ?: ($offer->recipient['email'] ?? null);
    }

    /**
     * Upload date of terms / privacy policy ("Stand"), as they were online at signing.
     */
    private function documentDate(User $user, string $collection): ?string
    {
        return $user->getFirstMedia($collection)?->created_at?->format('d.m.Y');
    }

    private function image($media): ?string
    {
        return $media && is_file($media->getPath())
            ? 'data:'.$media->mime_type.';base64,'.base64_encode(file_get_contents($media->getPath()))
            : null;
    }

    /**
     * Valid until for showing: the confirmation link has its own date, offers their validity.
     */
    public function validUntil(SignatureRequest $request): ?Carbon
    {
        return $request->offer->accepted_at !== null && $request->decision === null
            ? $request->expires_at
            : $request->offer->valid_until;
    }
}
