<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    $cutoff = now()->subMinutes(30)->getTimestamp();
    $directories = [
        storage_path('app/private/imports/units'),
        storage_path('app/private/imports/item-categories'),
        storage_path('app/private/imports/item-types'),
        storage_path('app/private/tmp'),
    ];

    foreach ($directories as $dir) {
        if (! is_dir($dir)) {
            continue;
        }

        foreach (File::files($dir) as $file) {
            if ($file->getMTime() < $cutoff) {
                @unlink($file->getPathname());
            }
        }
    }
})->hourly()->name('prune-import-and-tmp-files');
