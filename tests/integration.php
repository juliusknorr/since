<?php
// Run only on a disposable instance with Since enabled.
// SPDX-License-Identifier: AGPL-3.0-or-later
require $argv[1] . '/lib/base.php';
require __DIR__ . '/check.php';
$book = \OCP\Server::get(\OCA\Since\Book::class);
$uid = 'since-test-' . bin2hex(random_bytes(6));
$item['format'] = 'months';
$item['date'] = $book->today($uid);
check($book->save($uid, 0, [$item]));
check(!$book->save($uid, 1 + $book->read($uid)['revision'], []));
check($book->read($uid . '-other')['items'] === []);
check($book->read($uid)['items'] == [$item]);
$job = \OCP\Server::get(\OCA\Since\Reminders::class);
$method = new ReflectionMethod($job, 'run');
$method->invoke($job, null);
$method->invoke($job, null);
$sent = \OCP\Server::get(\OCP\IConfig::class)->getUserValue($uid, 'since', 'sent');
check(json_decode($sent, true) === [$item['date'] => [$item['id']]]);
check($book->save($uid, 1, []));
echo "Ownership, revision and reminder checks passed\n";
$item['kind'] = 'Last time';
$item['history'] = [$item['date'], $item['date']];
check($book->save($uid, 2, [$item]));
check($book->read($uid)['items'][0]['history'] === $item['history']);
check(!$book->save($uid, 2, []));
check($book->save($uid, 3, []));
check($book->read($uid)['items'] === []);
echo "Repeated completions and deletion passed\n";
