<?php

namespace App\Services\Scanner\Support;

/**
 * Immutable transport object a module emits for each issue it finds.
 * ScannerManager persists these into the findings table.
 */
final class FindingData
{
    public function __construct(
        public readonly string $module,
        public readonly Severity $severity,
        public readonly string $title,
        public readonly ?string $description = null,
        public readonly ?string $evidence = null,
        public readonly ?string $remediation = null,
        public readonly ?string $location = null,
        public readonly ?string $reference = null,
    ) {}

    /**
     * Stable identity for a finding across scans: same module + title +
     * location => same fingerprint, so we can tell new from recurring.
     */
    public function fingerprint(): string
    {
        return hash('sha256', implode('|', [
            $this->module,
            $this->title,
            $this->location ?? '',
        ]));
    }

    public function toRow(): array
    {
        return [
            'module'      => $this->module,
            'severity'    => $this->severity->value,
            'title'       => mb_substr($this->title, 0, 255),
            'description' => $this->description,
            'evidence'    => $this->evidence ? mb_substr($this->evidence, 0, 8000) : null,
            'remediation' => $this->remediation,
            'location'    => $this->location ? mb_substr($this->location, 0, 255) : null,
            'reference'   => $this->reference ? mb_substr($this->reference, 0, 255) : null,
            'fingerprint' => $this->fingerprint(),
        ];
    }
}
