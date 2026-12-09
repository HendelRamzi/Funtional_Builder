<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_comment_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('thread_id')->constrained('document_comment_threads', indexName: 'revision_message_thread_fk')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users', indexName: 'revision_message_author_fk')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['thread_id', 'created_at'], 'revision_messages_thread_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_comment_messages');
    }
};
