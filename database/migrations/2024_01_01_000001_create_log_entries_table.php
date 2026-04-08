<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('channel');
            $table->unsignedTinyInteger('level');
            $table->string('level_name');
            $table->text('message');
            $table->string('exception_class')->nullable();
            $table->string('exception_code', 100)->nullable();
            $table->string('file', 500)->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->string('trace_hash', 64)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamps();

            $table->index(['level', 'created_at'], 'idx_level_created_at');
            $table->index(['channel', 'created_at'], 'idx_channel_created_at');
            $table->index('trace_hash', 'idx_trace_hash');
            $table->index('resolved_at', 'idx_resolved_at');
            $table->index(['level_name', 'created_at'], 'idx_level_name_created_at');
            $table->index('uuid', 'idx_uuid');
            $table->index('created_at', 'idx_created_at');
            
            // Composite index for common filter combinations
            $table->index(['level', 'channel', 'created_at'], 'idx_level_channel_created_at');
            
            // Full-text search index (MySQL/PostgreSQL)
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX idx_message_search ON log_entries USING GIN (to_tsvector(\'english\', message))');
            } elseif (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE log_entries ADD FULLTEXT INDEX idx_message_fulltext (message, exception_class)');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_entries');
    }
};
