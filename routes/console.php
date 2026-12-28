<?php

use App\Modules\Invitations\Services\InvitationService;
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
