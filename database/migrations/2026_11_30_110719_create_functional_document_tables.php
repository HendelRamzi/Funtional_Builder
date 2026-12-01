<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Socle documentaire additif ; les configurations existantes ne sont pas modifiées. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 100);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('functional_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('document_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('functional_document_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('version')->default(0);
            $table->json('reference_content')->nullable();
            $table->timestamp('reference_initialized_at')->nullable();
            $table->foreignId('lock_owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('lock_token')->nullable();
            $table->timestamp('lock_expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('document_sections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('draft_id')->constrained('document_drafts')->restrictOnDelete();
            $table->string('family_code', 32);
            $table->string('label');
            $table->unsignedInteger('position');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('deleted_individually')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['id', 'draft_id']);
        });
        Schema::create('document_equipments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('draft_id')->constrained('document_drafts')->restrictOnDelete();
            $table->uuid('section_id');
            $table->foreignId('equipment_type_id')->nullable()->constrained('equipments')->nullOnDelete();
            $table->string('source_type_key');
            $table->json('type_snapshot');
            $table->string('tag')->nullable();
            $table->string('normalized_tag')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('position');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('deleted_individually')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->foreign(['section_id', 'draft_id'])->references(['id', 'draft_id'])->on('document_sections')->restrictOnDelete();
            $table->unique(['id', 'draft_id']);
        });
        Schema::create('document_rubrics', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('draft_id')->constrained('document_drafts')->restrictOnDelete();
            $table->uuid('equipment_id');
            $table->foreignId('rubric_id')->nullable()->constrained('rubrics')->nullOnDelete();
            $table->string('source_rubric_key');
            $table->unsignedInteger('position');
            $table->json('definition_snapshot');
            $table->json('content');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('deleted_individually')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->foreign(['equipment_id', 'draft_id'])->references(['id', 'draft_id'])->on('document_equipments')->restrictOnDelete();
            $table->unique(['id', 'draft_id']);
        });
        // SQLite : unicité sur les seules lignes actives, y compris après restauration.
        DB::statement('CREATE UNIQUE INDEX sections_active_family ON document_sections(draft_id, family_code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX equipments_active_tag ON document_equipments(draft_id, normalized_tag) WHERE deleted_at IS NULL AND normalized_tag IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX rubrics_active_origin ON document_rubrics(equipment_id, source_rubric_key) WHERE deleted_at IS NULL');
        // Deux FK concrètes et un CHECK évitent les cibles polymorphes non contraintes.
        DB::statement('CREATE TABLE document_comment_threads (
            id VARCHAR(36) PRIMARY KEY NOT NULL,
            draft_id INTEGER NOT NULL REFERENCES document_drafts(id) ON DELETE RESTRICT,
            equipment_id VARCHAR(36), rubric_id VARCHAR(36),
            created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
            resolved_by INTEGER REFERENCES users(id) ON DELETE RESTRICT,
            resolved_at DATETIME, deleted_at DATETIME, created_at DATETIME, updated_at DATETIME,
            CHECK ((equipment_id IS NOT NULL AND rubric_id IS NULL) OR (equipment_id IS NULL AND rubric_id IS NOT NULL)),
            FOREIGN KEY(equipment_id, draft_id) REFERENCES document_equipments(id, draft_id) ON DELETE RESTRICT,
            FOREIGN KEY(rubric_id, draft_id) REFERENCES document_rubrics(id, draft_id) ON DELETE RESTRICT
        )');
        Schema::create('document_comment_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('thread_id');
            $table->foreign('thread_id')->references('id')->on('document_comment_threads')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['thread_id', 'created_at']);
        });
        Schema::create('document_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('draft_id')->constrained('document_drafts')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->uuid('element_id');
            $table->string('operation', 32);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['draft_id', 'version']);
            $table->index(['element_id', 'draft_id']);
        });
        Schema::table('document_comment_threads', fn (Blueprint $table) => $table->index(['draft_id', 'resolved_at']));
    }

    public function down(): void
    {
        foreach (['document_changes', 'document_comment_messages', 'document_comment_threads', 'document_rubrics', 'document_equipments', 'document_sections', 'document_drafts', 'functional_documents', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
