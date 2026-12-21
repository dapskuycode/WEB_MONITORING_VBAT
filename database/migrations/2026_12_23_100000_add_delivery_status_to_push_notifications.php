<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits each ALTER on its own: after a failure halfway, a re-run must skip what is already there.
        if (! Schema::hasColumn('push_notifications', 'kind')) {
            Schema::table('push_notifications', function (Blueprint $table) {
                $table->string('kind', 20)->default('promo'); // promo | announcement
            });
        }
        Schema::table('push_notifications', function (Blueprint $table) {
            // Devices, as answered by FCM. Null: not recorded.
            $table->unsignedInteger('success_count')->nullable()->default(null)->change();
            $table->unsignedInteger('failure_count')->nullable()->default(null)->change();
        });
        // Until now nothing was sent and the counts were random numbers.
        DB::table('push_notifications')->update(['success_count' => null, 'failure_count' => null]);
        // Sponsor submissions carried a sending time before anyone approved them.
        DB::table('push_notifications')->where('status', '!=', 'sent')->update(['sent_at' => null]);
        // A broadcast title may have 255 characters.
        Schema::table('lms_notification_dispatches', fn (Blueprint $table) => $table->string('title')->change());
    }

    /** The dispatch title keeps its new length: shortening it could fail on existing rows. */
    public function down(): void
    {
        DB::table('push_notifications')->whereNull('success_count')->update(['success_count' => 0]);
        DB::table('push_notifications')->whereNull('failure_count')->update(['failure_count' => 0]);
        Schema::table('push_notifications', function (Blueprint $table) {
            $table->dropColumn('kind');
            $table->unsignedInteger('success_count')->default(0)->nullable(false)->change();
            $table->unsignedInteger('failure_count')->default(0)->nullable(false)->change();
        });
    }
};
