<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Fs\NewestAnswer;
use Inventory\Standards\CheckResult;
use Inventory\Standards\FollowUp;
use Inventory\Standards\HostChecks;
use Inventory\Standards\HostKind;
use Inventory\Standards\NoteIssue;
use Inventory\Standards\Outcome;
use Inventory\Standards\SiteFacts;

/**
 * Hermetic: the checks mg answers from its own tables, with made-up sites.
 */
final class StandardsHostChecksTest extends Unit
{
    /**
     * @return array{domain: string, php_version: ?string, username: ?string, ssh_alias: ?string, login_confirmed_on: ?string}
     */
    private function domain(?string $php, ?string $alias, ?string $confirmed): array
    {
        return [
            'domain' => 'example.test',
            'php_version' => $php,
            'username' => 'exampleuser',
            'ssh_alias' => $alias,
            'login_confirmed_on' => $confirmed,
        ];
    }

    /**
     * A hostname on an EC2 server: no DreamHost user, the server's alias and
     * the server's proven login on every hostname.
     *
     * @return array{domain: string, php_version: ?string, username: ?string, ssh_alias: ?string, login_confirmed_on: ?string}
     */
    private function ec2Domain(?string $php, ?string $confirmed): array
    {
        return [
            'domain' => 'example.test',
            'php_version' => $php,
            'username' => null,
            'ssh_alias' => 'example-ec2',
            'login_confirmed_on' => $confirmed,
        ];
    }

    /**
     * The answer to one of mg's own checks; fails the test if mg has none.
     */
    private function answer(string $check, ?string $param, SiteFacts $facts): CheckResult
    {
        $result = HostChecks::answer($check, $param, $facts);
        $this->assertNotNull($result);

        return $result;
    }

    public function testNoDomainFailsTheSshCheckInsteadOfPassingVacuously(): void
    {
        $facts = new SiteFacts([], 'rob/example', 'example/example');

        $this->assertSame(Outcome::Fail, $this->answer('dh_has_domain', null, $facts)->outcome);
        $ssh = $this->answer('dh_ssh_login', null, $facts);
        $this->assertSame(Outcome::Fail, $ssh->outcome);
        $this->assertSame('no domain, so no user to reach', $ssh->detail);
        $this->assertFalse(HostChecks::reachable($facts));
    }

    public function testAnAliasAloneIsNotAProvenLogin(): void
    {
        $facts = new SiteFacts([$this->domain('8.5', 'example', null)], null, null);

        $ssh = $this->answer('dh_ssh_login', null, $facts);
        $this->assertSame(Outcome::Fail, $ssh->outcome);
        $this->assertSame('alias found, login not proven yet: exampleuser', $ssh->detail);
        $this->assertFalse(HostChecks::reachable($facts));
    }

    public function testNoAliasSaysNoLoginRecorded(): void
    {
        $facts = new SiteFacts([$this->domain('8.5', null, null)], null, null);

        $this->assertSame(
            'no ssh login recorded: exampleuser',
            $this->answer('dh_ssh_login', null, $facts)->detail,
        );
    }

    public function testProvenLoginIsReachable(): void
    {
        $facts = new SiteFacts([$this->domain('8.5', 'example', '2026-11-07')], null, null);

        $this->assertSame(Outcome::Pass, $this->answer('dh_has_domain', null, $facts)->outcome);
        $this->assertSame(Outcome::Pass, $this->answer('dh_ssh_login', null, $facts)->outcome);
        $this->assertTrue(HostChecks::reachable($facts));
    }

    public function testServesPhpComparesVersionsNotStrings(): void
    {
        $old = new SiteFacts([$this->domain('8.3', null, null)], null, null);
        $new = new SiteFacts([$this->domain('8.10', null, null)], null, null);

        $this->assertSame(Outcome::Fail, $this->answer('dh_serves_php', '8.5', $old)->outcome);
        $this->assertSame('example.test serves 8.3', $this->answer('dh_serves_php', '8.5', $old)->detail);
        $this->assertSame(Outcome::Pass, $this->answer('dh_serves_php', '8.5', $new)->outcome);
    }

