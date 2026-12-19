<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version1200Date20261219225000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('since_counters');
		if ($table->hasColumn('display_unit')) {
			return null;
		}
		$table->addColumn('display_unit', Types::STRING, [
			'length' => 8,
			'notnull' => true,
			'default' => 'days',
		]);
		return $schema;
	}
}
