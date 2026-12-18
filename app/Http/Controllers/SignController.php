<?php

namespace App\Http\Controllers;

use App\Models\SignatureRequest;
use App\Models\User;
use App\Services\OfferPdf;
use App\Services\OfferSigning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The page behind the QR code / link on the offer, without login: the customer looks at the
 * offer and accepts it with his signature (or declines it). An offer accepted on paper before
 * is confirmed the same way. The random token in the short link is the only key.
 */
class SignController extends Controller
{
    public function __construct(private OfferSigning $signing)
    {
    }

    public function show(Request $request, string $token): Response
    {
        $signatureRequest = $this->find($token);
        $offer = $signatureRequest->offer;
        $owner = $request->user()?->is($offer->user) ?? false;

        // The business looking at its own link doesn't count as "viewed by the customer"
        if (! $owner && ! $signatureRequest->isDecided()) {
            $signatureRequest->forceFill([
                'first_viewed_at' => $signatureRequest->first_viewed_at ?? now(),
                'last_viewed_at' => now(),
            ])->save();
        }

        $state = $signatureRequest->state();
        $profile = $offer->user->businessProfile;
        $needsDpa = in_array($state, ['sign', 'confirm'], true) && $this->signing->needsDpa($offer);
        $existingDpa = in_array($state, ['sign', 'confirm'], true) && ! $needsDpa ? $this->signing->customerDpa($offer) : null;
        $documents = $offer->user->documents();
        $link = fn (string $document) => route('sign.document', [$token, $document]);

        return Inertia::render('Sign/Show', [
            'token' => $token,
            'state' => $state,
            'onsite' => $owner && $request->boolean('vor-ort'),
            'business' => [
                'name' => $profile?->displayName() ?? ($offer->issuer['name'] ?? ''),
                'person' => $profile?->name,
                'email' => $profile?->email ?? ($offer->issuer['email'] ?? null),
                'phone' => $profile?->phone ?? ($offer->issuer['phone'] ?? null),
                'website' => $profile?->website,
                'logo' => $offer->user->getFirstMediaUrl('logo') ?: null,
                'color' => $profile?->invoice_color,
            ],
            'offer' => [
                'number' => $offer->number,
                'title' => $offer->title,
                'type_label' => $offer->type_label,
                'customer' => $offer->recipient['name'] ?? '',
                'offer_date' => $offer->offer_date->toDateString(),
                'valid_until' => $offer->valid_until->toDateString(),
                'accepted_at' => $offer->accepted_at?->toDateString(),
                'project_subtotal' => $offer->project_subtotal,
                'maintenance_monthly_price' => (float) $offer->maintenance_monthly_price,
                'maintenance_annual_price' => $offer->maintenance_annual_price,
                'subtotal' => $offer->subtotal,
                'tax_rate' => (float) $offer->tax_rate,
                'tax_amount' => $offer->tax_amount,
                'total' => $offer->total,
                'contract_terms' => $offer->hasContractTerms(),
            ],
            'expires' => $state === 'confirm' ? $signatureRequest->expires_at?->toDateString() : $offer->valid_until->toDateString(),
            'links' => [
                'offer' => $link('angebot'),
                'terms' => isset($documents['terms']) ? $link('agb') : null,
                'privacy' => isset($documents['privacy']) ? $link('datenschutz') : null,
                'dpa' => $needsDpa ? $link('avv') : null,
                'signed' => $signatureRequest->isSigned() ? $link('unterschrieben') : null,
            ],
            'dpa' => [
                'required' => $needsDpa,
                'existing' => $existingDpa?->decided_at?->toDateString(),
            ],
            'consent' => $needsDpa ? OfferSigning::CONSENT_DPA : OfferSigning::CONSENT,
            'done' => $signatureRequest->isDecided() ? [
                'decision' => $signatureRequest->decision,
                'decided_at' => $signatureRequest->decided_at->toIso8601String(),
                'signer_name' => $signatureRequest->signer_name,
                'includes_dpa' => $signatureRequest->includes_dpa,
                'email' => $signatureRequest->isSigned() && ! $offer->user->isDemo() ? $this->maskedEmail($this->signing->customerEmail($offer)) : null,
            ] : null,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $signatureRequest = $this->find($token);
        $decline = $request->input('decision') === 'decline';

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
            'signer_name' => [$decline ? 'nullable' : 'required', 'string', 'max:120'],
            'signer_role' => ['nullable', 'string', 'max:120'],
            'consent' => [$decline ? 'nullable' : 'accepted'],
            // PNG from the signature pad as data URI, at most ~1 MB
            'signature' => [$decline ? 'nullable' : 'required', 'string', 'max:1400000', 'starts_with:data:image/png;base64,'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ], [
            'signer_name.required' => 'Bitte geben Sie Ihren Namen an.',
            'consent.accepted' => 'Bitte bestätigen Sie, dass Sie die Unterlagen gelesen haben.',
            'signature.required' => 'Bitte unterschreiben Sie im Feld oben.',
            'signature.starts_with' => 'Die Unterschrift konnte nicht gelesen werden. Bitte noch einmal unterschreiben.',
        ]);

        if (! $decline && ! $this->isDrawnSignature($validated['signature'])) {
            return back()->withErrors(['signature' => 'Bitte unterschreiben Sie im Feld oben.']);
        }

        // On the device of the business ("vor Ort"), else the customer's own one
        $onsite = $request->boolean('onsite') && ($request->user()?->is($signatureRequest->offer->user) ?? false);

        $this->signing->complete($signatureRequest, [
            'decision' => $validated['decision'],
            'signer_name' => $validated['signer_name'] ?? null,
            'signer_role' => $validated['signer_role'] ?? null,
            'signature' => $validated['signature'] ?? null,
            'reason' => $validated['reason'] ?? null,
        ], $onsite ? 'onsite' : 'link', $request->ip(), $request->userAgent());

        return to_route('sign.show', $token);
    }

    /**
     * The documents of the page: offer (frozen PDF), terms, privacy policy, the DPA with the
     * customer's data and, once signed, the signed PDF.
     */
    public function document(string $token, string $document, OfferPdf $pdf): HttpResponse
    {
        $signatureRequest = $this->find($token);
        $offer = $signatureRequest->offer;

        return match ($document) {
            'angebot' => $this->pdf($pdf->render($offer), $offer->fileName()),
            'agb', 'datenschutz' => $this->userDocument($offer->user, $document === 'agb' ? 'terms' : 'privacy'),
            'avv' => $this->pdf($this->signing->dpaPdf($offer), 'Auftragsverarbeitungsvertrag '.$offer->number.'.pdf'),
            'unterschrieben' => $this->signed($signatureRequest),
            default => abort(404),
        };
    }

    private function find(string $token): SignatureRequest
    {
        $signatureRequest = SignatureRequest::where('token', $token)->with(['offer.user.businessProfile', 'offer.customer', 'offer.items'])->first();

        // A revoked link of a draft that was changed: the new one is the valid one
        abort_if(! $signatureRequest, 404);

        return $signatureRequest;
    }

    private function signed(SignatureRequest $signatureRequest): HttpResponse
    {
        $media = $signatureRequest->getFirstMedia('signed');
        abort_unless($signatureRequest->isSigned() && $media && is_file($media->getPath()), 404);

        return $this->pdf(file_get_contents($media->getPath()), $signatureRequest->signedFileName());
    }

    private function userDocument(User $user, string $collection): HttpResponse
    {
        $media = $user->getFirstMedia($collection);
        abort_unless($media && is_file($media->getPath()), 404);

        return $this->pdf(file_get_contents($media->getPath()), User::DOCUMENTS[$collection].'.pdf');
    }

    private function pdf(string $content, string $name): HttpResponse
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $name, Str::ascii($name)),
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * A real PNG with something drawn on it: an empty pad gives a tiny file.
     */
    private function isDrawnSignature(string $dataUri): bool
    {
        $binary = base64_decode(Str::after($dataUri, 'base64,'), true);

        if ($binary === false) {
            return false;
        }

        $size = @getimagesizefromstring($binary);

        if ($size === false || $size['mime'] !== 'image/png' || $size[0] > 4000 || $size[1] > 4000) {
            return false;
        }

        // Enough inked pixels: a dot or an empty pad is no signature
        $image = @imagecreatefromstring($binary);

        if ($image === false) {
            return false;
        }

        $inked = 0;
        for ($x = 0; $x < $size[0]; $x += 3) {
            for ($y = 0; $y < $size[1]; $y += 3) {
                $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7F;
                $inked += $alpha < 100 ? 1 : 0;
            }
        }

        return $inked >= 25;
    }

    /**
     * "m•••@firma.at": shown on the page after signing, without giving the address away.
     */
    private function maskedEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);

        return Str::substr($local, 0, 1).'•••@'.$domain;
    }
}
