<?php

namespace Bale\Srikandi\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class PasswordPerluDiganti extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $namaClient,
        public Carbon $terakhirDisimpan,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['wara'];
    }

    public function toWara($notifiable = null): string
    {
        return sprintf(
            "%s: password Srikandi perlu segera diganti.\n\nKredensial terakhir disimpan di Rakaca: %s (%d hari lalu)\n\nGanti password di aplikasi Srikandi, lalu simpan password baru di menu Client Srikandi pada Rakaca di hari yang sama. Pengingat ini berhenti setelah password baru disimpan.",
            $this->namaClient,
            $this->terakhirDisimpan->copy()->setTimezone('Asia/Jakarta')->format('d-m-Y'),
            (int) $this->terakhirDisimpan->diffInDays(now()),
        );
    }
}
