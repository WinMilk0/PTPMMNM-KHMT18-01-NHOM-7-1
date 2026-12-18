<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_author_name')->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending_review');
            $table->decimal('spam_score', 4, 3)->nullable();
            $table->string('moderation_source', 20)->default('fallback_pending');
            $table->string('idempotency_key', 255)->unique();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->index(['stream_id', 'status', 'created_at'], 'comments_stream_status_created_idx');
            $table->index(['stream_id', 'id'], 'comments_stream_id_idx');
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement(
                "ALTER TABLE comments ADD CONSTRAINT comments_status_check CHECK (status IN ('published', 'pending_review', 'hidden'))"
            );
            Schema::getConnection()->statement(
                "ALTER TABLE comments ADD CONSTRAINT comments_moderation_source_check CHECK (moderation_source IN ('ai', 'manual', 'fallback_pending'))"
            );
            Schema::getConnection()->statement(
                'ALTER TABLE comments ADD CONSTRAINT comments_spam_score_check CHECK (spam_score IS NULL OR (spam_score >= 0 AND spam_score <= 1))'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
