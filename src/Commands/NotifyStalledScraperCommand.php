<?php

namespace Bale\Srikandi\Commands;

use Bale\Srikandi\Models\SrikandiClient;
use Bale\Srikandi\Models\SrikandiSessionSnapshot;
use Bale\Srikandi\Notifications\PasswordPerluDiganti;
use Bale\Srikandi\Notifications\ScraperMacet;
use Bale\Srikandi\Services\NaskahNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Peringatkan admin kalau scraper terlalu lama tanpa sesi yang berhasil, atau
 * kalau password Srikandi sudah waktunya diganti.
 *
 * Untuk scraper, yang diukur lamanya tanpa keberhasilan, bukan tiap kegagalan:
 * captcha yang gagal lalu pulih sendiri adalah kondisi normal.
 */
class NotifyStalledScraperCommand extends Command
{
    protected $signature = 'srikandi:notify-stalled';

    protected $description = 'Kirim peringatan kalau scraper Srikandi macet atau password-nya perlu diganti';

    public function handle(NaskahNotifier $notifier): int
    {
        foreach (SrikandiClient::query()->active()->get() as $client) {
            $this->periksaScraper($client, $notifier);
            $this->periksaPassword($client, $notifier);
        }

        return self::SUCCESS;
    }

    protected function periksaScraper(SrikandiClient $client, NaskahNotifier $notifier): void
    {
        $sesi = fn () => SrikandiSessionSnapshot::query()->sumber($client->slug);

        $berhasil = $sesi()->where('status', 'success')->latest('finished_at')->first();

        // Client yang belum pernah berhasil dihitung sejak sesi pertamanya.
        $sejak = ($berhasil ?? $sesi()->oldest('finished_at')->first())?->finished_at;

        if ($sejak === null || $sejak->gt(now()->subHours((int) config('srikandi.notify.stalled_after_hours', 12)))) {
            return;
        }

        $gagal = $sesi()->failed()->where('finished_at', '>=', $sejak)->latest('finished_at')->first();

        $this->kirimSekaliSehari($notifier, $client, "macet:{$sejak->timestamp}", new ScraperMacet(
            $client->nama,
            $berhasil?->finished_at,
            $gagal?->finished_at,
            $gagal?->error_code,
        ));
    }

    protected function periksaPassword(SrikandiClient $client, NaskahNotifier $notifier): void
    {
        // shortcut: tanggal ini ikut maju saat nomor/TOTP/kunci Gemini diganti, tambah kolom khusus password kalau itu sering terjadi.
        $disimpan = $client->credentials_rotated_at;

        if ($disimpan === null || $disimpan->gt(now()->subDays((int) config('srikandi.notify.password_reminder_after_days', 70)))) {
            return;
        }

        $this->kirimSekaliSehari(
            $notifier,
            $client,
            "password:{$disimpan->timestamp}",
            new PasswordPerluDiganti($client->nama, $disimpan),
        );
    }

    /**
     * `$kunci` memuat waktu acuan, supaya kejadian baru tidak teredam peringatan lama.
     */
    protected function kirimSekaliSehari(
        NaskahNotifier $notifier,
        SrikandiClient $client,
        string $kunci,
        ScraperMacet|PasswordPerluDiganti $notification,
    ): void {
        $kunci = "srikandi:{$client->getKey()}:{$kunci}";

        if (Cache::has($kunci)) {
            return;
        }

        $terkirim = $notifier->kirimKePenerima($client, $notification);

        if ($terkirim === 0) {
            $this->warn("{$client->slug}: ada peringatan, tetapi notifikasi mati atau tidak ada penerima aktif.");

            return;
        }

        // 23 jam, bukan 24: jadwal per jam akan membuat jam kirim mundur satu jam setiap hari.
        Cache::put($kunci, true, now()->addHours(23));
        $this->info("{$client->slug}: peringatan dikirim ke {$terkirim} penerima.");
    }
}
