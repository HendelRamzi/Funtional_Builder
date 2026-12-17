<?php

namespace App\Modules\FunctionalDocuments\Application;

use Illuminate\Validation\ValidationException;

final class RevisionValidationReport
{
    public array $errors = [];

    public array $warnings = [];

    public array $context = [];

    public function check(bool $valid, string $message, ?string $field = null, ?string $label = null, ?string $row = null): void
    {
        if (! $valid) {
            $this->errors[] = $this->entry($message, $field, $label, $row);
        }
    }

    public function warn(string $message, ?string $field = null, ?string $label = null, ?string $row = null): void
    {
        $this->warnings[] = $this->entry($message, $field, $label, $row);
    }

    public function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw ValidationException::withMessages(['document' => array_column($this->errors, 'message')]);
        }
    }

    private function entry(string $message, ?string $field, ?string $label, ?string $row): array
    {
        return [
            ...$this->context, 'message' => __($message), 'label' => $label,
            'target' => $field === null ? null : ($row ?? $this->context['equipmentId']).':'.$field,
        ];
    }
}
