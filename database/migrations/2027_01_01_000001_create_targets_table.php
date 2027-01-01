<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url');                       // https://app.example.com
            $table->string('environment')->default('production'); // production | staging
            $table->string('repo_url')->nullable();      // git@github.com:fidatech/x.git
            $table->string('repo_ref')->default('main');

            // Active/aggressive scanning is only permitted once the operator
            // attests ownership by setting authorized_at (rule 3 — authz).
            $table->timestamp('authorized_at')->nullable();
            $table->string('authorized_by')->nullable();

            // Which module slugs to run for this target.
            $table->json('enabled_modules')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('targets');
    }
};
