<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * A long form with the guide rail of Micro Projects and instant messages: a field shows its desktop rule as soon as it is left, and
 * every rule after a save attempt. The component gives entryIssues() (DesktopRules).
 */
trait GuidedForm
{
    /** @var list<string> error keys of the fields already visited */
    public array $touched = [];

    public bool $tried = false;

    /** @return array{errors: array<string, string>, warnings: array<string, string>, missing: list<string>} */
    abstract protected function entryIssues(): array;

    /** The error key of a changed property. */
    protected function errorKey(string $property): ?string
    {
        return $property;
    }

    public function updatedGuidedForm(string $property): void
    {
        $key = $this->errorKey($property);
        if ($key !== null && ! in_array($key, $this->touched, true)) {
            $this->touched[] = $key;
        }
        if ($key !== null) {
            $this->resetValidation($key);
        }
    }

    /** Stops a save that breaks a desktop rule and shows every message. */
    protected function guardEntry(): void
    {
        $this->tried = true;
        $errors = $this->entryIssues()['errors'];
        if ($errors !== []) {
            $this->dispatch('form-errors');
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  list<array{anchor: string, title: string, fields: array<string, mixed>}>  $sections  fields: error key => current value
     * @return array{steps: list<array<string, mixed>>, issues: array<string, mixed>, shown: array<string, string>}
     */
    protected function guide(array $sections): array
    {
        $issues = $this->entryIssues();
        $steps = array_map(fn (array $section) => [
            'anchor' => $section['anchor'], 'title' => $section['title'], 'total' => count($section['fields']),
            'filled' => count(array_filter($section['fields'], fn ($v) => $v !== null && $v !== '')),
            'missing' => array_values(array_intersect_key($issues['errors'], $section['fields'])),
        ], $sections);
        $shown = $this->tried ? $issues['errors'] : array_intersect_key($issues['errors'], array_flip($this->touched));

        return ['steps' => $steps, 'issues' => $issues, 'shown' => $shown];
    }
}
