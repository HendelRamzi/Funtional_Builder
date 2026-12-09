<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_comment_threads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('revision_id');
            $table->foreignId('functional_document_id');
            $table->foreign(['revision_id', 'functional_document_id'], 'revision_thread_revision_fk')->references(['id', 'functional_document_id'])->on('document_revisions')->restrictOnDelete();
            $table->uuid('element_id');
            $table->foreign(['element_id', 'functional_document_id'], 'revision_thread_element_fk')->references(['id', 'functional_document_id'])->on('document_elements')->restrictOnDelete();
            $table->uuid('context_version_id')->nullable();
            $table->foreign(['context_version_id', 'element_id'])->references(['id', 'element_id'])->on('document_element_versions')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users', indexName: 'revision_thread_creator_fk')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users', indexName: 'revision_thread_resolver_fk')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['revision_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_comment_threads');
    }
};
