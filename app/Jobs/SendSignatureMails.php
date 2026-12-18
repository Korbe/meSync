<?php

namespace App\Jobs;

use App\Mail\OfferSignedMail;
use App\Models\SignatureRequest;
use App\Notifications\OfferDecidedNotification;
use App\Services\OfferSigning;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * After signing through the link: the customer gets the signed PDF at the address stored with
 * him, the business a notice. The demo sends nothing.
 */
class SendSignatureMails implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public SignatureRequest $request)
    {
    }

    public function handle(OfferSigning $signing): void
    {
        $offer = $this->request->offer;

        if ($offer->user->isDemo()) {
            return;
        }

        if ($this->request->isSigned() && ($to = $signing->customerEmail($offer))) {
            Mail::to($to)->send(new OfferSignedMail($this->request));
        }

        $offer->user->notify(new OfferDecidedNotification($this->request));
    }
}
