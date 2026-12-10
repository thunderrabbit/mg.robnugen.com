<?php

declare(strict_types=1);

namespace Inventory\Standards;

use Database\Rows;
use Database\RowValue;
use Inventory\Fs\NewestAnswer;

/**
 * The queries behind the standards page. It reads the rows and hands them to
 * SiteReport, which holds the rules.
 *
 * Issues are read straight from the tracker's tables rather than through
 * project membership: these pages are for the account's owner only
 * (Inventory\AdminPage::guard), who owns every project a site points at.
 */
final class Board implements SiteSource
{
    /** @var array<int, list<array<mixed>>> live steps by std_standard_id */
    private array $steps = [];

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Every standard with its sites and its untried ideas.
     *
     * @return list<array{slug: string, name: string, proven: int, sites: list<array{shortcode: string, project_id: ?int, autonomy: string, pinned: bool, sort_order: ?int, host: string, server_where: ?string, web_php: ?string, php_current: ?string, php_target: ?string, test_php: ?string, server_branch: ?string, server_commit: ?string, checked_branch: ?string, checked_commit: ?string, test_commit: ?string, last_checked_utc: ?string, skipped_reason: ?string, report: SiteReport}>, groups: list<array{block: string, kind: ?HostKind, heading: string, sites: list<array{shortcode: string, project_id: ?int, autonomy: string, pinned: bool, sort_order: ?int, host: string, server_where: ?string, web_php: ?string, php_current: ?string, php_target: ?string, test_php: ?string, server_branch: ?string, server_commit: ?string, checked_branch: ?string, checked_commit: ?string, test_commit: ?string, last_checked_utc: ?string, skipped_reason: ?string, report: SiteReport}>}>, ideas: list<array{slug: string, track: string, title: string, practising: list<array{shortcode: string, issue: NoteIssue}>, passing: int, checked: int, discussion: ?NoteIssue}>}>
     */
    public function standards(): array
    {
        $standards = [];
        foreach ($this->rows('SELECT std_standard_id, slug, name FROM std_standards ORDER BY name') as $standard) {
            $standardId = RowValue::int($standard, 'std_standard_id');
            $sites = [];
            $rows = $this->rows('SELECT * FROM std_sites WHERE std_standard_id = ? ORDER BY shortcode', [$standardId]);
            foreach ($rows as $site) {
                $sites[] = $this->site($site);
            }
            $sites = SiteOrder::sort($sites);
            $ideas = [];
            $discussions = $this->discussions();
            foreach ($this->stepsOf($standardId) as $step) {
                if (RowValue::string($step, 'status') !== StepStatus::Idea->value) {
                    continue;
                }
                $slug = RowValue::string($step, 'slug');
                // A site with a note on an idea is the site practising it.
                $practising = [];
                foreach ($sites as $site) {
                    foreach ($site['report']->ideaNotes[$slug] ?? [] as $issue) {
                        $practising[] = ['shortcode' => $site['shortcode'], 'issue' => $issue];
                    }
                }
                $passing = 0;
                $checked = 0;
                foreach ($sites as $site) {
                    $outcome = $site['report']->openOutcome($slug);
                    if ($outcome !== null) {
                        $checked++;
                        $passing += $outcome === 'pass' ? 1 : 0;
                    }
                }
                $ideas[] = [
                    'slug' => $slug,
                    'track' => RowValue::string($step, 'track_name'),
                    'title' => PhpTarget::title(RowValue::string($step, 'title'), null),
                    'practising' => $practising,
                    'passing' => $passing,
                    'checked' => $checked,
                    'discussion' => $discussions[$slug] ?? null,
                ];
            }
            $standards[] = [
                'slug' => RowValue::string($standard, 'slug'),
                'name' => RowValue::string($standard, 'name'),
                'proven' => count($this->provenOf($standardId)),
                'sites' => $sites,
                'groups' => SiteGroups::of($sites),
                'ideas' => $ideas,
            ];
        }
        return $standards;
    }

