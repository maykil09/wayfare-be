<?php

use App\Modules\Invitations\Services\InvitationService;
use App\Modules\Media\Services\MediaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('invitations:expire', function (InvitationService $invitations) {
    $this->info("Expired {$invitations->expirePastDue()} invitation(s).");
})->purpose('Mark past-due trip invitations as expired');

Schedule::command('invitations:expire')->hourly()->withoutOverlapping();

Artisan::command('media:fail-stuck', function (MediaService $media) {
    $this->info("Marked {$media->failStuck()} stuck upload(s) as failed.");
})->purpose('Mark media whose processing never finished as failed');

Schedule::command('media:fail-stuck')->hourly()->withoutOverlapping();
