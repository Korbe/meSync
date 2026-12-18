<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Digital signature of an offer: link / QR code for the customer and, once signed,
        // the record of who signed what, when and how
        Schema::create('signature_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            // Without: valid as long as the offer is (valid_until)
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            // accepted | declined | confirmed (accepted on paper before, signed digitally now)
            $table->string('decision', 20)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('signer_role')->nullable();
            $table->text('decline_reason')->nullable();
            // link (QR code / link, customer's own device) | onsite (device of the business)
            $table->string('method', 20)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->boolean('includes_dpa')->default(false);
            $table->char('document_hash', 64)->nullable();
            $table->char('signed_hash', 64)->nullable();
            // Versions of terms, privacy policy and DPA, paper acceptance date
            $table->json('protocol')->nullable();
            $table->timestamps();
        });

        Schema::table('offers', function (Blueprint $table) {
            // SHA-256 of the frozen PDF: from sending on, the offer is this file
            $table->char('document_hash', 64)->nullable()->after('terms_version');
            $table->timestamp('withdrawn_at')->nullable()->after('declined_at');
            // Customer signs the DPA again although there is one already (e.g. new text)
            $table->boolean('renew_dpa')->default(false)->after('withdrawn_at');
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            // Data processing agreement (AVV), signed along with the first offer of a customer
            $table->boolean('dpa_enabled')->default(true);
            $table->longText('dpa_template')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['dpa_enabled', 'dpa_template']);
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['document_hash', 'withdrawn_at', 'renew_dpa']);
        });

        Schema::dropIfExists('signature_requests');
    }
};
