<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Standardize legacy user roles to consistent English enum:
        // student | technician | instructor | sponsor | super_admin
        DB::table('users')->where('role', 'owner')->update(['role' => 'super_admin']);
        DB::table('users')->where('role', 'siswa')->update(['role' => 'student']);
        DB::table('users')->where('role', 'teknisi')->update(['role' => 'technician']);

        Schema::table('info_contents', function (Blueprint $table) {
            if (! Schema::hasColumn('info_contents', 'category')) {
                $table->string('category', 60)->default('Pengumuman')->after('title');
            }
            if (! Schema::hasColumn('info_contents', 'cta_label')) {
                $table->string('cta_label', 80)->nullable()->after('whatsapp_number');
            }
            if (! Schema::hasColumn('info_contents', 'external_url')) {
                $table->string('external_url', 500)->nullable()->after('cta_label');
            }
            if (! Schema::hasColumn('info_contents', 'image_url')) {
                $table->string('image_url', 500)->nullable()->after('external_url');
            }
            if (! Schema::hasColumn('info_contents', 'is_featured_popup')) {
                $table->boolean('is_featured_popup')->default(false)->after('image_url');
            }
            if (! Schema::hasColumn('info_contents', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('is_featured_popup')
                    ->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('info_contents', function (Blueprint $table) {
            if (Schema::hasColumn('info_contents', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
            $drop = array_values(array_filter(
                ['category', 'cta_label', 'external_url', 'image_url', 'is_featured_popup'],
                fn (string $col) => Schema::hasColumn('info_contents', $col)
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
