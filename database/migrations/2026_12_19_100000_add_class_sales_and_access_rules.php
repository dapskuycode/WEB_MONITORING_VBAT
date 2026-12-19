<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_packages', function (Blueprint $table) {
            $table->decimal('original_price', 12, 2)->nullable();
            $table->unsignedInteger('access_days')->nullable();
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->json('package_snapshot')->nullable();
        });

        Schema::table('entitlements', function (Blueprint $table) {
            $table->string('note', 500)->nullable();
        });

        Schema::create('access_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('audience', 30);
            $table->date('audience_date')->nullable();
            $table->json('course_types')->nullable();
            $table->string('benefit', 20);
            $table->unsignedInteger('benefit_value')->nullable();
            $table->string('period_mode', 20);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->string('duration_from', 20)->default('registration');
            $table->boolean('offer_renewal')->default(true);
            $table->boolean('is_active')->default(false);
            $table->dateTime('activated_at')->nullable();
            $table->timestamps();
            $table->index('is_active');
        });

        Schema::create('access_rule_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_rule_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->dateTime('created_at');
            $table->unique(['access_rule_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_rule_emails');
        Schema::dropIfExists('access_rules');
        Schema::table('entitlements', fn (Blueprint $table) => $table->dropColumn('note'));
        Schema::table('payment_transactions', fn (Blueprint $table) => $table->dropColumn('package_snapshot'));
        Schema::table('payment_packages', fn (Blueprint $table) => $table->dropColumn(['original_price', 'access_days']));
    }
};
