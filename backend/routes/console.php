<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('fetch:asset-data')->dailyAt('00:00'); // ดึงราคาทุกเที่ยงคืน
Schedule::command('fetch:news')->hourly(); // ดึงข่าวทุกชั่วโมง
Schedule::command('cleanup:paper-trades --days=7')->daily();
