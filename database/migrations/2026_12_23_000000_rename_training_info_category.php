<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('info_contents')->where('category', 'Pelatihan')->update(['category' => 'Upgrade Kelas Offline']);
    }

    // No down(): renamed rows cannot be told apart from posts written under the new name.
};
