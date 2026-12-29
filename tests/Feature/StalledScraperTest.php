<?php

use Bale\Srikandi\Models\SrikandiClient;
use Bale\Srikandi\Models\SrikandiNotifyRecipient;
use Bale\Srikandi\Models\SrikandiSessionSnapshot;
use Bale\Srikandi\Notifications\PasswordPerluDiganti;
use Bale\Srikandi\Notifications\ScraperMacet;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\RefreshTestDatabaseSafely;

require_once __DIR__.'/../helpers.php';

uses(RefreshTestDatabaseSafely::class)->beforeEach(function () {
    srikandiSetup()->call($this);

    $this->travelTo(now()->startOfSecond());

    $this->client = SrikandiClient::query()->where('slug', 'default')->firstOrFail();
    $this->client->forceFill(['notify_enabled' => true, 'notify_via' => 'whatsapp'])->save();

    $penerima = (new SrikandiNotifyRecipient)->forceFill([
        'client_id' => $this->client->getKey(),
        'type' => SrikandiNotifyRecipient::TYPE_PHONE,
        'is_active' => true,
    ]);
    $penerima->setValue('628000000001')->save();

    $this->sesi = fn (string $status, int $menitLalu) => SrikandiSessionSnapshot::query()->create([
        'sumber' => 'default',
        'started_at' => now()->subMinutes($menitLalu + 5),
        'finished_at' => now()->subMinutes($menitLalu),
        'status' => $status,
        'error_code' => $status === 'failed' ? 'auth_check:CAPTCHA_FATAL' : null,
        'snapshots' => [],
    ]);
});

it('diam selama sesi berhasil terakhir belum 12 jam walau setelahnya gagal terus', function () {
    Notification::fake();
    ($this->sesi)('success', 12 * 60 - 1);
    ($this->sesi)('failed', 5);

    $this->artisan('srikandi:notify-stalled')->assertSuccessful();

    Notification::assertNothingSent();
});

it('memperingatkan setelah 12 jam tanpa sesi berhasil, paling sering sekali sehari', function () {
    Notification::fake();
    ($this->sesi)('success', 12 * 60 + 1);
    ($this->sesi)('failed', 5);

    $this->artisan('srikandi:notify-stalled');
    $this->travel(1)->hours();
    $this->artisan('srikandi:notify-stalled');

    Notification::assertSentOnDemandTimes(ScraperMacet::class, 1);

    $this->travel(24)->hours();
    $this->artisan('srikandi:notify-stalled');

    Notification::assertSentOnDemandTimes(ScraperMacet::class, 2);
});

it('memperingatkan lagi untuk kemacetan baru setelah scraper sempat pulih', function () {
    Notification::fake();
    ($this->sesi)('success', 13 * 60);
    $this->artisan('srikandi:notify-stalled');

    ($this->sesi)('success', 0);
    $this->travel(13)->hours();
    $this->artisan('srikandi:notify-stalled');

    Notification::assertSentOnDemandTimes(ScraperMacet::class, 2);
});

it('memperingatkan client yang belum pernah berhasil', function () {
    Notification::fake();
    ($this->sesi)('failed', 13 * 60);
    ($this->sesi)('failed', 5);

    $this->artisan('srikandi:notify-stalled');

    Notification::assertSentOnDemandTimes(ScraperMacet::class, 1);
});

it('tidak mengirim kalau client nonaktif, notifikasi mati, atau belum ada sesi', function (array $ubah, bool $adaSesi) {
    Notification::fake();
    $this->client->forceFill($ubah)->save();

    if ($adaSesi) {
        ($this->sesi)('success', 13 * 60);
    }

    $this->artisan('srikandi:notify-stalled')->assertSuccessful();

    Notification::assertNothingSent();
})->with([
    'client nonaktif' => [['is_active' => false], true],
    'notifikasi mati' => [['notify_enabled' => false], true],
    'belum ada sesi' => [[], false],
]);

it('mengirim pesan sungguhan lewat Wara dengan waktu dan kode error', function () {
    config()->set('queue.default', 'sync');
    seedSendableDevice(purpose: null);
    config()->set('wara.default_device_id', '628000000001@s.whatsapp.net');
    ($this->sesi)('success', 13 * 60);
    ($this->sesi)('failed', 5);

    $this->artisan('srikandi:notify-stalled');

    Http::assertSent(fn ($request) => str_contains($request->body(), 'CAPTCHA_FATAL')
        && str_contains($request->body(), 'WIB'));
});

it('mengingatkan ganti password sejak hari ke-70, sekali sehari, sampai password baru disimpan', function () {
    Notification::fake();
    $this->client->setCredentials(['password' => 'lama'])->save();

    $this->travel(69)->days();
    $this->artisan('srikandi:notify-stalled');
    Notification::assertNothingSent();

    $this->travel(1)->days();
    $this->artisan('srikandi:notify-stalled');
    $this->travel(1)->hours();
    $this->artisan('srikandi:notify-stalled');
    Notification::assertSentOnDemandTimes(PasswordPerluDiganti::class, 1);

    $this->travel(23)->hours();
    $this->artisan('srikandi:notify-stalled');
    Notification::assertSentOnDemandTimes(PasswordPerluDiganti::class, 2);

    SrikandiClient::query()->find($this->client->getKey())->setCredentials(['password' => 'baru'])->save();
    $this->travel(2)->days();
    $this->artisan('srikandi:notify-stalled');
    Notification::assertSentOnDemandTimes(PasswordPerluDiganti::class, 2);
});

it('isi pengingat password memuat tanggal dan umur kredensial', function () {
    $pesan = (new PasswordPerluDiganti('Client Default', now()->subDays(70)))->toWara();

    expect($pesan)->toContain('70 hari lalu')
        ->toContain(now()->subDays(70)->setTimezone('Asia/Jakarta')->format('d-m-Y'));
});

it('terjadwal setiap jam', function () {
    $jadwal = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'srikandi:notify-stalled'));

    expect($jadwal?->expression)->toBe('0 * * * *');
});
