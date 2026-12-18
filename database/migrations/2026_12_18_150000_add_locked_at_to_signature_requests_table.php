<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link blocked for now (the offer stays open): released again, the same link and QR code work
        Schema::table('signature_requests', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable()->after('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::table('signature_requests', function (Blueprint $table) {
            $table->dropColumn('locked_at');
        });
    }
};
