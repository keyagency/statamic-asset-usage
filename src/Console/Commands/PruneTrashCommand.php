<?php

namespace KeyAgency\AssetUsage\Console\Commands;

use Illuminate\Console\Command;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Trash\Trash;
use Statamic\Console\RunsInPlease;
use Statamic\Support\Str;

class PruneTrashCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'statamic:asset-usage:prune-trash
        {--all : Empty the trash, whatever the age of the files}
        {--force : Empty it without asking for confirmation}';

    protected $description = 'Delete files from the trash once they are older than trash_days';

    public function handle(): int
    {
        $trash = new Trash;

        if ($this->option('all')) {
            ['files' => $files, 'bytes' => $bytes] = $trash->totals();

            if (! $this->option('force') && ! $this->confirm(sprintf('Permanently delete all %d files in the trash (%s)?', $files, Str::fileSizeForHumans($bytes, 1)), false)) {
                $this->components->warn('Nothing was deleted.');

                return self::SUCCESS;
            }
        } elseif (Settings::trashDays() === null) {
            $this->components->info('Files are kept in the trash forever (trash_days is null).');
        }

        $deleted = $trash->prune((bool) $this->option('all'));

        $this->components->info(sprintf('Deleted %d %s from the trash.', $deleted, Str::plural('file', $deleted)));

        return self::SUCCESS;
    }
}
