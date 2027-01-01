<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('queued'); // queued|running|completed|failed
            $table->boolean('intrusive')->default(false); // did this run active modules?

            // Per-module execution log: slug => {status, duration_ms, error}
            $table->json('module_runs')->nullable();

            // Cached roll-up so the dashboard never recomputes on read.
            $table->unsignedInteger('score')->nullable();   // 0-100
            $table->string('grade', 1)->nullable();          // A-F
            $table->json('severity_counts')->nullable();     // {critical:n,...}

            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'created_at']);
            $table->index(['status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scans');
    }
};