    public function testServesPhpFailsWithNoDomainOrNoVersion(): void
    {
        $none = new SiteFacts([], null, null);
        $unknown = new SiteFacts([$this->domain(null, null, null)], null, null);

        $this->assertSame(Outcome::Fail, $this->answer('dh_serves_php', '8.5', $none)->outcome);
        $this->assertSame(
            'example.test serves no PHP version',
            $this->answer('dh_serves_php', '8.5', $unknown)->detail,
        );
    }

    public function testRepoLocatedNeedsBothHalves(): void
    {
        $noGithub = new SiteFacts([], 'rob/example', null);
        $noCheckout = new SiteFacts([], null, 'example/example');
        $both = new SiteFacts([], 'rob/example', 'example/example');

        $this->assertSame('no GitHub repo recorded', $this->answer('repo_located', null, $noGithub)->detail);
        $this->assertSame(
            'no checkout on Lemur 13 recorded',
            $this->answer('repo_located', null, $noCheckout)->detail,
        );
        $this->assertSame(Outcome::Pass, $this->answer('repo_located', null, $both)->outcome);
    }

    public function testASiteWithNoFollowUpIssuePasses(): void
    {
        $result = $this->answer('no_follow_up_waiting', null, new SiteFacts([], null, null));

        $this->assertSame(Outcome::Pass, $result->outcome);
        $this->assertSame('', $result->detail);
    }

    public function testAWaitingFollowUpIssueOpensTheStepAndIsNamed(): void
    {
        $facts = new SiteFacts([], null, null, followUps: [
            new NoteIssue(11, FollowUp::PHRASE, 'open', 'Open'),
            new NoteIssue(17, FollowUp::PHRASE . ' too', 'open', 'Open'),
        ]);

        $result = $this->answer('no_follow_up_waiting', null, $facts);

        $this->assertSame(Outcome::Fail, $result->outcome);
        $this->assertSame(
            'open on mg: /issues/view.php?issue_id=11, /issues/view.php?issue_id=17',
            $result->detail,
        );
    }

    public function testEveryCheckThatNamesAHostIsOneOfMgsOwn(): void
    {
        $this->assertSame([], array_diff(HostChecks::NAMES_A_HOST, HostChecks::NAMES));
        $this->assertSame(['no_follow_up_waiting'], array_values(array_diff(HostChecks::NAMES, HostChecks::NAMES_A_HOST)));
    }

    public function testScannerChecksAreNotAnsweredHere(): void
    {
        $this->assertNull(HostChecks::answer('phpstan_top', null, new SiteFacts([], null, null)));
    }

    /**
     * @return array{domain: string, php_version: ?string}
     */
    private function testDomain(?string $php): array
    {
        return ['domain' => 'example.test', 'php_version' => $php];
    }

    public function testNoTestDomainPassesWithAReason(): void
    {
        $result = $this->answer('dh_test_serves_php', '8.5', new SiteFacts([], null, null));

        $this->assertSame(Outcome::Pass, $result->outcome);
        $this->assertStringContainsString('no test domain', $result->detail);
    }

    public function testTestDomainOnTheTargetPasses(): void
    {
        $facts = new SiteFacts([], null, null, $this->testDomain('8.5'));

        $this->assertSame(Outcome::Pass, $this->answer('dh_test_serves_php', '8.5', $facts)->outcome);
    }

    public function testTestDomainBelowTheTargetFailsNamingIt(): void
    {
        $facts = new SiteFacts([], null, null, $this->testDomain('8.3'));
        $result = $this->answer('dh_test_serves_php', '8.5', $facts);

        $this->assertSame(Outcome::Fail, $result->outcome);
        $this->assertSame('example.test serves 8.3', $result->detail);
    }

    public function testTestDomainWithNoVersionFails(): void
    {
        $facts = new SiteFacts([], null, null, $this->testDomain(null));

        $this->assertSame(
            'example.test serves no PHP version',
            $this->answer('dh_test_serves_php', '8.5', $facts)->detail,
        );
    }

    public function testTestServesPhpWithNoVersionToCompareCannotTell(): void
    {
        $facts = new SiteFacts([], null, null, $this->testDomain('8.5'));

        $this->assertSame(Outcome::Unknown, $this->answer('dh_test_serves_php', '8', $facts)->outcome);
    }