    /**
     * The sites a DreamHost domain carries: usually one, sometimes one per path.
     *
     * @return list<array{shortcode: string, path_prefix: string, report: SiteReport}>
     */
    public function sitesOnDomain(int $dhDomainId): array
    {
        $sites = [];
        $rows = $this->rows(
            'SELECT s.*, l.path_prefix
               FROM dh_site_domains l JOIN std_sites s ON s.std_site_id = l.std_site_id
              WHERE l.dh_domain_id = ?
              ORDER BY l.path_prefix, s.shortcode',
            [$dhDomainId],
        );
        foreach ($rows as $site) {
            $sites[] = [
                'shortcode' => RowValue::string($site, 'shortcode'),
                'path_prefix' => RowValue::string($site, 'path_prefix'),
                'report' => $this->site($site)['report'],
            ];
        }
        return $sites;
    }

    /**
     * The shortcodes of every site kept in one checkout (relative to ~/work).
     * Usually none or one; more is the caller's to refuse, never to pick from.
     *
     * @return list<string>
     */
    public function shortcodesAtCheckout(string $checkoutPath): array
    {
        $shortcodes = [];
        foreach ($this->rows('SELECT shortcode FROM std_sites WHERE checkout_path = ? ORDER BY shortcode', [$checkoutPath]) as $row) {
            $shortcodes[] = RowValue::string($row, 'shortcode');
        }
        return $shortcodes;
    }

    /**
     * One site, as the page shows it, plus its standard's slug.
     *
     * @return array{standard: string, shortcode: string, project_id: ?int, autonomy: string, pinned: bool, sort_order: ?int, host: string, server_where: ?string, web_php: ?string, php_current: ?string, php_target: ?string, test_php: ?string, server_branch: ?string, server_commit: ?string, checked_branch: ?string, checked_commit: ?string, test_commit: ?string, last_checked_utc: ?string, skipped_reason: ?string, report: SiteReport}|null
     */
    public function siteByShortcode(string $shortcode): ?array
    {
        $rows = $this->rows(
            'SELECT s.*, d.slug AS standard_slug
               FROM std_sites s JOIN std_standards d ON d.std_standard_id = s.std_standard_id
              WHERE s.shortcode = ?',
            [$shortcode],
        );
        if ($rows === []) {
            return null;
        }
        return ['standard' => RowValue::string($rows[0], 'standard_slug')] + $this->site($rows[0]);
    }

    /**
     * The commit whose step files the newest scan was read from, whichever
     * sites that scan covered; null before any scan. A script on Lemur 13
     * reads a step's model from that commit, so it sees what mg imported.
     */
    public function latestStepsCommit(): ?string
    {
        $rows = $this->rows(
            'SELECT steps_commit FROM std_scans ORDER BY scanned_at_utc DESC, std_scan_id DESC LIMIT 1'
        );
        return $rows === [] ? null : RowValue::string($rows[0], 'steps_commit');
    }

    /**
     * The newest answer of a server's facts key, null when it has never
     * answered: any server that is not of the FS standard. The database
     * counts the age, so it is UTC against UTC whatever PHP's clock says.
     */
    private function fsNewest(int $serverId): ?NewestAnswer
    {
        $rows = $this->rows(
            'SELECT answered_at_utc, facts_json,
                    TIMESTAMPDIFF(SECOND, answered_at_utc, UTC_TIMESTAMP()) AS age_seconds
               FROM fs_sweeps
              WHERE ec2_server_id = ?
              ORDER BY answered_at_utc DESC, fs_sweep_id DESC LIMIT 1',
            [$serverId],
        );
        return $rows === [] ? null : NewestAnswer::fromStored(
            RowValue::string($rows[0], 'answered_at_utc'),
            RowValue::string($rows[0], 'facts_json'),
            RowValue::int($rows[0], 'age_seconds'),
        );
    }

