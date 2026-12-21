<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When a rule was switched off: free access ended then, whatever is edited later. Guarded so that a re-run works. */
    public function up(): void
    {
        if (! Schema::hasColumn('access_rules', 'deactivated_at')) {
            Schema::table('access_rules', function (Blueprint $table) {
                $table->dateTime('deactivated_at')->nullable();
            });
        }
        // Rules switched off before: their last change is the best record of that moment.
        DB::table('access_rules')->where('is_active', false)->whereNotNull('activated_at')->whereNull('deactivated_at')
            ->update(['deactivated_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('access_rules', fn (Blueprint $table) => $table->dropColumn('deactivated_at'));
    }
};
