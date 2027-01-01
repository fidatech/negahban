<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            // off | daily | weekly
            $table->string('scan_frequency', 10)->default('off')->after('is_active');
            $table->timestamp('last_auto_scan_at')->nullable()->after('scan_frequency');
        });
    }

    public function down(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->dropColumn(['scan_frequency', 'last_auto_scan_at']);
        });
    }
};
