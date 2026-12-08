<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('request_id')->constrained('requests')->restrictOnDelete();
            $table->string('event', 32);
            $table->string('previous_status', 16)->nullable();
            $table->string('new_status', 16);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('comment')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_events');
    }
};
