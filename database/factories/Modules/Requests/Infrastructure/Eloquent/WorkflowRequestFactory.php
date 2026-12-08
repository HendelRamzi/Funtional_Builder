<?php

namespace Database\Factories\Modules\Requests\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkflowRequest> */
class WorkflowRequestFactory extends Factory
{
    protected $model = WorkflowRequest::class;

    public function definition(): array
    {
        return ['type' => 'revision.publish', 'subject_type' => 'document_revision', 'subject_id' => DocumentRevision::factory(), 'requester_id' => User::factory(), 'status' => 'pending', 'submitted_at' => now(), 'payload' => ['save_version' => 0]];
    }
}
