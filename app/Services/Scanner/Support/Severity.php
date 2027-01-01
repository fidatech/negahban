<?php

namespace App\Services\Scanner\Support;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function weight(): int
    {
        return (int) config("negahban.severity_weights.{$this->value}", 0);
    }

    /** Map a free-form label from an external tool onto our scale. */
    public static function fromLabel(?string $label): self
    {
        return match (strtolower(trim((string) $label))) {
            'critical', 'crit'              => self::Critical,
            'high'                          => self::High,
            'medium', 'moderate', 'warning' => self::Medium,
            'low'                           => self::Low,
            default                         => self::Info,
        };
    }
}
