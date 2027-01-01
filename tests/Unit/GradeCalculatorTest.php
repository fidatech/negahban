<?php

namespace Tests\Unit;

use App\Services\Grading\GradeCalculator;
use Tests\TestCase;

class GradeCalculatorTest extends TestCase
{
    private GradeCalculator $grader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->grader = new GradeCalculator;
    }

    public function test_clean_site_scores_100_grade_a(): void
    {
        $r = $this->grader->evaluate(['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0]);

        $this->assertSame(100, $r['score']);
        $this->assertSame('A', $r['grade']);
    }

    public function test_a_single_critical_fails_the_site(): void
    {
        $r = $this->grader->evaluate(['critical' => 1]);

        // 100 - 40*sqrt(1) = 60 => grade C, but a critical should never be an A.
        $this->assertLessThan(90, $r['score']);
        $this->assertNotSame('A', $r['grade']);
    }

    public function test_diminishing_returns_on_repeated_findings(): void
    {
        $one = $this->grader->evaluate(['low' => 1])['score'];
        $ten = $this->grader->evaluate(['low' => 10])['score'];

        // Ten lows hurt more than one, but not ten times as much (sqrt curve).
        $this->assertGreaterThan($ten, $one);
        $this->assertGreaterThan(100 - 10 * 3, $ten);
    }

    public function test_info_findings_do_not_affect_score(): void
    {
        $r = $this->grader->evaluate(['info' => 25]);

        $this->assertSame(100, $r['score']);
    }
}
