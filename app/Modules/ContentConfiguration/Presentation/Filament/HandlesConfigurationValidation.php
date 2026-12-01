<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Rattache les erreurs métier aux champs du formulaire Filament. */
trait HandlesConfigurationValidation
{
    protected function persistConfiguration(Closure $callback): Model
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $path = match (true) {
                    str_starts_with($field, 'groups') => 'definition.groups',
                    $field === 'rubrics' => 'rubric_selection',
                    default => $field,
                };
                $errors['data.'.$path] = [...($errors['data.'.$path] ?? []), ...$messages];
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
