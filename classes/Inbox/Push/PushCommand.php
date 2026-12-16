<?php

declare(strict_types=1);

namespace Inbox\Push;

/**
 * What tools/inbox_push.php does: switches an actor's push on or off.
 */
final readonly class PushCommand
{
    private const string USAGE = 'usage: inbox_push.php on|off|new-topic <aiu_id>';

    public function __construct(private PushStore $store, private Topic $topic)
    {
    }

    /**
     * `on` and `new-topic` print the actor's topic and nothing else, for
     * tools/inbox-push/setup.sh to write to a file.
     *
     * @param list<string> $args
     * @return array{int, string} exit code (0 done, 1 refused, 2 bad arguments) and the text to print
     */
    public function run(array $args): array
    {
        $verb = $args[0] ?? '';
        $number = $args[1] ?? '';
        if (
            count($args) !== 2
            || !in_array($verb, ['on', 'off', 'new-topic'], true)
            || preg_match('/^[1-9][0-9]{0,8}$/D', $number) !== 1
        ) {
            return [2, self::USAGE];
        }
        $aiu_id = (int) $number;
        $name = $this->store->actorName($aiu_id);
        if ($name === null) {
            return [1, "There is no actor {$aiu_id}."];
        }
        if ($verb === 'off') {
            $this->store->turnOff($aiu_id);
            return [0, "Push is off for {$name} ({$aiu_id})."];
        }
        $this->store->turnOn($aiu_id);
        if ($verb === 'new-topic') {
            $this->store->raiseVersion($aiu_id);
        }
        return [0, $this->topic->of($aiu_id, $this->store->topicVersion($aiu_id) ?? 1)];
    }
}
