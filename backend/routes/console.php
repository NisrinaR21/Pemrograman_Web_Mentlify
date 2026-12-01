<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Services\BookingService;
use Illuminate\Support\Facades\Schedule;

// Kedaluwarsakan booking yang tidak dikonfirmasi dan cairkan koin sesi yang sudah selesai.
Artisan::command('bookings:settle', function (BookingService $bookings) {
    $expired = $bookings->expirePending();
    $settled = $bookings->settleDue();

    $this->info("Booking kedaluwarsa: {$expired}, sesi diselesaikan: {$settled}");
})->purpose('Kedaluwarsakan booking menunggu dan selesaikan sesi (komisi 20%)');

Schedule::command('bookings:settle')->everyMinute()->withoutOverlapping();

use App\Services\DisputeService;

// Tandai sengketa yang sudah sampai hari kerja ke-2 (pengingat untuk admin sengketa).
Artisan::command('disputes:remind', function (DisputeService $disputes) {
    $this->info('Pengingat sengketa dicatat: '.$disputes->remindDue());
})->purpose('Catat pengingat SLA hari kerja ke-2 untuk sengketa yang belum diputus');

Schedule::command('disputes:remind')->hourly()->withoutOverlapping();
