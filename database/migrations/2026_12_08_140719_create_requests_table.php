<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 100);
            $table->string('subject_type', 100);
            $table->string('subject_id');
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('pending');
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('submitted_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_message')->nullable();
            $table->timestamps();
            $table->index(['assignee_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX one_pending_request ON requests(type,subject_type,subject_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('requests');
    }
};
