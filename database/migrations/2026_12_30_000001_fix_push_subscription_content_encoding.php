<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('webpush.table_name', 'push_subscriptions');

        // Existing subscriptions were stored with the legacy aesgcm default even
        // though modern browsers (Android Chrome) negotiate aes128gcm. That causes
        // payload decryption to fail and the push event to be dropped. aes128gcm is
        // the current standard and the channel's own fallback.
        DB::table($table)
            ->where('content_encoding', 'aesgcm')
            ->update(['content_encoding' => 'aes128gcm']);
    }

    public function down(): void
    {
        // Irreversible data fix.
    }
};
