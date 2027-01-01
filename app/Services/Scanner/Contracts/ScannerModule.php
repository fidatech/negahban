<?php

namespace App\Services\Scanner\Contracts;

use App\Services\Scanner\Support\ScanContext;

interface ScannerModule
{
    /** Stable slug, must match the key in config('negahban.modules'). */
    public function slug(): string;

    /**
     * Whether this module can run given the context. Lets a module bow out
     * cleanly (e.g. code modules with no repo_url, ZAP when disabled) instead
     * of erroring. Returning false records the module as "skipped".
     */
    public function supports(ScanContext $context): bool;

    /**
     * Run the module and return a list of FindingData.
     *
     * @return \App\Services\Scanner\Support\FindingData[]
     */
    public function run(ScanContext $context): array;
}
