<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')
                ->constrained()->nullOnDelete();
            $table->index('user_id');
        });

        // Assign any pre-existing targets to the first admin.
        $adminId = DB::table('users')->where('role', 'admin')->orderBy('id')->value('id');
        if ($adminId) {
            DB::table('targets')->whereNull('user_id')->update(['user_id' => $adminId]);
        }
    }

    public function down(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
