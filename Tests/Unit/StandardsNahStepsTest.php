<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Standards\NahSteps;
use Inventory\Standards\NoteIssue;

/**
 * Hermetic: which steps the scanner is told a site has a NAh issue on.
 */
final class StandardsNahStepsTest extends Unit
{
    private function issue(int $id, string $title, string $status = 'nah'): NoteIssue
    {
        return new NoteIssue($id, $title, $status, ucfirst($status));
    }

    public function testANahIssueNamedForTheSiteGivesItsStep(): void
    {
        $this->assertSame(
            [['step' => 'deploy_script', 'issue_id' => 12]],
            NahSteps::of('mg', [$this->issue(12, 'deploy_script.mg')]),
        );
    }

    public function testAnyOtherStatusGivesNothing(): void
    {
        $issues = [
            $this->issue(12, 'deploy_script.mg', 'open'),
            $this->issue(13, 'has_tests.mg', 'done'),
            $this->issue(14, 'has_readme.mg', 'in_progress'),
        ];

        $this->assertSame([], NahSteps::of('mg', $issues));
    }

    public function testAnIssueNamedForAnotherSiteGivesNothing(): void
    {
        $this->assertSame([], NahSteps::of('mg', [$this->issue(12, 'deploy_script.example-games')]));
    }

    public function testATitleThatIsNotASiteNoteGivesNothing(): void
    {
        $issues = [
            $this->issue(12, 'Deploy script v2.0 for mg'),
            $this->issue(13, 'deploy_script.mg and more'),
        ];

        $this->assertSame([], NahSteps::of('mg', $issues));
    }

    public function testAStepIsListedOnceWithItsFirstIssue(): void
    {
        $issues = [
            $this->issue(12, 'deploy_script.mg'),
            $this->issue(15, 'has_tests.mg'),
            $this->issue(19, 'deploy_script.mg'),
        ];

        $this->assertSame(
            [['step' => 'deploy_script', 'issue_id' => 12], ['step' => 'has_tests', 'issue_id' => 15]],
            NahSteps::of('mg', $issues),
        );
    }
}
