<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Standards\FollowUp;
use Inventory\Standards\NoteIssue;

/**
 * Hermetic: which issues in a site's project wait for the session that
 * reaches the end of its steps.
 */
final class StandardsFollowUpTest extends Unit
{
    private function issue(int $id, string $title, string $status = 'open'): NoteIssue
    {
        return new NoteIssue($id, $title, $status, ucfirst($status));
    }

    public function testATitleThatStartsWithThePhraseIsOne(): void
    {
        $this->assertTrue(FollowUp::titled('Once you finish /next-mg-step look at this'));
        $this->assertTrue(FollowUp::titled('Once you finish /next-mg-step look at this: the made-up thing'));
        $this->assertTrue(FollowUp::titled('Once you finish /next-mg-step look at thisandmore'));
    }

    public function testCaseAndLeadingSpacesDoNotMatter(): void
    {
        $this->assertTrue(FollowUp::titled('  once you finish /NEXT-MG-STEP look at this please'));
    }

    public function testAnyOtherTitleIsNot(): void
    {
        $this->assertFalse(FollowUp::titled(''));
        $this->assertFalse(FollowUp::titled('Once you finish /next-mg-step look at that'));
        $this->assertFalse(FollowUp::titled('Note: Once you finish /next-mg-step look at this'));
        $this->assertFalse(FollowUp::titled('Once you finish /next-mg-step look at thi'));
    }

    public function testOnlyOpenOnesWait(): void
    {
        $title = FollowUp::PHRASE . ' one';
        $waiting = FollowUp::waiting([
            $this->issue(11, $title),
            $this->issue(12, $title, 'in_progress'),
            $this->issue(13, $title, 'blocked'),
            $this->issue(14, $title, 'done'),
            $this->issue(15, $title, 'nah'),
            $this->issue(16, 'some_step.mg'),
            $this->issue(17, $title),
        ]);

        $this->assertSame([11, 17], array_map(static fn (NoteIssue $issue): int => $issue->issueId, $waiting));
    }

    public function testThePathNamesOnlyTheIssue(): void
    {
        $this->assertSame('/issues/view.php?issue_id=11', FollowUp::path($this->issue(11, FollowUp::PHRASE)));
    }
}
