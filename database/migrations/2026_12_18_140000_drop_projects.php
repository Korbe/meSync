<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

return new class extends Migration
{
    /**
     * Projects were never used: they go, with their files. Offers, invoices and maintenance
     * contracts stay, only their link to a project is dropped.
     */
    public function up(): void
    {
        // Through the media model, so the files on disk are deleted too
        Media::query()->where('model_type', 'App\\Models\\Project')->get()->each->delete();
        DB::table('media')->where('model_type', 'App\\Models\\Project')->delete();

        foreach (['offers', 'invoices', 'maintenance_contracts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropConstrainedForeignId('project_id');
            });
        }

        Schema::dropIfExists('projects');
    }

    public function down(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('name');
            $table->string('url')->nullable();
            $table->text('notes')->nullable();
            $table->date('ordered_at')->nullable();
            $table->date('completed_at')->nullable();
            $table->timestamps();
        });

        foreach (['offers', 'invoices', 'maintenance_contracts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            });
        }
    }
};
