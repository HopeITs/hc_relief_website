<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Forms\StandardForms;
use Illuminate\Console\Command;

/** Adds the relief, medical and coupon forms the field teams use. Safe to repeat: a form that is already there is left alone. */
class FormsStandard extends Command
{
    protected $signature = 'forms:standard {--by= : username the forms are recorded under} {--center=1}';

    protected $description = 'Add the ready relief, medical and coupon forms';

    public function handle(StandardForms $forms): int
    {
        $actor = Account::query()->where('username', (string) $this->option('by'))->first();
        if ($actor === null) {
            $this->error('Give an existing username with --by=');

            return self::FAILURE;
        }
        foreach ($forms->ensure($actor, (int) $this->option('center')) as $key => $added) {
            $this->line($key.': '.($added ? 'added' : 'already there'));
        }

        return self::SUCCESS;
    }
}
