<?php

namespace App\Console\Commands;

use App\Services\MockupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneMockups extends Command
{
    protected $signature = 'mockups:prune {--days= : Delete composites older than this many days (default: config mockups.prune_after_days)}
                                          {--all : Delete every generated composite and lighting map}';

    protected $description = 'Delete generated room-mockup composites (they are regenerated on demand)';

    public function handle(MockupService $mockups): int
    {
        $disk = Storage::disk(config('mockups.storage_disk'));
        $root = config('mockups.storage_dir');
        $currentVersionDir = $mockups->versionDir();

        if ($this->option('all')) {
            $disk->deleteDirectory($root);
            $this->info('All mockup composites deleted.');

            return self::SUCCESS;
        }

        // Older versions are never served again.
        foreach ($disk->directories($root) as $directory) {
            if ($directory !== $currentVersionDir) {
                $disk->deleteDirectory($directory);
                $this->line("Deleted old version {$directory}");
            }
        }

        $days = (int) ($this->option('days') ?? config('mockups.prune_after_days'));
        $cutoff = now()->subDays($days)->getTimestamp();
        $deleted = 0;

        foreach ($disk->directories($currentVersionDir) as $artworkDirectory) {
            if (str_ends_with($artworkDirectory, '/_maps')) {
                continue; // lighting maps are per mockup, tiny, and reused by every artwork
            }

            foreach ($disk->files($artworkDirectory) as $file) {
                if ($disk->lastModified($file) < $cutoff) {
                    $disk->delete($file);
                    $deleted++;
                }
            }

            if (empty($disk->files($artworkDirectory))) {
                $disk->deleteDirectory($artworkDirectory);
            }
        }

        $this->info("Deleted {$deleted} composites older than {$days} days.");

        return self::SUCCESS;
    }
}
