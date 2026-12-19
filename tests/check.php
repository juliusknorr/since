<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use OCA\Since\{Calendar, Book};
if (!class_exists(\OCA\Since\Calendar::class)) require __DIR__ . '/../lib/Calendar.php';
if (!class_exists(\OCA\Since\Book::class)) require __DIR__ . '/../lib/Book.php';

function check(bool $value): void {
	if (!$value) {
		throw new RuntimeException('Check failed');
	}
}

$item = ['id'=>'abcdefgh','title'=>'Test','date'=>'2024-02-29','kind'=>'Yearly','history'=>[],
	'note'=>'','icon'=>'','color'=>'#112233','days'=>0,'pinned'=>false,'archived'=>false,'notify'=>true];
check(Calendar::describe($item, '2025-02-28')['due']);
check(Calendar::describe($item, '2025-02-28')['detail'] === '1y 0m 0d');
check(Calendar::describe($item, '2027-03-01')['next'] === '2028-02-29');
$item['date'] = '2025-01-31';
check(Calendar::describe($item, '2025-02-28')['detail'] === '0y 1m 0d');
$item['kind'] = 'Last time';
$item['history'] = ['2025-03-29'];
check(Calendar::describe($item, '2025-03-31')['days'] === 2);
check(Calendar::describe($item, '2025-04-05')['due']);
Book::validate([$item], '2025-04-05');
foreach ([[array_replace($item,['format'=>'weeks'])], [$item,$item], [array_replace($item,['date'=>'2025-02-29'])], [array_replace($item,['history'=>['2026-01-01']])]] as $invalid) {
	try {
		Book::validate($invalid, '2025-04-05');
		throw new RuntimeException('Invalid input accepted');
	} catch (InvalidArgumentException) {}
}
$item['kind'] = 'Until';
$item['history'] = [];
$item['days'] = 1;
$item['date'] = '2026-01-01';
check(Calendar::describe($item, '2025-12-31')['due']);
check(Calendar::describe($item, '2026-01-02')['days'] === -1);
echo "Calendar and validation checks passed\n";
