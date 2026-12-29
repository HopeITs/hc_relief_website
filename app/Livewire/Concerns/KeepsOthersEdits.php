<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\Edits;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

/**
 * R13: a form that never writes over what someone else saved after it was opened. The component keeps what it showed ($seen) and
 * saves through saveOver(): changes to different fields are joined, and a field both changed stops the save, says who changed it and
 * to what, and leaves the choice to the person. The record's row is locked first, so nothing can slip in between.
 */
trait KeepsOthersEdits
{
    /** @var array<string, mixed> the stored values this form was opened with */
    #[Locked]
    public array $seen = [];

    /** @var array<string, array{theirs: mixed, mine: mixed, row: bool}> by path in the form */
    #[Locked]
    public array $clashes = [];

    /** @var array{name: string, at: string}|null */
    #[Locked]
    public ?array $clashBy = null;

    /** The record as it is stored now, in the shape of the form. */
    abstract protected function storedForm(): array;

    /** The form as it was typed. */
    abstract protected function typedForm(): array;

    abstract protected function putForm(array $form): void;

    /** @return array{locks: array<string, int|null>, subject: array{string, int}} rows to lock, in order, and the record in the event log */
    abstract protected function editedRecord(): array;

    abstract protected function clashLabel(string $path): string;

    /** Runs $save on the joined form, or returns false and shows what clashed. */
    protected function saveOver(callable $save): bool
    {
        $record = $this->editedRecord();
        $this->clashes = [];

        return DB::transaction(function () use ($save, $record) {
            // The lock comes before any other read, or the reads would still see what was there before the wait.
            foreach (array_filter($record['locks']) as $table => $id) {
                DB::table($table)->where('id', $id)->lockForUpdate()->value('id');
            }
            $now = $this->storedForm();
            $merged = Edits::merge($this->seen, $now, $this->typedForm());
            $this->putForm($merged['form']);
            $this->seen = $now;
            if ($merged['clashes'] !== []) {
                $this->clashes = $merged['clashes'];
                $this->clashBy = Edits::lastBy(...$record['subject']);

                return false;
            }
            $save();

            return true;
        });
    }

    public function useTheirs(string $path): void
    {
        abort_unless(isset($this->clashes[$path]), 422);
        $form = $this->typedForm();
        $theirs = $this->clashes[$path]['theirs'];
        data_set($form, $path, $theirs ?? (is_array($this->clashes[$path]['mine']) ? [] : ''));
        $this->putForm($form);
        unset($this->clashes[$path]);
        $this->resetValidation();
    }

    public function keepMine(string $path): void
    {
        abort_unless(isset($this->clashes[$path]), 422);
        unset($this->clashes[$path]);
    }

    /** @return list<array{path: string, label: string, theirs: string, mine: string, row: bool}> */
    protected function clashRows(): array
    {
        return array_map(function (string $path) {
            $c = $this->clashes[$path];
            $field = substr($path, (int) strrpos('.'.$path, '.'));

            return ['path' => $path, 'label' => $this->clashLabel($path), 'theirs' => Edits::text($field, $c['theirs']), 'mine' => Edits::text($field, $c['mine']), 'row' => $c['row']];
        }, array_keys($this->clashes));
    }
}
