<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('streams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('stream_source_url');
            $table->boolean('is_live')->default(false);
            $table->decimal('spam_threshold', 3, 2)->default(0.60);
            $table->timestamps();
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(
                'ALTER TABLE streams ADD CONSTRAINT streams_spam_threshold_check CHECK (spam_threshold >= 0 AND spam_threshold <= 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('streams');
    }
};