    /**
     * @param array<mixed> $site a std_sites row
     * @return array{shortcode: string, project_id: ?int, autonomy: string, pinned: bool, sort_order: ?int, host: string, server_where: ?string, web_php: ?string, php_current: ?string, php_target: ?string, test_php: ?string, server_branch: ?string, server_commit: ?string, checked_branch: ?string, checked_commit: ?string, test_commit: ?string, last_checked_utc: ?string, skipped_reason: ?string, report: SiteReport}
     */
    private function site(array $site): array
    {
        $siteId = RowValue::int($site, 'std_site_id');
        $standardId = RowValue::int($site, 'std_standard_id');
        $shortcode = RowValue::string($site, 'shortcode');
        $projectId = RowValue::intOrNull($site, 'project_id');

        $domains = [];
        $rows = $this->rows(
            'SELECT l.dh_site_domain_id, d.domain, st.php_version, u.username, u.ssh_alias, u.login_confirmed_on
               FROM dh_site_domains l
               JOIN dh_domains d ON d.dh_domain_id = l.dh_domain_id
               LEFT JOIN dh_domain_states st ON st.dh_domain_id = d.dh_domain_id AND st.until_sweep_id IS NULL
               LEFT JOIN dh_users u ON u.dh_user_id = st.dh_user_id
              WHERE l.std_site_id = ?
              ORDER BY d.domain, l.path_prefix',
            [$siteId],
        );
        foreach ($rows as $row) {
            $domains[] = [
                'domain' => RowValue::string($row, 'domain'),
                'php_version' => RowValue::stringOrNull($row, 'php_version'),
                'username' => RowValue::stringOrNull($row, 'username'),
                'ssh_alias' => RowValue::stringOrNull($row, 'ssh_alias'),
                'login_confirmed_on' => RowValue::stringOrNull($row, 'login_confirmed_on'),
            ];
        }
        $host = $domains === [] ? HostKind::None : HostKind::DreamHost;
        $serverWhere = null;
        $webPhp = null;
        $testDomain = null;
        $fsNewest = null;
        // The PHP the site is served on now: its named server's, else the first
        // domain's, as SiteStore::sites() chooses it for the scanner. Absent
        // until migration 47 is applied; the page must work before then.
        $phpCurrent = null;
        $namedServer = array_key_exists('server_site_domain_id', $site) ? RowValue::intOrNull($site, 'server_site_domain_id') : null;
        foreach ($rows as $row) {
            if ($namedServer === null ? $row === $rows[0] : RowValue::int($row, 'dh_site_domain_id') === $namedServer) {
                $phpCurrent = RowValue::stringOrNull($row, 'php_version');
            }
        }
        // The EC2 columns are absent until migration 50 is applied; the page
        // must work before then, as it did before migration 48.
        if ($domains === [] && array_key_exists('server_ec2_site_domain_id', $site)) {
            $namedServer = RowValue::intOrNull($site, 'server_ec2_site_domain_id') ?? 0;
            $testLinkId = RowValue::intOrNull($site, 'test_ec2_site_domain_id');
            $rows = $this->rows(
                'SELECT l.ec2_site_domain_id, d.domain, l.path_prefix, d.directory, v.ec2_server_id, v.ssh_alias,
                        v.login_confirmed_on, st.php_version
                   FROM ec2_site_domains l
                   JOIN ec2_domains d ON d.ec2_domain_id = l.ec2_domain_id
                   JOIN ec2_servers v ON v.ec2_server_id = d.ec2_server_id
                   LEFT JOIN ec2_domain_states st ON st.ec2_domain_id = d.ec2_domain_id AND st.until_sweep_id IS NULL
                  WHERE l.std_site_id = ?
                  ORDER BY (l.ec2_site_domain_id = ?) DESC, d.domain, l.path_prefix',
                [$siteId, $namedServer],
            );
            foreach ($rows as $row) {
                $domains[] = [
                    'domain' => RowValue::string($row, 'domain'),
                    'php_version' => RowValue::stringOrNull($row, 'php_version'),
                    'username' => null,
                    'ssh_alias' => RowValue::string($row, 'ssh_alias'),
                    'login_confirmed_on' => RowValue::stringOrNull($row, 'login_confirmed_on'),
                ];
                if (RowValue::int($row, 'ec2_site_domain_id') === $testLinkId) {
                    $testDomain = [
                        'domain' => RowValue::string($row, 'domain') . RowValue::string($row, 'path_prefix'),
                        'php_version' => RowValue::stringOrNull($row, 'php_version'),
                    ];
                }
            }
            if ($rows !== []) {
                $host = HostKind::Ec2;
                $serverWhere = RowValue::string($rows[0], 'ssh_alias') . ' in '
                    . RowValue::string($rows[0], 'directory') . RowValue::string($rows[0], 'path_prefix');
                $webPhp = RowValue::stringOrNull($rows[0], 'php_version');
                $phpCurrent = $webPhp;
                $fsNewest = $this->fsNewest(RowValue::int($rows[0], 'ec2_server_id'));
            }
        }
        // Absent until migration 48 is applied; the page must work before then.
        $testLinkId = array_key_exists('test_site_domain_id', $site) ? RowValue::intOrNull($site, 'test_site_domain_id') : null;
        if ($testLinkId !== null && $host === HostKind::DreamHost) {
            $rows = $this->rows(
                'SELECT d.domain, l.path_prefix, st.php_version
                   FROM dh_site_domains l
                   JOIN dh_domains d ON d.dh_domain_id = l.dh_domain_id
                   LEFT JOIN dh_domain_states st ON st.dh_domain_id = d.dh_domain_id AND st.until_sweep_id IS NULL
                  WHERE l.dh_site_domain_id = ?',
                [$testLinkId],
            );
            if ($rows !== []) {
                $testDomain = [
                    'domain' => RowValue::string($rows[0], 'domain') . RowValue::string($rows[0], 'path_prefix'),
                    'php_version' => RowValue::stringOrNull($rows[0], 'php_version'),
                ];
            }
        }
        // ss.* because php_target is absent until migration 54 is applied; the
        // page must work before then.
        $latest = $this->rows(
            'SELECT ss.*
               FROM std_scan_sites ss JOIN std_scans sc ON sc.std_scan_id = ss.std_scan_id
              WHERE ss.std_site_id = ?
              ORDER BY sc.scanned_at_utc DESC LIMIT 1',
            [$siteId],
        );
        $phpTarget = $latest !== [] && array_key_exists('php_target', $latest[0])
            ? RowValue::stringOrNull($latest[0], 'php_target')
            : null;
        // A site with no project has nowhere for a follow-up issue to be.
        $followUps = [];
        if ($projectId !== null) {
            $rows = $this->rows(
                'SELECT i.issue_id, i.title, s.slug, s.label
                   FROM issues i JOIN issue_statuses s ON s.status_id = i.status_id
                  WHERE i.project_id = ? AND s.slug = ? AND i.title LIKE ?
                  ORDER BY i.issue_id',
                [$projectId, FollowUp::OPEN_SLUG, '%' . FollowUp::PHRASE . '%'],
            );
            foreach ($rows as $row) {
                $followUps[] = new NoteIssue(
                    RowValue::int($row, 'issue_id'),
                    RowValue::string($row, 'title'),
                    RowValue::string($row, 'slug'),
                    RowValue::string($row, 'label'),
                );
            }
            // The query only narrows; FollowUp says which titles count.
            $followUps = FollowUp::waiting($followUps);
        }
        $facts = new SiteFacts(
            $domains,
            RowValue::stringOrNull($site, 'checkout_path'),
            RowValue::stringOrNull($site, 'github_repo'),
            $testDomain,
            $host,
            $phpTarget,
            $followUps,
            $fsNewest,
        );

        $openStates = [];
        $rows = $this->rows(
            'SELECT s.slug, st.outcome, st.detail
               FROM std_step_states st JOIN std_steps s ON s.std_step_id = st.std_step_id
              WHERE st.std_site_id = ? AND st.until_scan_id IS NULL',
            [$siteId],
        );
        foreach ($rows as $row) {
            $openStates[RowValue::string($row, 'slug')] = [
                'outcome' => RowValue::string($row, 'outcome'),
                'detail' => RowValue::string($row, 'detail'),
            ];
        }

        $issues = [];
        $shortcodesInProject = [$shortcode];
        if ($projectId !== null) {
            // Only a title with a dot in it can be a site note.
            $rows = $this->rows(
                "SELECT i.issue_id, i.title, s.slug, s.label
                   FROM issues i JOIN issue_statuses s ON s.status_id = i.status_id
                  WHERE i.project_id = ? AND i.title LIKE '%.%'
                  ORDER BY i.issue_id",
                [$projectId],
            );
            foreach ($rows as $row) {
                $issues[] = new NoteIssue(
                    RowValue::int($row, 'issue_id'),
                    RowValue::string($row, 'title'),
                    RowValue::string($row, 'slug'),
                    RowValue::string($row, 'label'),
                );
            }
            $shortcodesInProject = [];
            foreach ($this->rows('SELECT shortcode FROM std_sites WHERE project_id = ?', [$projectId]) as $row) {
                $shortcodesInProject[] = RowValue::string($row, 'shortcode');
            }
        }

        $knownSteps = [];
        foreach ($this->stepsOf($standardId) as $step) {
            $knownSteps[] = RowValue::string($step, 'slug');
        }

        $checked = $this->rows(
            'SELECT sc.scanned_at_utc
               FROM std_scan_sites ss JOIN std_scans sc ON sc.std_scan_id = ss.std_scan_id
              WHERE ss.std_site_id = ? AND ss.skipped_reason IS NULL
              ORDER BY sc.scanned_at_utc DESC LIMIT 1',
            [$siteId],
        );

        return [
            'shortcode' => $shortcode,
            'project_id' => $projectId,
            'autonomy' => RowValue::string($site, 'autonomy'),
            // Absent until migration 53 is applied; the page must work before then.
            'pinned' => array_key_exists('pinned', $site) && RowValue::int($site, 'pinned') === 1,
            'sort_order' => array_key_exists('sort_order', $site) ? RowValue::intOrNull($site, 'sort_order') : null,
            'host' => $host->value,
            'server_where' => $serverWhere,
            'web_php' => $webPhp,
            'php_current' => $phpCurrent,
            'php_target' => $phpTarget,
            'test_php' => $testDomain['php_version'] ?? null,
            'server_branch' => $latest === [] ? null : RowValue::stringOrNull($latest[0], 'server_branch'),
            'server_commit' => $latest === [] ? null : RowValue::stringOrNull($latest[0], 'server_commit'),
            'checked_branch' => $latest === [] ? null : RowValue::stringOrNull($latest[0], 'branch'),
            'checked_commit' => $latest === [] ? null : RowValue::stringOrNull($latest[0], 'commit_sha'),
            // Absent until migration 55 is applied; the page must work before then.
            'test_commit' => $latest !== [] && array_key_exists('test_commit', $latest[0])
                ? RowValue::stringOrNull($latest[0], 'test_commit')
                : null,
            'last_checked_utc' => $checked === []
                ? null
                : RowValue::dateTime($checked[0], 'scanned_at_utc')->format('Y-m-d H:i'),
            'skipped_reason' => $latest === [] ? null : RowValue::stringOrNull($latest[0], 'skipped_reason'),
            'report' => SiteReport::build(
                $shortcode,
                $facts,
                $this->provenOf($standardId),
                $openStates,
                $issues,
                $shortcodesInProject,
                $knownSteps,
            ),
        ];
    }

