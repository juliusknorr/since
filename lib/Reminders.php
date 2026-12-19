<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\Notification\IManager;

final class Reminders extends TimedJob {
	public function __construct(ITimeFactory $time, private Book $book, private IManager $notifications,
		private \OCP\IDBConnection $db, private \OCP\IConfig $config) {
		parent::__construct($time);
		$this->setInterval(3600);
	}

	protected function run($argument): void {
		$last = '';
		do {
			$q = $this->db->getQueryBuilder();
			$rows = $q->selectDistinct('user_id')->from('since_counters')
				->where($q->expr()->gt('user_id', $q->createNamedParameter($last)))
				->andWhere($q->expr()->eq('reminders', $q->createNamedParameter(1)))
				->andWhere($q->expr()->eq('archived', $q->createNamedParameter(0)))
				->orderBy('user_id', 'ASC')->setMaxResults(100)->executeQuery()->fetchAll();
			foreach ($rows as $row) {
				$last = $row['user_id'];
				$this->deliver($row['user_id']);
			}
		} while (count($rows) === 100);
	}

	private function deliver(string $uid): void {
		$book = $this->book->read($uid);
		$today = $book['today'];
		$sent = json_decode($this->config->getUserValue($uid, 'since', 'sent', '{}'), true)[$today] ?? [];
		foreach ($book['items'] as $item) {
			if (!$item['notify'] || $item['archived'] || in_array($item['id'], $sent, true)
				|| !Calendar::describe($item, $today)['due']) {
				continue;
			}
			$n = $this->notifications->createNotification()->setApp('since')->setUser($uid)
				->setDateTime(new \DateTime())->setObject('counter', $item['id'])
				->setSubject('milestone', [$item['title'], $today]);
			$this->notifications->notify($n);
			$sent[] = $item['id'];
			$this->config->setUserValue($uid, 'since', 'sent', json_encode([$today => $sent]));
		}
	}
}
