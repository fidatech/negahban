<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_id')->constrained()->cascadeOnDelete();

            $table->string('module');                    // slug that produced it
            $table->string('severity');                  // critical|high|medium|low|info
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('evidence')->nullable();        // the concrete proof
            $table->text('remediation')->nullable();
            $table->string('location')->nullable();      // URL / path / file:line
            $table->string('reference')->nullable();     // CWE / OWASP / CVE / doc link

            // Stable hash (module+title+location) used to track a finding
            // across scans and compute "new vs. recurring".
            $table->string('fingerprint', 64)->index();

            $table->timestamps();

            $table->index(['target_id', 'severity']);
            $table->index(['scan_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};
