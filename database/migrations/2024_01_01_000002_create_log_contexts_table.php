<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        Schema::create('log_contexts', function (Blueprint $table) use ($driver) {
            $table->id();
            $table->foreignId('log_entry_id')->constrained('log_entries')->onDelete('cascade');
            $table->string('key');
            $table->json('value');
            
            // Use virtual column for MySQL/PostgreSQL, regular column for SQLite
            if ($driver === 'mysql') {
                $table->string('value_hash', 64)->virtualAs('MD5(value)');
            } elseif ($driver === 'pgsql') {
                $table->string('value_hash', 64)->virtualAs('MD5(value::text)');
            } else {
                // SQLite and other databases - use a nullable column
                $table->string('value_hash', 64)->nullable();
            }
            
            $table->timestamps();

            $table->index(['key', 'value_hash'], 'idx_context_key_hash');
            $table->index('log_entry_id', 'idx_context_log_entry_id');
            $table->index(['key', 'log_entry_id'], 'idx_context_key_entry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_contexts');
    }
};
