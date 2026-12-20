<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Servers seeded before original_price existed never got it, because the seeder skips existing packages. */
    public function up(): void
    {
        foreach (['android' => [800000, 1500000], 'iphone' => [2000000, 3500000], 'bundling' => [2500000, 5000000]] as $code => [$price, $original]) {
            // Only packages still at the default price: a price set by an admin needs its own original price.
            DB::table('payment_packages')->where('code', $code)->where('price', $price)->whereNull('original_price')
                ->update(['original_price' => $original, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Data only: filled values cannot be told apart from values typed by an admin.
    }
};
