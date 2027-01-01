<?php

namespace App\Services\Scanner\Support;

use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\Process;

/**
 * Thin wrapper over Symfony Process that enforces a hard timeout on every
 * external scanner call (production rule 10) and never interpolates input
 * into a shell string — arguments are always passed as an array.
 */
final class ProcessRunner
{
    public function __construct(
        private readonly int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        return new self((int) config('negahban.process_timeout', 900));
    }

    /**
     * @param  string[]  $command
     * @return array{exit:int, stdout:string, stderr:string, timedOut:bool}
     */
    public function run(array $command, ?string $cwd = null, ?int $timeout = null): array
    {
        $process = new Process($command, $cwd, null, null, $timeout ?? $this->timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return [
                'exit'     => 124,
                'stdout'   => $process->getOutput(),
                'stderr'   => 'Process exceeded the '.($timeout ?? $this->timeout).'s timeout and was killed.',
                'timedOut' => true,
            ];
        } catch (ProcessSignaledException $e) {
            // The process was terminated by a signal — almost always because
            // the worker itself was restarted (e.g. during a deploy) mid-scan.
            // Treat it as an incomplete run, not a module failure.
            return [
                'exit'     => 143,
                'stdout'   => $process->getOutput(),
                'stderr'   => 'Process was interrupted (signal '.$e->getSignal().'); likely a worker restart. Re-run the scan.',
                'timedOut' => true,
            ];
        } catch (ProcessRuntimeException $e) {
            return [
                'exit'     => 1,
                'stdout'   => $process->getOutput(),
                'stderr'   => $e->getMessage(),
                'timedOut' => false,
            ];
        }

        return [
            'exit'     => $process->getExitCode() ?? 1,
            'stdout'   => $process->getOutput(),
            'stderr'   => $process->getErrorOutput(),
            'timedOut' => false,
        ];
    }

    /** Is the binary actually present on this host? */
    public function binaryExists(string $binary): bool
    {
        // Absolute path — test directly.
        if (str_contains($binary, '/')) {
            return is_executable($binary);
        }

        $which = new Process(['which', $binary]);
        $which->run();

        return $which->isSuccessful();
    }
}
