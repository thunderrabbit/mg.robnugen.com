<?php

declare(strict_types=1);

namespace Inventory\Standards;

/**
 * An issue Rob leaves in a site's project for the session that reaches the
 * end of that site's steps. Its title starts with PHRASE; whatever follows
 * is his to word. It waits while its status is Open, and no longer once it
 * is anything else.
 *
 * No step file can name a site, so this is how one site gets work no other
 * has: the step is the same for every site, and the issue is the site's own.
 */
final class FollowUp
{
    public const string PHRASE = 'Once you finish /next-mg-step look at this';

    public const string OPEN_SLUG = 'open';

    /**
     * Upper or lower case and spaces before the phrase do not matter: a slip
     * of the shift key should not hide an issue from the page.
     */
    public static function titled(string $title): bool
    {
        return stripos(ltrim($title), self::PHRASE) === 0;
    }

    /**
     * @param list<NoteIssue> $issues issues in the site's project
     * @return list<NoteIssue> the ones still waiting, in the order given
     */
    public static function waiting(array $issues): array
    {
        return array_values(array_filter(
            $issues,
            static fn (NoteIssue $issue): bool => $issue->statusSlug === self::OPEN_SLUG && self::titled($issue->title),
        ));
    }

    /**
     * The path of an issue's page on mg. An issue number names no host, so
     * this may go where a domain or a login may not.
     */
    public static function path(NoteIssue $issue): string
    {
        return '/issues/view.php?issue_id=' . $issue->issueId;
    }
}
