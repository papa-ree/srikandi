<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

it('melengkapi kolom pada instalasi lama dan aman dijalankan ulang', function () {
    Schema::dropIfExists('srikandi_clients');
    Schema::dropIfExists('srikandi_session_snapshots');
    Schema::create('srikandi_clients', fn (Blueprint $table) => $table->uuid('id')->primary());
    Schema::create('srikandi_session_snapshots', fn (Blueprint $table) => $table->uuid('id')->primary());

    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000001_update_srikandi_add_missing_columns.php.stub';
    $migration->up();
    $migration->up();

    expect(Schema::hasColumns('srikandi_clients', ['notify_baseline_at', 'notify_pending_count', 'notify_pending_naskah']))->toBeTrue()
        ->and(Schema::hasColumn('srikandi_session_snapshots', 'error_message'))->toBeTrue();
});
