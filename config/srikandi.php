<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku OTP
    |--------------------------------------------------------------------------
    |
    | Srikandi biasanya meminta kode yang berlaku beberapa menit. Nilai ini
    | Decide kapan `srikandi_otp_states` berpindah ke `expired`.
    |
    */

    'otp' => [
        'ttl_minutes' => (int) env('SRIKANDI_OTP_TTL_MINUTES', 5),

        /*
        | Batas percobaan verifikasi. Melampaui angka ini memindahkan `state`
        | ke `expired` — bukan `failed`, karena kegagalan captcha adalah
        | urusan scraper, bukan state yang perlu Bale simpan.
        */
        'max_attempts' => (int) env('SRIKANDI_OTP_MAX_ATTEMPTS', 5),

        /*
        | Panjang kode OTP. 6 digit adalah standar Srikandi; angka lain
        | ditolak karena `buildCode` hanya menghasilkan angka sepanjang ini.
        */
        'code_length' => (int) env('SRIKANDI_OTP_CODE_LENGTH', 6),

        /*
        | Alasan default saat scraper meminta OTP.
        */
        'default_purpose' => env('SRIKANDI_DEFAULT_PURPOSE', 'otp'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Naskah dinas
    |--------------------------------------------------------------------------
    |
    | `tahun` diambil dari `tanggal`, bukan dari nomor naskah. Nilai fallback
    | dipakai saat tanggal tidak terbaca — TIDAK boleh `null` karena kolom
    | ini bagian dari unique key dan NULL menggagalkan dedup di MySQL.
    |
    */

    'naskah' => [
        'unknown_year' => 0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifikasi naskah baru
    |--------------------------------------------------------------------------
    |
    | Notifikasi diagregasi PER SIKLUS: `naskah-dinas` menambah
    | `notify_pending_count`, dan `heartbeat` (akhir siklus) mengirim SATU pesan
    | lalu me-reset counter. Jadi satu harvest yang dipecah menjadi beberapa POST
    | tetap menghasilkan satu notifikasi.
    |
    | Harvest pertama per `sumber` menyisipkan SEMUA naskah yang sudah ada.
    | Jendela redam ini mencegah badai pesan pada detik-detik itu: flush siklus
    | pertama dilewati selama `baseline_grace_minutes` setelah baseline dicatat
    | (counter tetap di-reset, jadi angkanya tidak bocor ke siklus berikutnya).
    |
    | Nilainya harus lebih besar dari durasi SATU harvest pertama (supaya flush
    | di akhir harvest pertama ikut teredam), tapi cukup kecil supaya siklus
    | berikutnya yang benar-benar baru tetap terkirim. Siklus scraper berkala,
    | jadi 15 menit aman.
    |
    */

    'notify' => [
        'baseline_grace_minutes' => (int) env('SRIKANDI_NOTIFY_BASELINE_GRACE_MINUTES', 15),

        // Jeda terpanjang yang pulih sendiri umumnya di bawah 12 jam, jadi nilai lebih kecil sering salah alarm.
        'stalled_after_hours' => (int) env('SRIKANDI_NOTIFY_STALLED_AFTER_HOURS', 12),

        // Dihitung sejak kredensial terakhir disimpan. Srikandi pernah menolak password sebelum 90 hari.
        'password_reminder_after_days' => (int) env('SRIKANDI_NOTIFY_PASSWORD_REMINDER_AFTER_DAYS', 70),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retensi snapshot sesi scraper
    |--------------------------------------------------------------------------
    |
    | `srikandi_session_snapshots` tumbuh sekitar satu-dua baris per client per
    | hari dan TIDAK pernah dipakai untuk membaca ulang naskah -- isinya murni
    | diagnostik ("panen siklus ini kenapa kosong"). Jadi baris yang lebih tua
    | dari `retention_days` dihapus berkala oleh
    | `php artisan srikandi:prune-session-snapshots`.
    |
    | 90 hari cukup untuk melihat pola musiman (mis. panen macet tiap awal
    | bulan) tanpa menyimpan tabel yang tumbuh selamanya.
    |
    */

    'snapshot' => [
        'retention_days' => (int) env('SRIKANDI_SNAPSHOT_RETENTION_DAYS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Blind index untuk kolom terenkripsi
    |--------------------------------------------------------------------------
    |
    | Dipakai `Bale\Srikandi\Support\BlindIndex` untuk menghitung `phone_index`
    | (nomor akun) dan `value_index` (`srikandi_notify_recipients`, nomor
    | penerima notifikasi naskah baru), supaya nomor yang terenkripsi tetap
    | bisa dicari tanpa didekripsi.
    |
    | 🔴 WAJIB DIISI, DAN TIDAK BOLEH SAMA DENGAN `APP_KEY`.
    |
    | Nilai ini adalah kunci HMAC-SHA256, bukan kunci enkripsi. Kalau sama dengan
    | `APP_KEY`, siapa pun yang punya kunci enkripsi (mis. dari `.env` yang bocor)
    | bisa menghitung index sekaligus mencoba mendekripsi kolom -- dua mekanisme
    | yang melindungi data runtun jadi satu. Tidak ada fallback ke `APP_KEY`
    | sengaja: lebih baik error eksplisit daripada diam-diam memakai kunci sama.
    |
    | Mengganti nilai ini membuat seluruh `*_index` lama tidak berguna lagi.
    | Field yang terenkripsi tetap bisa dibaca, tapi pencarian by-nomor mati
    | sampai semua client disimpan ulang.
    |
    */

    'index_key' => env('SRIKANDI_INDEX_KEY'),

];
