<?php

declare(strict_types=1);

namespace Inventory\Standards;

/**
 * The steps a site has a NAh issue on ("Not Applicable here"), for the
 * scanner: it runs no check for such a step and prints it as passed.
 *
 * The rule is the page's (SiteReport): an issue in the site's project titled
 * "<step>.<shortcode>" in status NAh. The scanner sends mg no result for the
 * step, so the page still decides from the issue, and a NAh issue that is
 * opened again opens the step without a scan.
 */
final class NahSteps
{
    /**
     * @param list<NoteIssue> $issues issues in the site's project
     * @return list<array{step: string, issue_id: int}> one per step, with the first
     *     NAh issue given for it, in the order given
     */
    public static function of(string $shortcode, array $issues): array
    {
        $steps = [];
        foreach ($issues as $issue) {
            if ($issue->statusSlug !== SiteStanding::NAH_SLUG) {
                continue;
            }
            $named = Names::parseNoteTitle($issue->title);
            if ($named === null || $named['shortcode'] !== $shortcode || isset($steps[$named['step']])) {
                continue;
            }
            $steps[$named['step']] = ['step' => $named['step'], 'issue_id' => $issue->issueId];
        }
        return array_values($steps);
    }
}
