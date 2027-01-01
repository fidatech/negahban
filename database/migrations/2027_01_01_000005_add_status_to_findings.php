<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            // open | resolved | ignored | false_positive
            $table->string('status', 20)->default('open')->after('fingerprint')->index();
            $table->string('status_note')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->dropColumn(['status', 'status_note']);
        });
    }
};
