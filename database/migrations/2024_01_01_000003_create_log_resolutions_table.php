<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('log_entry_id')->constrained('log_entries')->onDelete('cascade');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('previous_resolution_at')->nullable();
            $table->timestamps();

            $table->index('log_entry_id', 'idx_resolution_entry_id');
            $table->index(['user_id', 'user_type'], 'idx_resolution_user');
            $table->index('created_at', 'idx_resolution_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_resolutions');
    }
};
