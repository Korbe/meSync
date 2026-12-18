<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The project invoice of the offer already bills the first 12 months of maintenance:
        // at the go-live they count as paid, the next maintenance invoice comes a year later
        Schema::table('maintenance_contracts', function (Blueprint $table) {
            $table->foreignId('prepaid_invoice_id')->nullable()->after('next_invoice_date')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prepaid_invoice_id');
        });
    }
};
