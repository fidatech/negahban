<?php

namespace App\Services\Scanner\Support;

use App\Models\Scan;
use App\Models\Target;

/**
 * Everything a module needs to do its work, plus a shared scratch dir for
 * the whole scan (cloned repos, tool output files) cleaned up at the end.
 */
final class ScanContext
{
    public function __construct(
        public readonly Target $target,
        public readonly Scan $scan,
        public readonly string $workdir,
    ) {}

    public function url(): string
    {
        return rtrim($this->target->url, '/');
    }

    public function host(): string
    {
        return $this->target->host();
    }

    /** A per-module subdirectory inside the scan scratch space. */
    public function moduleDir(string $slug): string
    {
        $dir = $this->workdir.'/'.$slug;
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }
}
