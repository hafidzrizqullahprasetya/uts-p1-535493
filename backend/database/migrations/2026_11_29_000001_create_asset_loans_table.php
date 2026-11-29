<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('borrower_name', 120);
            $table->string('borrower_nim', 30);
            $table->string('purpose', 255);
            $table->timestamp('borrowed_at');
            $table->timestamp('due_at');
            $table->timestamp('returned_at')->nullable();
            $table->string('return_note', 255)->nullable();
            $table->timestamps();

            $table->index(['borrower_nim', 'returned_at'], 'asset_loans_borrower_active_idx');
            $table->index(['asset_id', 'returned_at'], 'asset_loans_asset_active_idx');
        });

        // Partial unique index works in both PostgreSQL and SQLite 3.8+ to block concurrent active loans per asset.
        DB::statement('CREATE UNIQUE INDEX asset_loans_active_asset_unique ON asset_loans (asset_id) WHERE returned_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_loans');
    }
};
