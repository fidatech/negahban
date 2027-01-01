<?php

namespace App\Services\Grading;

use App\Services\Scanner\Support\Severity;

/**
 * Turns a set of severity counts into a 0-100 score and a letter grade.
 *
 * Score starts at 100 and loses the configured weight for each finding, with
 * diminishing returns so that one critical doesn't look identical to ten.
 * The curve: penalty = weight * sqrt(count). Clamped to [0,100].
 */
class GradeCalculator
{
    /**
     * @param  array<string,int>  $severityCounts  e.g. ['critical'=>1,'high'=>3,...]
     * @return array{score:int, grade:string}
     */
    public function evaluate(array $severityCounts): array
    {
        $weights = config('negahban.severity_weights');
        $penalty = 0.0;

        foreach ($weights as $sev => $weight) {
            $count = (int) ($severityCounts[$sev] ?? 0);
            if ($count > 0 && $weight > 0) {
                $penalty += $weight * sqrt($count);
            }
        }

        $score = (int) round(max(0, min(100, 100 - $penalty)));

        return ['score' => $score, 'grade' => $this->grade($score)];
    }

    public function grade(int $score): string
    {
        foreach (config('negahban.grade_thresholds') as $grade => $min) {
            if ($score >= $min) {
                return $grade;
            }
        }

        return 'F';
    }

    /** Tally a flat list of FindingData/arrays into severity counts. */
    public static function tally(array $findings): array
    {
        $counts = array_fill_keys(array_column(Severity::cases(), 'value'), 0);

        foreach ($findings as $f) {
            $sev = is_array($f) ? ($f['severity'] ?? 'info') : $f->severity->value;
            $counts[$sev] = ($counts[$sev] ?? 0) + 1;
        }

        return $counts;
    }
}
