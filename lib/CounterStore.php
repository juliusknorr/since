<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since;

use OCP\IDBConnection;

final class CounterStore {
	public function __construct(private IDBConnection $db) {}

	/** Keys are internal row IDs. Only the public counter key leaves the service. */
	public function load(string $uid): array {
		$q = $this->db->getQueryBuilder();
		$rows = $q->select('*')->from('since_counters')
			->where($q->expr()->eq('user_id', $q->createNamedParameter($uid)))
			->orderBy('sort_order', 'ASC')->executeQuery()->fetchAll();
		$items = [];
		foreach ($rows as $row) {
			$items[$row['id']] = [
				'format' => $row['display_unit'] ?? 'days',
				'id' => $row['counter_key'], 'title' => $row['title'], 'kind' => $row['kind'],
				'date' => $row['start_date'], 'history' => [], 'note' => $row['note'],
				'icon' => $row['icon'], 'color' => $row['color'], 'days' => (int)$row['extra_days'],
				'pinned' => (bool)$row['pinned'], 'archived' => (bool)$row['archived'],
				'notify' => (bool)$row['reminders'],
			];
		}
		$q = $this->db->getQueryBuilder();
		$events = $q->select('e.counter_id', 'e.occurred_on')->from('since_events', 'e')
			->innerJoin('e', 'since_counters', 'c', $q->expr()->eq('c.id', 'e.counter_id'))
			->where($q->expr()->eq('c.user_id', $q->createNamedParameter($uid)))
			->orderBy('e.occurred_on', 'ASC')->executeQuery()->fetchAll();
		foreach ($events as $event) {
			if (isset($items[$event['counter_id']])) {
				$items[$event['counter_id']]['history'][] = $event['occurred_on'];
			}
		}
		return $items;
	}

	/** Caller holds the owner's revision lock and transaction. */
	public function sync(string $uid, array $items): void {
		$old = $this->load($uid);
		$ids = [];
		$positions = [];
		foreach (array_keys($old) as $position => $id) {
			$ids[$old[$id]['id']] = $id;
			$positions[$id] = $position;
		}
		foreach ($items as $position => $item) {
			$id = $ids[$item['id']] ?? null;
			$previous = $old[$id] ?? null;
			unset($old[$id]);
			if ($previous == $item && $positions[$id] === $position) {
				continue;
			}
			$fields = [
				'user_id' => $uid, 'counter_key' => $item['id'], 'sort_order' => $position,
				'title' => $item['title'], 'kind' => $item['kind'], 'start_date' => $item['date'],
				'note' => $item['note'], 'icon' => $item['icon'], 'color' => $item['color'],
				'extra_days' => $item['days'], 'pinned' => (int)$item['pinned'],
				'archived' => (int)$item['archived'], 'reminders' => (int)$item['notify'],
			];
			// The 1.0 import runs before the display column exists on some upgrades.
			if (isset($item['format'])) {
				$fields['display_unit'] = $item['format'];
			}
			$q = $this->db->getQueryBuilder();
			if ($id === null) {
				$q->insert('since_counters')->values(array_map(fn ($v) => $q->createNamedParameter($v), $fields))->executeStatement();
				$id = $q->getLastInsertId();
			} else {
				$q->update('since_counters')->where($q->expr()->eq('id', $q->createNamedParameter($id)));
				foreach ($fields as $key => $value) {
					$q->set($key, $q->createNamedParameter($value));
				}
				$q->executeStatement();
			}
			if (($previous['history'] ?? []) !== $item['history']) {
				$this->clearEvents($id);
				foreach ($item['history'] as $date) {
					$q = $this->db->getQueryBuilder();
					$q->insert('since_events')->values(['counter_id' => $q->createNamedParameter($id),
						'occurred_on' => $q->createNamedParameter($date)])->executeStatement();
				}
			}
		}
		foreach ($old as $id => $unused) {
			$this->clearEvents($id);
			$q = $this->db->getQueryBuilder();
			$q->delete('since_counters')->where($q->expr()->eq('id', $q->createNamedParameter($id)))->executeStatement();
		}
	}

	private function clearEvents(int $id): void {
		$q = $this->db->getQueryBuilder();
		$q->delete('since_events')->where($q->expr()->eq('counter_id', $q->createNamedParameter($id)))->executeStatement();
	}
}
