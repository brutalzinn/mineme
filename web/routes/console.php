<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:prune-chunked-uploads')->daily();

// SFTP uploads become commits within a minute, plus the manual "publish now"
// action on the modpack settings page.
Schedule::command('mineme:ingest-ftp')->everyMinute()->withoutOverlapping();