    /**
     * A standard's steps that the files still have, in display order.
     *
     * @return list<array<mixed>>
     */
    private function stepsOf(int $standardId): array
    {
        return $this->steps[$standardId] ??= $this->rows(
            'SELECT s.slug, t.name AS track_name, s.title, s.whose_move, s.check_name, s.check_param,
                    s.explanation, s.how_to, s.status
               FROM std_steps s JOIN std_tracks t ON t.std_track_id = s.std_track_id
              WHERE t.std_standard_id = ? AND s.retired_on IS NULL
              ORDER BY t.position, t.slug, s.position, s.slug',
            [$standardId],
        );
    }

    /**
     * The issue where each idea is talked over, by step name: an issue titled
     * exactly the step's name in the newest project whose name starts "Ze ".
     * A step with no such issue has no discussion yet.
     *
     * @return array<string, NoteIssue>
     */
    private function discussions(): array
    {
        $projects = $this->rows("SELECT project_id FROM projects WHERE name LIKE 'Ze %' ORDER BY project_id DESC LIMIT 1");
        if ($projects === []) {
            return [];
        }
        $found = [];
        $rows = $this->rows(
            'SELECT i.issue_id, i.title, s.slug, s.label
               FROM issues i JOIN issue_statuses s ON s.status_id = i.status_id
              WHERE i.project_id = ?
              ORDER BY i.issue_id DESC',
            [RowValue::int($projects[0], 'project_id')],
        );
        foreach ($rows as $row) {
            $title = RowValue::string($row, 'title');
            if (Names::isStepName($title)) {
                $found[$title] = new NoteIssue(
                    RowValue::int($row, 'issue_id'),
                    $title,
                    RowValue::string($row, 'slug'),
                    RowValue::string($row, 'label'),
                );
            }
        }
        return $found;
    }

    /**
     * @return list<array<mixed>>
     */
    private function provenOf(int $standardId): array
    {
        return array_values(array_filter(
            $this->stepsOf($standardId),
            static fn (array $step): bool => RowValue::string($step, 'status') === StepStatus::Proven->value,
        ));
    }

    /**
     * @param list<int|string|null> $params
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return Rows::all($statement->fetchAll(\PDO::FETCH_ASSOC));
    }
}