    public function testServesPhpWithNoVersionToCompareCannotTell(): void
    {
        // A step file that forgot its param must not tick the step for every site.
        $facts = new SiteFacts([$this->domain('8.5', 'example', '2026-11-07')], null, null);

        $this->assertSame(Outcome::Unknown, $this->answer('dh_serves_php', null, $facts)->outcome);
        $this->assertSame(Outcome::Unknown, $this->answer('dh_serves_php', 'latest', $facts)->outcome);
        $this->assertSame(
            'this step does not say which PHP version it wants',
            $this->answer('dh_serves_php', null, $facts)->detail,
        );
    }

    public function testAnEc2HostnameWithoutAVersionIsUnknownNotFailed(): void
    {
        $facts = new SiteFacts([$this->ec2Domain(null, '2026-11-08')], 'rob/example', 'example/example', null, HostKind::Ec2);

        $answer = $this->answer('dh_serves_php', '8.5', $facts);
        $this->assertSame(Outcome::Unknown, $answer->outcome);
        $this->assertSame('the sweep could not read which PHP serves example.test', $answer->detail);
        $this->assertSame(Outcome::Fail, $this->answer('host_php_probe', null, $facts)->outcome);
    }

    public function testAnEc2TestHostnameWithoutAVersionIsUnknownToo(): void
    {
        $facts = new SiteFacts([$this->ec2Domain('8.5.1', '2026-11-08')], null, null, $this->testDomain(null), HostKind::Ec2);

        $this->assertSame(Outcome::Unknown, $this->answer('dh_test_serves_php', '8.5', $facts)->outcome);
    }

    public function testAnEc2HostnameNeverSweptIsNotReachable(): void
    {
        $facts = new SiteFacts([$this->ec2Domain(null, null)], null, null, null, HostKind::Ec2);

        $this->assertFalse(HostChecks::reachable($facts));
        $this->assertSame(
            'alias found, login not proven yet: example.test',
            $this->answer('dh_ssh_login', null, $facts)->detail,
        );
    }

    public function testASweptEc2HostnameServingTheTargetPasses(): void
    {
        $facts = new SiteFacts([$this->ec2Domain('8.5.1', '2026-11-08')], 'rob/example', 'example/example', null, HostKind::Ec2);

        $this->assertTrue(HostChecks::reachable($facts));
        $this->assertSame(Outcome::Pass, $this->answer('dh_serves_php', '8.5', $facts)->outcome);
        $this->assertSame(Outcome::Pass, $this->answer('host_php_probe', null, $facts)->outcome);
    }

    public function testAnEc2SiteWithNoHostnameSaysSo(): void
    {
        $facts = new SiteFacts([], null, null, null, HostKind::Ec2);

        $this->assertSame('no hostname linked yet', $this->answer('dh_has_domain', null, $facts)->detail);
        $this->assertSame(Outcome::Fail, $this->answer('host_php_probe', null, $facts)->outcome);
    }

    public function testADreamHostSitePassesTheProbeStepBecauseThePanelSays(): void
    {
        $facts = new SiteFacts([$this->domain('8.5', 'b.rn', '2026-10-01')], 'rob/example', 'example/example');

        $answer = $this->answer('host_php_probe', null, $facts);
        $this->assertSame(Outcome::Pass, $answer->outcome);
        $this->assertSame("DreamHost's panel says which PHP serves it", $answer->detail);
    }

    public function testASiteOnNoHostFailsTheProbeStep(): void
    {
        $facts = new SiteFacts([], null, null, null, HostKind::None);

        $this->assertSame('no domain or hostname linked yet', $this->answer('host_php_probe', null, $facts)->detail);
    }

    /**
     * An EC2 site whose server's newest facts answer is the one given.
     */
    private function fsSite(?NewestAnswer $newest): SiteFacts
    {
        return new SiteFacts([$this->ec2Domain(null, '2026-12-10')], null, null, null, HostKind::Ec2, null, [], $newest);
    }

    public function testAFreshWellFormedFactsAnswerPasses(): void
    {
        $newest = NewestAnswer::fromStored('2026-12-10 05:48:36', '{"answered_at_utc":"2026-12-10T05:48:36Z","web_php":""}', 120);

        $answer = $this->answer('fs_facts_key', null, $this->fsSite($newest));
        $this->assertSame(Outcome::Pass, $answer->outcome);
        $this->assertSame('answered 2026-12-10 05:48 UTC with 2 facts', $answer->detail);
    }

