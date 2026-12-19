<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Since\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Schema migration. The class name encodes the app version it belongs to and a
 * timestamp: Version<version-without-dots>Date<YmdHis>. Nextcloud runs pending
 * migrations when the app is enabled or upgraded, and remembers each executed step in
 * oc_migrations, so editing an executed step does nothing: add a new file instead.
 *
 * Migrations must be idempotent: always guard with hasTable()/hasColumn(), because
 * the step can run again on a database that already has the change.
 */
class Version1000Date20261219192930 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('since_books')) {
			return null;
		}

		$table = $schema->createTable('since_books');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
		]);
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('payload', Types::TEXT, ['notnull' => true]);
		$table->addColumn('revision', Types::INTEGER, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id'], 'since_owner');
		return $schema;
	}
}
