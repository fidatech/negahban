<?php

namespace App\Services\Scanner;

use App\Models\Scan;
use App\Models\Target;
use App\Services\Grading\GradeCalculator;
use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\ScanContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrates a full scan: resolves the authorized module set, runs each in
 * isolation (one module failing never aborts the scan), persists findings,
 * and rolls up the score/grade. All heavy work is expected to run inside a
 * queued job (rule 28).
 */
class ScannerManager
{
    public function __construct(private readonly GradeCalculator $grader) {}

    public function scan(Target $target): Scan
    {
        $scan = $target->scans()->create([
            'status'     => 'running',
            'intrusive'  => $target->canRunIntrusive(),
            'started_at' => now(),
            'module_runs'=> [],
        ]);

        $workdir = rtrim(config('negahban.workspace'), '/').'/scan-'.$scan->id.'-'.Str::random(6);
        if (! is_dir($workdir)) {
            mkdir($workdir, 0750, true);
        }

        $context = new ScanContext($target, $scan, $workdir);
        $allFindings = [];
        $moduleRuns = [];

        foreach ($target->resolvedModules() as $slug) {
            $module = $this->resolve($slug);
            if (! $module) {
                continue;
            }

            $start = microtime(true);
            try {
                if (! $module->supports($context)) {
                    $moduleRuns[$slug] = ['status' => 'skipped', 'duration_ms' => 0];

                    continue;
                }

                $findings = $module->run($context);
                foreach ($findings as $f) {
                    $allFindings[] = $f;
                }

                $moduleRuns[$slug] = [
                    'status'      => 'ok',
                    'findings'    => count($findings),
                    'duration_ms' => (int) round((microtime(true) - $start) * 1000),
                ];
            } catch (Throwable $e) {
                // A broken module must never sink the whole scan (rule 11 spirit).
                Log::warning('negahban.module_failed', [
                    'scan_id' => $scan->id, 'module' => $slug, 'error' => $e->getMessage(),
                ]);
                $moduleRuns[$slug] = [
                    'status'      => 'error',
                    'error'       => mb_substr($e->getMessage(), 0, 500),
                    'duration_ms' => (int) round((microtime(true) - $start) * 1000),
                ];
            }
        }

        $this->persist($scan, $allFindings);

        $counts = GradeCalculator::tally($allFindings);
        $graded = $this->grader->evaluate($counts);

        $scan->update([
            'status'          => 'completed',
            'module_runs'     => $moduleRuns,
            'severity_counts' => $counts,
            'score'           => $graded['score'],
            'grade'           => $graded['grade'],
            'finished_at'     => now(),
        ]);

        $this->cleanup($workdir);

        Log::info('negahban.scan_completed', [
            'scan_id' => $scan->id, 'target' => $target->host(),
            'grade' => $graded['grade'], 'score' => $graded['score'],
            'findings' => count($allFindings),
        ]);

        return $scan->refresh();
    }

    private function resolve(string $slug): ?ScannerModule
    {
        $class = config("negahban.modules.$slug.class");
        if (! $class || ! class_exists($class)) {
            return null;
        }

        // Container resolves constructor deps (ProcessRunner, GradeCalculator).
        return app($class);
    }

    private function persist(Scan $scan, array $findings): void
    {
        if (! $findings) {
            return;
        }

        $now = now();
        $rows = array_map(function ($f) use ($scan, $now) {
            return array_merge($f->toRow(), [
                'scan_id'    => $scan->id,
                'target_id'  => $scan->target_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }, $findings);

        // Chunked insert keeps memory flat on large scans (rule 19 spirit).
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('findings')->insert($chunk);
        }
    }

    private function cleanup(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
