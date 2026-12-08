<?php

namespace Database\Factories\Modules\Requests\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\Requests\Infrastructure\Eloquent\RequestEvent;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RequestEvent> */
class RequestEventFactory extends Factory
{
    protected $model = RequestEvent::class;

    public function definition(): array
    {
        return ['request_id' => WorkflowRequest::factory(), 'event' => 'submitted', 'new_status' => 'pending', 'actor_id' => User::factory()];
    }
}
