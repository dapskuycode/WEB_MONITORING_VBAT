<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'avatar_url')) {
                $table->string('avatar_url', 500)->nullable()->after('youtube');
            }
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable()->after('avatar_url');
            }
            if (! Schema::hasColumn('users', 'anonymized_at')) {
                $table->timestamp('anonymized_at')->nullable()->after('notification_preferences');
            }
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasTable('alumni_shops')) {
            Schema::create('alumni_shops', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('shop_name', 160);
                $table->string('address', 500);
                $table->string('city_name', 120)->nullable();
                $table->foreignId('province_id')->nullable()->constrained('provinces')->nullOnDelete();
                $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
                $table->string('whatsapp_number', 30)->nullable();
                $table->json('specialties')->nullable();
                $table->boolean('is_public_opt_in')->default(false);
                $table->string('verification_status', 20)->default('pending'); // pending|approved|rejected
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('official_store_products')) {
            Schema::create('official_store_products', function (Blueprint $table) {
                $table->id();
                $table->string('name', 200);
                $table->string('slug', 220)->unique();
                $table->string('category', 60)->default('E-book'); // E-book | Kaos & Apparel | Merchandise
                $table->decimal('price', 12, 2);
                $table->string('badge', 40)->default('Resmi');
                $table->text('description')->nullable();
                $table->string('image_url', 500)->nullable();
                $table->string('fulfillment_type', 30)->default('in_app_ebook'); // in_app_ebook | marketplace
                $table->string('marketplace_url', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('official_store_products');
        Schema::dropIfExists('alumni_shops');

        Schema::table('users', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['avatar_url', 'notification_preferences', 'anonymized_at', 'deleted_at'],
                fn (string $col) => Schema::hasColumn('users', $col)
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
