<?php

declare(strict_types=1);

namespace Inventory\Standards;

use Inventory\Fs\NewestAnswer;

/**
 * The checks mg answers itself, from tables it already has: the host facts
 * the DreamHost sweep or the EC2 sweep brought back, and where the code is.
 * The dh_ prefix on four names is historical; it means "answered by mg from
 * host facts", for a site on either host. no_follow_up_waiting is answered
 * from the issues in the site's project, and fs_facts_key, fs_fact and fs_fact_age from
 * the newest answer of the server's facts key (fs_sweeps). Every other check belongs to
 * the scanner on Lemur 13.
 */
final class HostChecks
{
    /** @var list<string> */
    public const array NAMES = [
        'dh_has_domain',
        'dh_ssh_login',
        'dh_serves_php',
        'dh_test_serves_php',
        'fs_fact',
        'fs_fact_age',
        'fs_facts_key',
        'host_php_probe',
        'no_follow_up_waiting',
        'repo_located',
    ];

    /**
     * The checks whose words name a domain, a user or an ssh login, or say
     * when a private server last answered, and so stay on the page. no_follow_up_waiting names only issues on mg, which
     * the session doing the step has to be told.
     *
     * @var list<string>
     */
    public const array NAMES_A_HOST = [
        'dh_has_domain',
        'dh_ssh_login',
        'dh_serves_php',
        'dh_test_serves_php',
        'fs_fact',
        'fs_fact_age',
        'fs_facts_key',
        'host_php_probe',
        'repo_located',
    ];

    /**
     * Null when the check is not one of mg's own.
     */
    public static function answer(string $checkName, ?string $param, SiteFacts $facts): ?CheckResult
    {
        return match ($checkName) {
            'dh_has_domain' => self::hasDomain($facts),
            'dh_ssh_login' => self::sshLogin($facts),
            'dh_serves_php' => self::servesPhp($facts, $param ?? ''),
            'dh_test_serves_php' => self::testServesPhp($facts, $param ?? ''),
            'fs_fact' => self::fsFact($facts, $param ?? ''),
            'fs_fact_age' => self::fsFactAge($facts, $param ?? ''),
            'fs_facts_key' => self::fsFactsKey($facts),
            'host_php_probe' => self::phpProbe($facts),
            'no_follow_up_waiting' => self::noFollowUpWaiting($facts),
            'repo_located' => self::repoLocated($facts),
            default => null,
        };
    }

    /**
     * Whether anyone, person or AI, can get to the site's server at all.
     */
    public static function reachable(SiteFacts $facts): bool
    {
        return self::hasDomain($facts)->outcome === Outcome::Pass
            && self::sshLogin($facts)->outcome === Outcome::Pass;
    }

    private static function hasDomain(SiteFacts $facts): CheckResult
    {
        if ($facts->domains !== []) {
            return new CheckResult(Outcome::Pass, '');
        }
        return new CheckResult(Outcome::Fail, $facts->host === HostKind::Ec2 ? 'no hostname linked yet' : 'no domain yet');
    }

    /**
     * Whether the PHP that serves the site can be read at all. On DreamHost
     * the panel says; on EC2 the sweep has to have read the Apache PHP module's
     * version from the server link, which comes first.
     */
    private static function phpProbe(SiteFacts $facts): CheckResult
    {
        return match ($facts->host) {
            HostKind::DreamHost => new CheckResult(Outcome::Pass, "DreamHost's panel says which PHP serves it"),
            HostKind::None => new CheckResult(Outcome::Fail, 'no domain or hostname linked yet'),
            HostKind::Ec2 => match (true) {
                $facts->domains === [] => new CheckResult(Outcome::Fail, 'no hostname linked yet'),
                $facts->domains[0]['php_version'] === null => new CheckResult(
                    Outcome::Fail,
                    'the sweep has not read a PHP version from ' . $facts->domains[0]['domain'] . ' yet',
                ),
                default => new CheckResult(Outcome::Pass, ''),
            },
        };
    }