    public function testAServerWhoseFactsKeyNeverAnsweredFails(): void
    {
        $answer = $this->answer('fs_facts_key', null, $this->fsSite(null));

        $this->assertSame(Outcome::Fail, $answer->outcome);
        $this->assertSame('the facts key has not answered yet', $answer->detail);
    }

    public function testAnOldFactsAnswerFailsAndSaysWhenItCame(): void
    {
        $newest = NewestAnswer::fromStored('2026-12-07 05:48:36', '{"answered_at_utc":"2026-12-07T05:48:36Z"}', 3 * 86400);

        $answer = $this->answer('fs_facts_key', null, $this->fsSite($newest));
        $this->assertSame(Outcome::Fail, $answer->outcome);
        $this->assertSame('last answered 2026-12-07 05:48 UTC, more than 5 minutes ago', $answer->detail);
    }

    public function testAStoredFactsAnswerThatCannotBeReadIsUnknownNotAFailure(): void
    {
        $answer = $this->answer('fs_facts_key', null, $this->fsSite(NewestAnswer::fromStored('2026-12-10 05:48:36', 'not json', 60)));

        $this->assertSame(Outcome::Unknown, $answer->outcome);
        $this->assertSame('the answer of 2026-12-10 05:48 UTC is stored in a shape mg cannot read', $answer->detail);
    }

    public function testASiteWithNoServerLinkedFailsTheFactsKeyCheck(): void
    {
        $answer = $this->answer('fs_facts_key', null, new SiteFacts([], null, null, null, HostKind::None));

        $this->assertSame(Outcome::Fail, $answer->outcome);
        $this->assertSame('no server linked yet', $answer->detail);
    }

    /**
     * An EC2 site whose server answered a minute ago with these facts.
     *
     * @param array<string, string> $serverFacts
     */
    private function fsSiteSaying(array $serverFacts): SiteFacts
    {
        $json = json_encode(['answered_at_utc' => '2026-12-10T05:48:36Z'] + $serverFacts, JSON_THROW_ON_ERROR);

        return $this->fsSite(NewestAnswer::fromStored('2026-12-10 05:48:36', $json, 60));
    }

    public function testAFactWithTheWantedValuePasses(): void
    {
        $answer = $this->answer('fs_fact', 'reboot_required=no', $this->fsSiteSaying(['reboot_required' => 'no']));

        $this->assertSame(Outcome::Pass, $answer->outcome);
        $this->assertSame('reboot_required: no', $answer->detail);
    }

    public function testAFactWithAnotherValueFailsAndSaysWhatTheServerSaid(): void
    {
        $answer = $this->answer('fs_fact', 'reboot_required=no', $this->fsSiteSaying(['reboot_required' => 'yes']));

        $this->assertSame(Outcome::Fail, $answer->outcome);
        $this->assertSame('reboot_required: yes (wanted no)', $answer->detail);
    }

    public function testAnEmptyOrMissingFactIsUnknownBecauseTheServerCouldNotTell(): void
    {
        $empty = $this->answer('fs_fact', 'reboot_required=no', $this->fsSiteSaying(['reboot_required' => '']));
        $missing = $this->answer('fs_fact', 'reboot_required=no', $this->fsSiteSaying([]));

        $this->assertSame(Outcome::Unknown, $empty->outcome);
        $this->assertSame('the server could not tell: reboot_required', $empty->detail);
        $this->assertSame(Outcome::Unknown, $missing->outcome);
        $this->assertSame('the server does not say: reboot_required', $missing->detail);
    }

    public function testAFactIsNotReadFromAnOldAnswerOrFromNone(): void
    {
        $old = NewestAnswer::fromStored('2026-12-07 05:48:36', '{"reboot_required":"no"}', 3 * 86400);

        foreach ([$this->fsSite($old), $this->fsSite(null), $this->fsSite(NewestAnswer::fromStored('2026-12-10 05:48:36', 'not json', 60))] as $facts) {
            $answer = $this->answer('fs_fact', 'reboot_required=no', $facts);
            $this->assertSame(Outcome::Unknown, $answer->outcome);
            $this->assertSame('no fresh facts answer to read', $answer->detail);
        }
    }

