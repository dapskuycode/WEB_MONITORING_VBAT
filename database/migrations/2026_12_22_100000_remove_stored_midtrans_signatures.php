<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Buyers can read midtrans_response, and a stored signature lets its reader sign a forged notification.
     * Filtering happens in PHP so that MySQL and SQLite behave the same; running it twice changes nothing.
     */
    public function up(): void
    {
        foreach (['payment_transactions' => 'midtrans_response', 'webhook_logs' => 'payload'] as $table => $column) {
            DB::table($table)->select('id', $column)->whereNotNull($column)->chunkById(500, function ($rows) use ($table, $column) {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->{$column}, true);
                    if (is_array($data) && array_key_exists('signature_key', $data)) {
                        unset($data['signature_key']);
                        DB::table($table)->where('id', $row->id)->update([$column => json_encode($data, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
        }
    }

    /** The removed signatures cannot be restored, and nothing reads them. */
    public function down(): void {}
};