    private static function sshLogin(SiteFacts $facts): CheckResult
    {
        if ($facts->domains === []) {
            return new CheckResult(Outcome::Fail, 'no domain, so no user to reach');
        }
        foreach ($facts->domains as $domain) {
            if ($domain['login_confirmed_on'] !== null) {
                continue;
            }
            $who = $domain['username'] ?? $domain['domain'];
            return new CheckResult(
                Outcome::Fail,
                ($domain['ssh_alias'] === null ? 'no ssh login recorded: ' : 'alias found, login not proven yet: ') . $who,
            );
        }
        return new CheckResult(Outcome::Pass, '');
    }

    /**
     * Whether the server's read-only facts key has answered lately, in the
     * shape the importer stores. Every other FS step reads that answer, so
     * an old one fails here rather than being judged as if it were today's.
     */
    private static function fsFactsKey(SiteFacts $facts): CheckResult
    {
        if ($facts->domains === []) {
            return new CheckResult(Outcome::Fail, 'no server linked yet');
        }
        $newest = $facts->fsNewest;
        if ($newest === null) {
            return new CheckResult(Outcome::Fail, 'the facts key has not answered yet');
        }
        $when = substr($newest->answeredAtUtc, 0, 16) . ' UTC';
        if (!$newest->isFresh()) {
            return new CheckResult(Outcome::Fail, "last answered $when, more than " . NewestAnswer::FRESH_WORDS . ' ago');
        }
        if ($newest->answer === null) {
            return new CheckResult(Outcome::Unknown, "the answer of $when is stored in a shape mg cannot read");
        }
        return new CheckResult(Outcome::Pass, "answered $when with " . count($newest->answer->facts) . ' facts');
    }

    /**
     * Whether one fact in the server's newest answer has the value the step
     * wants, written in the step's param as name=value. An answer that is
     * old, missing or unreadable is not judged at all: fs_facts_key already
     * fails for that, and a fact from last week says nothing about today.
     */
    private static function fsFact(SiteFacts $facts, string $wanted): CheckResult
    {
        if (preg_match('/\A([a-z0-9_]+)=(.+)\z/', $wanted, $m) !== 1) {
            return new CheckResult(Outcome::Unknown, 'this step does not say which fact it wants, as name=value');
        }
        [, $name, $value] = $m;
        $said = self::fsSaid($facts, $name);
        return match (true) {
            $said instanceof CheckResult => $said,
            $said === $value => new CheckResult(Outcome::Pass, "$name: $said"),
            default => new CheckResult(Outcome::Fail, "$name: $said (wanted $value)"),
        };
    }

    /**
     * Whether a time the server reports (the newest database dump, the last
     * log rotation) is close enough to when it answered. The step's param
     * says how close, as name<2h or name<2d. Both times are the server's
     * own, from one answer, so no other clock enters into it.
     */
    private static function fsFactAge(SiteFacts $facts, string $wanted): CheckResult
    {
        if (preg_match('/\A([a-z0-9_]+)<([1-9]\d*)([hd])\z/', $wanted, $m) !== 1) {
            return new CheckResult(Outcome::Unknown, 'this step does not say which time it wants, as name<2h or name<2d');
        }
        [, $name, $count, $unit] = $m;
        $said = self::fsSaid($facts, $name);
        $answered = self::fsSaid($facts, 'answered_at_utc');
        if ($said instanceof CheckResult) {
            return $said;
        }
        if ($answered instanceof CheckResult) {
            return $answered;
        }
        $at = self::fsTime($said);
        $answeredAt = self::fsTime($answered);
        if ($at === null) {
            return new CheckResult(Outcome::Unknown, "$name is not a time: $said");
        }
        if ($answeredAt === null) {
            return new CheckResult(Outcome::Unknown, "answered_at_utc is not a time: $answered");
        }
        $when = "$name: " . $at->format('Y-m-d H:i') . ' UTC';
        $limit = (int) $count * ($unit === 'h' ? 3600 : 86400);
        if ($answeredAt->getTimestamp() - $at->getTimestamp() < $limit) {
            return new CheckResult(Outcome::Pass, $when);
        }
        $words = $count . ($unit === 'h' ? ' hour' : ' day') . ($count === '1' ? '' : 's');
        return new CheckResult(Outcome::Fail, "$when, more than $words before the answer");
    }

