<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since;

use OCP\IDBConnection;
use OCP\IDateTimeZone;

final class Book {
	public function __construct(private IDBConnection $db, private IDateTimeZone $zones, private CounterStore $store) {}

	public function today(string $uid): string {
		return (new \DateTimeImmutable('now', $this->zones->getTimeZone(false, $uid)))->format('Y-m-d');
	}

	public function read(string $uid): array {
		$q = $this->db->getQueryBuilder();
		$row = $q->select('revision')->from('since_books')
			->where($q->expr()->eq('user_id', $q->createNamedParameter($uid)))
			->executeQuery()->fetch();
		return [
			'today' => $this->today($uid),
			'revision' => (int)($row['revision'] ?? 0),
			'items' => array_values($this->store->load($uid)),
		];
	}

	public function save(string $uid, int $revision, array $items): bool {
		foreach ($items as $index => $item) {
			if (is_array($item) && !array_key_exists('format', $item)) {
				$items[$index]['format'] = 'days';
			}
		}
		self::validate($items, $this->today($uid));
		$this->db->beginTransaction();
		try {
			$q = $this->db->getQueryBuilder();
			$owner = $q->createNamedParameter($uid);
			$next = $q->createNamedParameter($revision + 1);
			if ($revision === 0) {
				$q->insert('since_books')->values(['user_id' => $owner,
					'payload' => $q->createNamedParameter('[]'), 'revision' => $next])->executeStatement();
			} elseif ($q->update('since_books')->set('revision', $next)
				->where($q->expr()->eq('user_id', $owner))
				->andWhere($q->expr()->eq('revision', $q->createNamedParameter($revision)))
				->executeStatement() !== 1) {
				$this->db->rollBack();
				return false;
			}
			$this->store->sync($uid, $items);
			$this->db->commit();
			return true;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			if ($e instanceof \OCP\DB\Exception && $e->getReason() === $e::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}
			throw $e;
		}
	}

	public static function validate(array $items, string $today): string {
		$data = json_encode($items, JSON_THROW_ON_ERROR);
		if (!array_is_list($items) || count($items) > 1000 || strlen($data) > 1000000) {
			throw new \InvalidArgumentException();
		}
		$seen = [];
		foreach ($items as $item) {
			if (!is_array($item) || count($item) !== (array_key_exists('format', $item) ? 13 : 12)
				|| (array_key_exists('format', $item) && !in_array($item['format'], ['days', 'months', 'years'], true))
				|| !is_string($item['id'] ?? null) || !preg_match('/^[a-z0-9-]{8,64}$/iD', $item['id']) || isset($seen[$item['id']])
				|| !in_array($item['kind'] ?? null, ['Since','Until','Yearly','Last time'], true)
				|| !is_string($item['title'] ?? null) || trim($item['title']) === '' || mb_strlen($item['title']) > 120
				|| !is_string($item['note'] ?? null) || mb_strlen($item['note']) > 2000
				|| !is_string($item['icon'] ?? null) || mb_strlen($item['icon']) > 16
				|| !is_string($item['color'] ?? null) || !preg_match('/^#[a-f0-9]{6}$/iD', $item['color'])
				|| !is_bool($item['archived'] ?? null) || !is_bool($item['pinned'] ?? null) || !is_bool($item['notify'] ?? null)
				|| !is_int($item['days'] ?? null) || $item['days'] < 0 || $item['days'] > 36500
				|| !is_array($item['history'] ?? null) || !array_is_list($item['history'])
				|| ($item['history'] && $item['kind'] !== 'Last time')) {
				throw new \InvalidArgumentException();
			}
			$seen[$item['id']] = true;
			$previous = '';
			foreach ([$item['date'] ?? null, ...$item['history']] as $date) {
				if (!is_string($date) || !preg_match('/^[1-9]\d{3}-\d\d-\d\d$/D', $date)
					|| \DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') !== $date
					|| $date < $previous || ($item['kind'] !== 'Until' && $date > $today)) {
					throw new \InvalidArgumentException();
				}
				$previous = $date;
			}
		}
		return $data;
	}
}
