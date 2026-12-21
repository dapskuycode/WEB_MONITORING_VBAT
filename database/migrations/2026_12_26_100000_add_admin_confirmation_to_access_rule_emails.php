<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An admin who recognises the account on an alumni address confirms it for that one account. This is not proof of the
     * mailbox, so it lives here and never in users.email_verified_at. Guarded so that a re-run after a partial failure works.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('access_rule_emails', 'confirmed_user_id')) {
            Schema::table('access_rule_emails', function (Blueprint $table) {
                $table->foreignId('confirmed_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('confirmed_at')->nullable();
            });
        }
        if (! Schema::hasColumn('access_rule_emails', 'google_conflict_at')) {
            // The owner of the address tried Google while an unproven account held it: a person must decide.
            Schema::table('access_rule_emails', fn (Blueprint $table) => $table->dateTime('google_conflict_at')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('access_rule_emails', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_user_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['confirmed_at', 'google_conflict_at']);
        });
    }
};
