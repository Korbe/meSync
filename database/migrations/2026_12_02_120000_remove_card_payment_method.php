<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Card is no longer a payment method: card payments arrive on the bank account like a transfer.
     */
    public function up(): void
    {
        DB::table('invoice_payments')->where('method', 'card')->update(['method' => 'transfer']);
    }

    public function down(): void
    {
        // Which payments were card payments is not known anymore
    }
};
