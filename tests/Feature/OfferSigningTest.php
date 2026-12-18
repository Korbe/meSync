<?php

namespace Tests\Feature;

use App\Jobs\SendSignatureMails;
use App\Jobs\SendSignatureRequestEmail;
use App\Mail\OfferMail;
use App\Mail\OfferSignedMail;
use App\Mail\SignatureRequestMail;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Notifications\OfferDecidedNotification;
use App\Services\OfferSigning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfferSigningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Carbon::setTestNow('2026-12-18 10:00:00');

        $this->user = User::factory()->create();
        $this->user->businessProfile()->create([
            'name' => 'Ing. Lukas Korbitsch', 'brand_name' => 'Ing. Korbitsch – Web Software & IT Dienstleistungen',
            'email' => 'info@korbitsch.at', 'city' => 'Villach', 'default_tax_rate' => 20,
        ]);
        $this->customer = Customer::factory()->for($this->user)->create(['company_name' => 'Duschking', 'last_name' => 'Schuhmacher', 'email' => 'office@duschking.at']);
    }

    private function offer(array $overrides = []): Offer
    {
        $this->actingAs($this->user)->post(route('offers.store'), [
            'customer_id' => $this->customer->id, 'type' => 'website', 'number' => 'A-2026-001', 'title' => 'Website Duschking',
            'url' => 'https://duschking.at', 'offer_date' => '2026-12-18', 'valid_until' => '2027-01-17', 'tax_rate' => '20',
            'package' => 'starter', 'payment_terms' => 'prepaid', 'maintenance_package' => 'Small', 'maintenance_monthly_price' => '29',
            'items' => [['description' => 'Website', 'quantity' => '1', 'unit' => 'Pauschale', 'unit_price' => '1500']],
            ...$overrides,
        ])->assertSessionHasNoErrors();

        return $this->user->offers()->latest('id')->first();
    }

    private function logout(): void
    {
        auth()->guard('web')->logout();
        auth()->forgetGuards();
    }

    /**
     * A drawn line as PNG data URI, like the signature pad sends it.
     */
    private function signature(): string
    {
        $image = imagecreatetruecolor(600, 200);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesetthickness($image, 4);
        $ink = imagecolorallocate($image, 20, 20, 20);
        imageline($image, 40, 150, 260, 40, $ink);
        imageline($image, 260, 40, 380, 160, $ink);
        imageline($image, 380, 160, 560, 60, $ink);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    private function sign(SignatureRequest $request, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('sign.store', $request->token), [
            'decision' => 'accept', 'signer_name' => 'Maria Huber', 'signer_role' => 'Geschäftsführerin',
            'consent' => true, 'signature' => $this->signature(), ...$data,
        ]);
    }

    public function test_offer_pdf_carries_a_qr_code_and_the_link(): void
    {
        $offer = $this->offer();

        $this->get(route('offers.download', $offer))->assertOk();
        $request = $offer->signatureRequest()->first();

        $this->assertNotNull($request);
        $this->assertSame(24, strlen($request->token));
        $this->assertSame(url('/a/'.$request->token), $request->url());
    }

    public function test_handing_over_freezes_the_pdf(): void
    {
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer))->assertSessionHas('success');
        $offer->refresh();

        $this->assertTrue($offer->isFrozen());
        $stored = file_get_contents($offer->getFirstMedia('document')->getPath());
        $this->assertSame(hash('sha256', $stored), $offer->document_hash);

        // The profile changes, the offer the customer has doesn't
        $this->user->businessProfile->update(['name' => 'Jemand anderes']);
        $this->assertSame($stored, $this->get(route('offers.download', $offer))->getContent());
    }

    public function test_changing_a_draft_invalidates_the_printed_link(): void
    {
        $offer = $this->offer();
        $old = $offer->ensureSignatureRequest();

        // Saving without changes keeps it
        $payload = fn (array $overrides) => [
            'customer_id' => $this->customer->id, 'type' => 'website', 'number' => 'A-2026-001', 'title' => 'Website Duschking',
            'url' => 'https://duschking.at', 'offer_date' => '2026-12-18', 'valid_until' => '2027-01-17', 'tax_rate' => '20',
            'package' => 'starter', 'payment_terms' => 'prepaid', 'maintenance_package' => 'Small', 'maintenance_monthly_price' => '29',
            'items' => [['description' => 'Website', 'quantity' => '1', 'unit' => 'Pauschale', 'unit_price' => '1500']],
            ...$overrides,
        ];
        $this->put(route('offers.update', $offer), $payload([]))->assertSessionHasNoErrors();
        $this->assertNull($old->fresh()->revoked_at);

        $this->put(route('offers.update', $offer), $payload(['items' => [['description' => 'Website', 'quantity' => '1', 'unit' => 'Pauschale', 'unit_price' => '1800']]]));
        $this->assertNotNull($old->fresh()->revoked_at);
        $this->assertNotSame($old->token, $offer->fresh()->ensureSignatureRequest()->token);

        $this->logout();
        $this->get(route('sign.show', $old->token))->assertInertia(fn (Assert $page) => $page->where('state', 'withdrawn'));
    }

    public function test_customer_accepts_with_signature_and_dpa(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $request = $offer->fresh()->signatureRequest()->first();
        $this->logout();

        $this->get(route('sign.show', $request->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sign/Show')
                ->where('state', 'sign')
                ->where('dpa.required', true)
                ->where('offer.number', 'A-2026-001')
                ->where('links.dpa', route('sign.document', [$request->token, 'avv'])));
        $this->assertNotNull($request->fresh()->first_viewed_at);

        // The DPA to read, with the customer's data
        $this->get(route('sign.document', [$request->token, 'avv']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->sign($request)->assertRedirect(route('sign.show', $request->token));

        $request->refresh();
        $offer->refresh();
        $this->assertSame('accepted', $request->decision);
        $this->assertSame('Maria Huber', $request->signer_name);
        $this->assertSame('link', $request->method);
        $this->assertTrue($request->includes_dpa);
        $this->assertSame($offer->document_hash, $request->document_hash);
        $this->assertNotNull($offer->accepted_at);
        $this->assertSame('accepted', $offer->status);

        // One signed PDF: offer pages + DPA + record
        $signed = file_get_contents($request->getFirstMedia('signed')->getPath());
        $this->assertStringStartsWith('%PDF', $signed);
        $this->assertSame(hash('sha256', $signed), $request->signed_hash);
        $offerPages = preg_match_all('/\/Type\s*\/Page[^s]/', file_get_contents($offer->getFirstMedia('document')->getPath()));
        $this->assertGreaterThan($offerPages + 1, preg_match_all('/\/Type\s*\/Page[^s]/', $signed));
        $this->assertNotEmpty($request->protocol['dpa']['hash']);

        Queue::assertPushed(SendSignatureMails::class);

        // Once more is not possible
        $this->sign($request)->assertRedirect();
        $this->assertSame(1, SignatureRequest::whereNotNull('decision')->count());

        $this->get(route('sign.show', $request->token))->assertInertia(fn (Assert $page) => $page->where('state', 'done')->where('done.decision', 'accepted'));
        $this->get(route('sign.document', [$request->token, 'unterschrieben']))->assertOk();
    }

    public function test_mails_go_to_the_customer_and_the_business(): void
    {
        Mail::fake();
        Notification::fake();
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();
        $this->logout();

        $this->sign($request);
        (new SendSignatureMails($request->fresh()))->handle(app(OfferSigning::class));

        Mail::assertSent(OfferSignedMail::class, fn (OfferSignedMail $mail) => $mail->hasTo('office@duschking.at') && count($mail->attachments()) === 1);
        Notification::assertSentTo($this->user, OfferDecidedNotification::class);
    }

    public function test_second_offer_of_the_customer_needs_no_new_dpa(): void
    {
        Queue::fake();
        $first = $this->offer();
        $second = $this->offer(['number' => 'A-2026-002']);
        $this->logout();

        $this->sign($first->ensureSignatureRequest());
        $request = $second->ensureSignatureRequest();

        $this->get(route('sign.show', $request->token))->assertInertia(fn (Assert $page) => $page
            ->where('dpa.required', false)
            ->where('dpa.existing', '2026-12-18')
            ->where('links.dpa', null));

        $this->sign($request);
        $this->assertFalse($request->fresh()->includes_dpa);
        $this->assertSame('A-2026-001', $request->fresh()->protocol['dpa']['offer']);
    }

    public function test_signing_needs_name_consent_and_a_real_signature(): void
    {
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();
        $this->logout();

        $this->sign($request, ['signer_name' => '', 'consent' => false, 'signature' => ''])
            ->assertSessionHasErrors(['signer_name', 'consent', 'signature']);

        $empty = imagecreatetruecolor(600, 200);
        imagesavealpha($empty, true);
        imagefill($empty, 0, 0, imagecolorallocatealpha($empty, 0, 0, 0, 127));
        ob_start();
        imagepng($empty);
        $this->sign($request, ['signature' => 'data:image/png;base64,'.base64_encode(ob_get_clean())])->assertSessionHasErrors('signature');

        $this->assertNull($request->fresh()->decision);
    }

    public function test_customer_can_decline_with_a_reason(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();
        $this->logout();

        $this->post(route('sign.store', $request->token), ['decision' => 'decline', 'reason' => 'Zu teuer'])->assertRedirect();

        $this->assertSame('declined', $request->fresh()->decision);
        $this->assertSame('Zu teuer', $request->fresh()->decline_reason);
        $this->assertNotNull($offer->fresh()->declined_at);
        $this->assertNull($request->fresh()->getFirstMedia('signed'));
    }

    public function test_expired_and_withdrawn_offers_cannot_be_signed(): void
    {
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();

        $this->post(route('offers.withdraw', $offer))->assertSessionHas('success');
        $this->assertSame('withdrawn', $offer->fresh()->status);

        $this->logout();
        $this->get(route('sign.show', $request->token))->assertInertia(fn (Assert $page) => $page->where('state', 'withdrawn'));
        $this->sign($request)->assertSessionHasErrors('decision');

        $this->actingAs($this->user);
        $other = $this->offer(['number' => 'A-2026-002']);
        $other->forceFill(['valid_until' => '2026-12-01'])->save();
        $expired = $other->ensureSignatureRequest();
        $this->logout();
        $this->get(route('sign.show', $expired->token))->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));
        $this->sign($expired)->assertSessionHasErrors('decision');

        $this->get('/a/'.str_repeat('x', 24))->assertNotFound();
    }

    public function test_copy_can_withdraw_the_original(): void
    {
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));

        $this->post(route('offers.duplicate', $offer), ['withdraw' => true]);

        $offer->refresh();
        $request = $offer->signatureRequests()->first();
        $this->assertNotNull($offer->withdrawn_at);
        $this->assertSame('withdrawn', $request->state());
        $this->logout();
        $this->get($request->url())->assertInertia(fn (Assert $page) => $page->where('state', 'withdrawn'));
    }

    public function test_withdrawn_offer_can_be_reopened_with_the_same_link(): void
    {
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $request = $offer->fresh()->signatureRequest()->first();

        $this->post(route('offers.withdraw', $offer))->assertSessionHas('success');
        $this->assertSame('withdrawn', $offer->fresh()->status);
        $this->assertTrue($offer->fresh()->canReopen());

        $this->post(route('offers.reopen', $offer))->assertSessionHas('success');
        $this->assertNull($offer->fresh()->withdrawn_at);
        $this->assertSame('sign', $request->fresh()->state());
        $this->assertTrue($offer->fresh()->signatureRequest()->first()->is($request));
    }

    public function test_reopening_restores_the_link_revoked_by_an_earlier_withdrawal(): void
    {
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $request = $offer->fresh()->signatureRequest()->first();
        // Withdrawn before: the link was revoked along with it
        $request->forceFill(['revoked_at' => now()])->save();
        $offer->forceFill(['withdrawn_at' => now()])->save();

        $this->post(route('offers.reopen', $offer));

        $this->assertSame('sign', $request->fresh()->state());
    }

    public function test_link_can_be_locked_and_released_while_the_offer_stays_open(): void
    {
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $request = $offer->fresh()->signatureRequest()->first();

        $this->post(route('offers.signature.lock', $offer))->assertSessionHas('success');
        $this->assertSame('locked', $request->fresh()->state());
        $this->assertSame('sent', $offer->fresh()->status);
        $this->get(route('offers.edit', $offer))->assertInertia(fn (Assert $page) => $page->where('signing.link.state', 'locked'));

        $this->logout();
        $this->get($request->url())->assertInertia(fn (Assert $page) => $page->where('state', 'locked'));
        $this->sign($request);
        $this->assertNull($offer->fresh()->accepted_at);

        $this->actingAs($this->user);
        $this->delete(route('offers.signature.unlock', $offer))->assertSessionHas('success');
        $this->assertSame('sign', $request->fresh()->state());
    }

    public function test_sending_the_offer_releases_a_locked_link(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $this->post(route('offers.signature.lock', $offer));

        $this->post(route('offers.send', $offer), ['to' => 'office@duschking.at', 'subject' => 'Angebot'])->assertSessionHas('success');

        $this->assertSame('sign', $offer->fresh()->signatureRequest()->first()->state());
    }

    public function test_offer_accepted_on_paper_is_confirmed_digitally(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $this->post(route('offers.accept', $offer));
        $this->post(route('offers.paper.store', $offer), ['file' => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")])->assertSessionHas('success');

        $this->post(route('offers.signature.store', $offer))->assertSessionHas('success');
        $request = $offer->fresh()->signatureRequest()->first();
        $this->assertSame('2027-01-17', $request->expires_at->toDateString());

        $this->post(route('offers.signature.send', $offer), ['to' => 'office@duschking.at', 'subject' => 'Bitte bestätigen'])->assertSessionHas('success');
        Queue::assertPushed(SendSignatureRequestEmail::class, fn ($job) => $job->request->is($request));

        Mail::fake();
        (new SendSignatureRequestEmail($request, 'office@duschking.at', 'Bitte bestätigen'))->handle();
        Mail::assertSent(SignatureRequestMail::class, fn (SignatureRequestMail $mail) => str_contains($mail->render(), $request->url()));

        $this->logout();
        $this->get(route('sign.show', $request->token))->assertInertia(fn (Assert $page) => $page->where('state', 'confirm'));
        $this->post(route('sign.store', $request->token), ['decision' => 'decline'])->assertSessionHasErrors('decision');

        $acceptedAt = $offer->fresh()->accepted_at;
        $this->sign($request)->assertRedirect();

        $this->assertSame('confirmed', $request->fresh()->decision);
        $this->assertEquals($acceptedAt, $offer->fresh()->accepted_at);
        $this->assertSame('18.12.2026', $request->fresh()->protocol['paper_accepted_at']);
        $this->assertNotNull($offer->fresh()->getFirstMedia('paper'));
    }

    public function test_offer_mail_links_to_the_signing_page(): void
    {
        $offer = $this->offer();
        $html = (new OfferMail($offer, 'Angebot'))->render();

        $this->assertStringContainsString($offer->signatureRequest()->first()->url(), $html);
    }

    public function test_onsite_signing_is_recorded_for_the_business_only(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();

        $this->get(route('sign.show', [$request->token, 'vor-ort' => 1]))->assertInertia(fn (Assert $page) => $page->where('onsite', true));
        // Own visits don't count as viewed by the customer
        $this->assertNull($request->fresh()->first_viewed_at);

        $this->sign($request, ['onsite' => true]);
        $this->assertSame('onsite', $request->fresh()->method);

        // A stranger can't claim "vor Ort"
        $second = $this->offer(['number' => 'A-2026-002'])->ensureSignatureRequest();
        $this->logout();
        $this->sign($second, ['onsite' => true]);
        $this->assertSame('link', $second->fresh()->method);
    }

    public function test_demo_sends_no_signature_mails(): void
    {
        Mail::fake();
        Notification::fake();
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();
        $this->user->forceFill(['email' => User::DEMO_EMAIL])->save();
        $this->logout();

        $this->sign($request);
        (new SendSignatureMails($request->fresh()))->handle(app(OfferSigning::class));

        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_signature_routes_of_others_are_forbidden(): void
    {
        $offer = $this->offer();
        $other = User::factory()->create();

        $this->actingAs($other)->post(route('offers.withdraw', $offer))->assertForbidden();
        $this->actingAs($other)->get(route('offers.signature.qr', $offer))->assertForbidden();
        $this->actingAs($other)->post(route('offers.signature.store', $offer))->assertForbidden();
    }

    public function test_offer_page_shows_the_signing_status(): void
    {
        $offer = $this->offer();
        $offer->ensureSignatureRequest();

        $this->get(route('offers.edit', $offer))->assertInertia(fn (Assert $page) => $page
            ->where('signing.link.state', 'sign')
            ->where('signing.dpa.existing', null)
            ->where('signing.result', null));

        $this->get(route('offers.signature.qr', $offer))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_signatures_are_part_of_the_backup(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $request = $offer->ensureSignatureRequest();
        $this->logout();
        $this->sign($request);

        $backup = app(\App\Services\Backup::class)->export($this->user);
        $this->assertCount(1, $backup['data']['signature_requests']);
        $this->assertEqualsCanonicalizing(['document', 'signature', 'signed'], collect($backup['offer_files'])->pluck('collection')->all());

        app(\App\Services\Backup::class)->restore($this->user, json_decode(json_encode($backup), true), true);

        $restored = $this->user->offers()->first()->signatureRequests()->first();
        $this->assertSame('accepted', $restored->decision);
        $this->assertNotNull($restored->getFirstMedia('signed'));
        $this->assertNotNull($this->user->offers()->first()->getFirstMedia('document'));
    }

    /**
     * Writes sample PDFs for looking at the layout (MESYNC_SAMPLE_PDFS=<folder>).
     */
    public function test_sample_pdfs(): void
    {
        $folder = getenv('MESYNC_SAMPLE_PDFS');
        if (! $folder) {
            $this->markTestSkipped('Only on demand.');
        }

        Queue::fake();
        $this->user->addMediaFromBase64($this->signature(), 'image/png')->usingFileName('unterschrift.png')->toMediaCollection('signature');
        $offer = $this->offer();
        $this->post(route('offers.sent', $offer));
        $request = $offer->fresh()->signatureRequest()->first();
        $this->logout();
        $this->sign($request);

        file_put_contents($folder.'/angebot.pdf', file_get_contents($offer->fresh()->getFirstMedia('document')->getPath()));
        file_put_contents($folder.'/unterschrieben.pdf', file_get_contents($request->fresh()->getFirstMedia('signed')->getPath()));
        $this->assertTrue(true);
    }
}
