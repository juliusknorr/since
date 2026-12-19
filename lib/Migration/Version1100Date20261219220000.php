<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since\Migration;

use Closure;
use OCA\Since\CounterStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version1100Date20261219220000 extends SimpleMigrationStep {
	public function __construct(private IDBConnection $db) {}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('since_counters')) {
			$table = $schema->createTable('since_counters');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->setPrimaryKey(['id']);
			foreach (['user_id' => 64, 'counter_key' => 64, 'title' => 120, 'kind' => 16, 'icon' => 16, 'color' => 7] as $name => $length) {
				$table->addColumn($name, Types::STRING, ['length' => $length, 'notnull' => true]);
			}
			$table->addColumn('note', Types::TEXT, ['notnull' => true]);
			$table->addColumn('start_date', Types::DATE, ['notnull' => true]);
			foreach (['sort_order', 'extra_days', 'pinned', 'archived', 'reminders'] as $name) {
				$table->addColumn($name, Types::INTEGER, ['notnull' => true]);
			}
			$table->addUniqueIndex(['user_id', 'counter_key'], 'since_user_key');
			$table->addIndex(['reminders', 'archived', 'user_id'], 'since_reminders');
		}
		if (!$schema->hasTable('since_events')) {
			$table = $schema->createTable('since_events');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addColumn('counter_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('occurred_on', Types::DATE, ['notnull' => true]);
			$table->addIndex(['counter_id', 'occurred_on'], 'since_event_dates');
		}
		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$store = new CounterStore($this->db);
		$last = 0;
		do {
			$q = $this->db->getQueryBuilder();
			$rows = $q->select('*')->from('since_books')
				->where($q->expr()->gt('id', $q->createNamedParameter($last)))
				->orderBy('id', 'ASC')->setMaxResults(20)->executeQuery()->fetchAll();
			foreach ($rows as $row) {
				$last = (int)$row['id'];
				if ($row['payload'] === '[]') {
					continue;
				}
				$this->db->beginTransaction();
				try {
					$store->sync($row['user_id'], json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR));
					$q = $this->db->getQueryBuilder();
					$q->update('since_books')->set('payload', $q->createNamedParameter('[]'))
						->where($q->expr()->eq('id', $q->createNamedParameter($last)))->executeStatement();
					$this->db->commit();
				} catch (\Throwable $e) {
					$this->db->rollBack();
					throw $e;
				}
			}
		} while (count($rows) === 20);
	}
}
