<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('device_brands')) {
            Schema::create('device_brands', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 120)->unique();
                $table->string('logo_url', 500)->nullable();
                $table->boolean('is_popular')->default(false);
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('device_models')) {
            Schema::create('device_models', function (Blueprint $table) {
                $table->id();
                $table->foreignId('device_brand_id')->constrained('device_brands')->cascadeOnDelete();
                $table->string('series_name', 100);
                $table->string('model_name', 160);
                $table->boolean('has_course')->default(false);
                $table->boolean('has_sparepart')->default(false);
                $table->boolean('is_latest')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('help_faqs')) {
            Schema::create('help_faqs', function (Blueprint $table) {
                $table->id();
                $table->string('category', 60)->default('Umum');
                $table->string('question', 300);
                $table->text('answer');
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('help_faqs');
        Schema::dropIfExists('device_models');
        Schema::dropIfExists('device_brands');
    }
};
