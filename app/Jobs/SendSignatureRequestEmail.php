<?php

namespace App\Jobs;

use App\Mail\SignatureRequestMail;
use App\Models\SignatureRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Asks the customer to confirm an offer accepted on paper digitally (link in the mail).
 */
class SendSignatureRequestEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public SignatureRequest $request,
        public string $to,
        public string $subject,
        public ?string $message = null,
    ) {
    }

    public function handle(): void
    {
        Mail::to($this->to)->send(new SignatureRequestMail($this->request, $this->subject, $this->message));
    }
}
