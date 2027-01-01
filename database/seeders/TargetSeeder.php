<?php

namespace Database\Seeders;

use App\Models\Target;
use Illuminate\Database\Seeder;

/**
 * Example only. You chose to add your own domains, so this ships disabled
 * (not called from DatabaseSeeder). Fill it in and call it, or just use the
 * "Add target" button in the dashboard.
 *
 * NOTE: authorized_at is intentionally null here — intrusive modules (nuclei,
 * ZAP) will NOT run until you mark the target authorized, and production
 * targets additionally need an active module explicitly enabled.
 */
class TargetSeeder extends Seeder
{
    public function run(): void
    {
        $examples = [
            // [name, url, environment, repo_url, repo_ref]
            // ['Fida website', 'https://fida.af', 'production', 'git@github.com:fidatech/fida-website.git', 'main'],
            // ['Realist ERP (demo)', 'https://demo.realisterp.com', 'staging', 'git@github.com:fidatech/realist-erp.git', 'main'],
        ];

        foreach ($examples as [$name, $url, $env, $repo, $ref]) {
            Target::updateOrCreate(
                ['url' => $url],
                [
                    'name'            => $name,
                    'environment'     => $env,
                    'repo_url'        => $repo,
                    'repo_ref'        => $ref,
                    'enabled_modules' => null, // null = all non-intrusive modules
                    'is_active'       => true,
                ],
            );
        }
    }
}
