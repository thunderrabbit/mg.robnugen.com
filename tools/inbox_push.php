<?php

/**
 * Switches inbox pushes on or off for an actor. Run on the server, normally
 * by tools/inbox-push/setup.sh on Lemur 13:
 *
 *     inbox_push.php on        <aiu_id>   prints the actor's topic
 *     inbox_push.php new-topic <aiu_id>   replaces a topic that leaked, prints the new one
 *     inbox_push.php off       <aiu_id>
 *
 * A topic is a secret. Exit 0 done, 1 refused, 2 bad arguments.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../classes/Mlaphp/Autoloader.php';
spl_autoload_register([new \Mlaphp\Autoloader(), 'load']);

$config = \Config\Loader::load(dirname(__DIR__));
if ($config->inbox_push_secret === '') {
    fwrite(STDERR, "Pushes are off: site_config.php has no inbox_push_secret.\n");
    exit(1);
}
$command = new \Inbox\Push\PushCommand(
    new \Inbox\Push\PushStore(\Database\Base::getPDO($config)),
    new \Inbox\Push\Topic($config->inbox_push_secret),
);

/** @var list<string> $argv PHP's own, on the command line */
[$exit, $text] = $command->run(array_slice($argv, 1));
fwrite($exit === 0 ? STDOUT : STDERR, $text . "\n");
exit($exit);
