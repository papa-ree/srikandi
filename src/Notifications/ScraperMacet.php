<?php

namespace Bale\Srikandi\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class ScraperMacet extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $namaClient,
        public ?Carbon $terakhirBerhasil,
        public ?Carbon $terakhirGagal = null,
        public ?string $kodeError = null,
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
        $gagal = $this->terakhirGagal === null
            ? 'Scraper tidak mengirim laporan sejak itu. Periksa apakah scraper masih berjalan.'
            : sprintf(
                "Gagal terakhir: %s (%s)\n\nPeriksa apakah password Srikandi sudah kedaluwarsa. Jika ya, ganti di aplikasi Srikandi, lalu simpan password baru di menu Client Srikandi pada Rakaca.",
                $this->waktu($this->terakhirGagal),
                $this->kodeError ?? 'tanpa kode error',
            );

        return sprintf(
            "%s: pengambilan naskah Srikandi berhenti.\n\nBerhasil terakhir: %s\n%s",
            $this->namaClient,
            $this->terakhirBerhasil === null ? 'belum pernah' : $this->waktu($this->terakhirBerhasil),
            $gagal,
        );
    }

    protected function waktu(Carbon $waktu): string
    {
        return $waktu->copy()->setTimezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB';
    }
}
