<?php

namespace App\Http\Controllers;

use App\Jobs\SendSignatureRequestEmail;
use App\Models\Offer;
use App\Services\OfferSigning;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Digital signature in the app: link and QR code, confirmation of offers accepted on paper,
 * withdrawing, the signed PDF and the scan of a paper signature.
 */
class OfferSignatureController extends Controller
{
    public function __construct(private OfferSigning $signing)
    {
    }

    /**
     * Link for signing: on open offers it exists anyway, on accepted ones it asks for the
     * digital confirmation (valid 30 days).
     */
    public function store(Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        if ($offer->accepted_at !== null) {
            $current = $offer->signatureRequest()->first();
            abort_if($current?->isSigned(), 422, 'Das Angebot ist bereits digital unterschrieben.');

            $this->signing->requestConfirmation($offer);

            return back()->with('success', 'Link zur digitalen Bestätigung erstellt – gültig '.OfferSigning::CONFIRM_DAYS.' Tage.');
        }

        abort_if($offer->ensureSignatureRequest() === null, 422, 'Für dieses Angebot gibt es keinen Link mehr.');

        return back()->with('success', 'Link zum digitalen Annehmen erstellt.');
    }

    /**
     * Email the link for the digital confirmation to the customer.
     */
    public function send(Request $request, Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $validated = $request->validate([
            'to' => 'required|email:rfc|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'nullable|string|max:5000',
        ], [
            'to.required' => 'Bitte gib die E-Mail-Adresse des Kunden an.',
            'to.email' => 'Bitte gib eine gültige E-Mail-Adresse an.',
            'subject.required' => 'Bitte gib einen Betreff an.',
        ]);

        if ($request->user()->isDemo()) {
            return back()->with('error', 'Im Demo-Modus werden keine E-Mails verschickt.');
        }

        if ($offer->accepted_at === null) {
            throw ValidationException::withMessages(['to' => 'Offene Angebote verschickst du über „Zum Unterschreiben senden“ – der Link ist dort schon drin.']);
        }

        if (blank($offer->issuer['email'] ?? $request->user()->businessProfile?->email)) {
            throw ValidationException::withMessages(['to' => 'Hinterlege zuerst im Profil deine Firmen-E-Mail – an sie gehen die Antworten des Kunden.']);
        }

        $signatureRequest = $offer->signatureRequest()->first();

        if (! $signatureRequest || $signatureRequest->isDecided() || $signatureRequest->state() !== 'confirm') {
            $signatureRequest = $this->signing->requestConfirmation($offer);
        }

        SendSignatureRequestEmail::dispatch($signatureRequest, $validated['to'], $validated['subject'], $validated['message'] ?? null);

        return back()->with('success', "Link zur digitalen Bestätigung wird an {$validated['to']} verschickt.");
    }

    /**
     * Link and QR code stop working, e.g. because the offer was revised.
     */
    public function withdraw(Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        if ($offer->accepted_at !== null || $offer->declined_at !== null) {
            return back()->with('error', 'Ein entschiedenes Angebot kann nicht zurückgezogen werden.');
        }

        $this->signing->withdraw($offer);

        return back()->with('success', "Angebot {$offer->number} wurde zurückgezogen – annehmen ist nicht mehr möglich. Über „Wieder öffnen“ machst du das rückgängig.");
    }

    /**
     * Block the link for now: the offer stays open.
     */
    public function lock(Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $this->signing->lock($offer);

        return back()->with('success', 'Link gesperrt – Link und QR-Code funktionieren nicht, bis du ihn wieder freigibst.');
    }

    public function unlock(Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $this->signing->unlock($offer);

        return back()->with('success', 'Link wieder freigegeben – auch der QR-Code auf dem Ausdruck funktioniert wieder.');
    }

    /**
     * Customer signs the data processing agreement again with this offer (e.g. new text).
     */
    public function renewDpa(Request $request, Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $offer->forceFill(['renew_dpa' => $request->boolean('renew')])->save();

        return back()->with('success', $offer->renew_dpa
            ? 'Der Kunde unterschreibt den Auftragsverarbeitungsvertrag mit diesem Angebot neu.'
            : 'Es gilt der bestehende Auftragsverarbeitungsvertrag.');
    }

    public function qr(Offer $offer): Response
    {
        Gate::authorize('view', $offer);

        $signatureRequest = $offer->signatureRequest()->first();
        abort_unless($signatureRequest, 404);

        return response(QrCode::svg($signatureRequest->url(), 320, 1), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function signed(Offer $offer): Response
    {
        Gate::authorize('view', $offer);

        $signatureRequest = $offer->signatureRequests()->whereIn('decision', ['accepted', 'confirmed'])->latest('decided_at')->first();
        $media = $signatureRequest?->getFirstMedia('signed');
        abort_unless($media && is_file($media->getPath()), 404);

        return $this->file(file_get_contents($media->getPath()), $signatureRequest->signedFileName(), 'application/pdf');
    }

    public function storePaper(Request $request, Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $request->validate(['file' => 'required|file|mimes:pdf,png,jpg,jpeg,webp|max:20480'], [
            'file.required' => 'Bitte wähle eine Datei aus.',
            'file.mimes' => 'Der Scan muss ein PDF oder Bild sein.',
            'file.max' => 'Die Datei darf maximal 20 MB groß sein.',
        ]);

        $offer->addMediaFromRequest('file')->toMediaCollection('paper');

        return back()->with('success', 'Scan des unterschriebenen Angebots wurde gespeichert.');
    }

    public function showPaper(Offer $offer): Response
    {
        Gate::authorize('view', $offer);

        $media = $offer->getFirstMedia('paper');
        abort_unless($media && is_file($media->getPath()), 404);

        return $this->file(file_get_contents($media->getPath()), $media->file_name, $media->mime_type);
    }

    public function destroyPaper(Offer $offer): RedirectResponse
    {
        Gate::authorize('view', $offer);

        $offer->clearMediaCollection('paper');

        return back()->with('success', 'Scan wurde entfernt.');
    }

    private function file(string $content, string $name, string $mime): Response
    {
        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $name, Str::ascii($name)),
        ]);
    }
}