    /**
     * What the server's newest answer says for one fact, or why it cannot be
     * read: there is no fresh answer, the answer does not carry the fact, or
     * the server left it empty because it could not tell.
     */
    private static function fsSaid(SiteFacts $facts, string $name): string|CheckResult
    {
        $answer = $facts->fsNewest?->isFresh() === true ? $facts->fsNewest->answer : null;
        if ($answer === null) {
            return new CheckResult(Outcome::Unknown, 'no fresh facts answer to read');
        }
        $said = $answer->facts[$name] ?? null;
        return match ($said) {
            null => new CheckResult(Outcome::Unknown, "the server does not say: $name"),
            '' => new CheckResult(Outcome::Unknown, "the server could not tell: $name"),
            default => $said,
        };
    }

    /**
     * A time as the facts script prints it, 2026-01-02T03:04:05Z.
     */
    private static function fsTime(string $value): ?\DateTimeImmutable
    {
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s\\Z', $value, new \DateTimeZone('UTC'));
        return $time === false || $time->format('Y-m-d\\TH:i:s\\Z') !== $value ? null : $time;
    }

    private static function servesPhp(SiteFacts $facts, string $wanted): CheckResult
    {
        if (preg_match('/\A\d+\.\d+\z/', $wanted) !== 1) {
            // Comparing against nothing would pass every site.
            return new CheckResult(Outcome::Unknown, 'this step does not say which PHP version it wants');
        }
        if ($facts->domains === []) {
            return new CheckResult(Outcome::Fail, 'no domain yet');
        }
        foreach ($facts->domains as $domain) {
            $short = self::shortOf($domain, $wanted, $facts->host);
            if ($short !== null) {
                return $short;
            }
        }
        return new CheckResult(Outcome::Pass, '');
    }

    /**
     * Whether the site's one test domain serves the wanted PHP. A site with no
     * test domain has nothing to switch, so it passes, and says why.
     */
    private static function testServesPhp(SiteFacts $facts, string $wanted): CheckResult
    {
        if (preg_match('/\A\d+\.\d+\z/', $wanted) !== 1) {
            return new CheckResult(Outcome::Unknown, 'this step does not say which PHP version it wants');
        }
        if ($facts->testDomain === null) {
            return new CheckResult(Outcome::Pass, 'no test domain, so nothing to switch first');
        }
        return self::shortOf($facts->testDomain, $wanted, $facts->host) ?? new CheckResult(Outcome::Pass, '');
    }

    /**
     * The failure for a domain that serves less than the wanted PHP, or null.
     * A DreamHost domain with no version serves no PHP at all; an EC2 hostname
     * with none is one the sweep could not read, which is not the site's
     * failure.
     *
     * @param array{domain: string, php_version: ?string} $domain
     */
    private static function shortOf(array $domain, string $wanted, HostKind $host): ?CheckResult
    {
        $version = $domain['php_version'];
        if ($version === null) {
            return $host === HostKind::Ec2
                ? new CheckResult(Outcome::Unknown, 'the sweep could not read which PHP serves ' . $domain['domain'])
                : new CheckResult(Outcome::Fail, $domain['domain'] . ' serves no PHP version');
        }
        if (version_compare($version, $wanted, '<')) {
            return new CheckResult(Outcome::Fail, $domain['domain'] . ' serves ' . $version);
        }
        return null;
    }

    /**
     * Passes for a site nobody has left a follow-up issue for, which is
     * nearly every site, and for a site with no project to leave one in.
     */
    private static function noFollowUpWaiting(SiteFacts $facts): CheckResult
    {
        if ($facts->followUps === []) {
            return new CheckResult(Outcome::Pass, '');
        }
        return new CheckResult(
            Outcome::Fail,
            'open on mg: ' . implode(', ', array_map(FollowUp::path(...), $facts->followUps)),
        );
    }

    private static function repoLocated(SiteFacts $facts): CheckResult
    {
        return match (true) {
            $facts->githubRepo === null => new CheckResult(Outcome::Fail, 'no GitHub repo recorded'),
            $facts->checkoutPath === null => new CheckResult(Outcome::Fail, 'no checkout on Lemur 13 recorded'),
            default => new CheckResult(Outcome::Pass, ''),
        };
    }
}