    public function testAFactStepThatDoesNotSayWhatItWantsIsUnknown(): void
    {
        $facts = $this->fsSiteSaying(['reboot_required' => 'no']);

        foreach ([null, '', 'reboot_required', '=no', 'Reboot Required=no'] as $param) {
            $answer = $this->answer('fs_fact', $param, $facts);
            $this->assertSame(Outcome::Unknown, $answer->outcome);
            $this->assertSame('this step does not say which fact it wants, as name=value', $answer->detail);
        }
    }

    public function testATimeFactNotLongBeforeTheAnswerPasses(): void
    {
        // The answer in fsSiteSaying() came at 05:48:36.
        $facts = $this->fsSiteSaying(['newest_mysql_dump_at' => '2026-12-10T04:37:06Z']);

        $answer = $this->answer('fs_fact_age', 'newest_mysql_dump_at<2h', $facts);
        $this->assertSame(Outcome::Pass, $answer->outcome);
        $this->assertSame('newest_mysql_dump_at: 2026-12-10 04:37 UTC', $answer->detail);
    }

    public function testATimeFactTooLongBeforeTheAnswerFails(): void
    {
        $facts = $this->fsSiteSaying(['newest_mysql_dump_at' => '2026-12-10T03:37:06Z', 'logrotate_last_run_at' => '2026-12-08T00:00:03Z']);

        $hours = $this->answer('fs_fact_age', 'newest_mysql_dump_at<2h', $facts);
        $this->assertSame(Outcome::Fail, $hours->outcome);
        $this->assertSame('newest_mysql_dump_at: 2026-12-10 03:37 UTC, more than 2 hours before the answer', $hours->detail);
        $days = $this->answer('fs_fact_age', 'logrotate_last_run_at<2d', $facts);
        $this->assertSame('logrotate_last_run_at: 2026-12-08 00:00 UTC, more than 2 days before the answer', $days->detail);
        $this->assertSame(Outcome::Pass, $this->answer('fs_fact_age', 'logrotate_last_run_at<3d', $facts)->outcome);
    }

    public function testATimeFactThatIsEmptyMissingOrNotATimeIsUnknown(): void
    {
        $facts = $this->fsSiteSaying(['newest_mysql_dump_at' => '', 'web_php' => '8.1.2']);

        $this->assertSame('the server could not tell: newest_mysql_dump_at', $this->answer('fs_fact_age', 'newest_mysql_dump_at<2h', $facts)->detail);
        $this->assertSame('the server does not say: logrotate_last_run_at', $this->answer('fs_fact_age', 'logrotate_last_run_at<2d', $facts)->detail);
        $notATime = $this->answer('fs_fact_age', 'web_php<2d', $facts);
        $this->assertSame(Outcome::Unknown, $notATime->outcome);
        $this->assertSame('web_php is not a time: 8.1.2', $notATime->detail);
    }

    public function testATimeFactIsNotReadFromAnOldAnswer(): void
    {
        $old = NewestAnswer::fromStored('2026-12-07 05:48:36', '{"answered_at_utc":"2026-12-07T05:48:36Z","newest_mysql_dump_at":"2026-12-07T05:37:06Z"}', 3 * 86400);

        $answer = $this->answer('fs_fact_age', 'newest_mysql_dump_at<2h', $this->fsSite($old));
        $this->assertSame(Outcome::Unknown, $answer->outcome);
        $this->assertSame('no fresh facts answer to read', $answer->detail);
    }

    public function testATimeFactStepThatDoesNotSayItsLimitIsUnknown(): void
    {
        $facts = $this->fsSiteSaying(['newest_mysql_dump_at' => '2026-12-10T04:37:06Z']);

        foreach ([null, 'newest_mysql_dump_at', 'newest_mysql_dump_at<2', 'newest_mysql_dump_at<0h', 'newest_mysql_dump_at=2h'] as $param) {
            $answer = $this->answer('fs_fact_age', $param, $facts);
            $this->assertSame(Outcome::Unknown, $answer->outcome);
            $this->assertSame('this step does not say which time it wants, as name<2h or name<2d', $answer->detail);
        }
    }
}
