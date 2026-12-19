<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since;

final class Calendar {
	private static function shift(\DateTimeImmutable $start, int $months): \DateTimeImmutable {
		$first = $start->modify('first day of this month')->modify("+$months months");
		return $first->modify('+' . (min($start->format('j'), $first->format('t')) - 1) . ' days');
	}

	public static function describe(array $item, string $today): array {
		$utc = new \DateTimeZone('UTC');
		$start = new \DateTimeImmutable(end($item['history']) ?: $item['date'], $utc);
		$now = new \DateTimeImmutable($today, $utc);
		$until = $item['kind'] === 'Until';
		$days = (int)$start->diff($now)->format('%r%a');
		[$a, $b] = $days < 0 ? [$now, $start] : [$start, $now];
		$months = 12 * ($b->format('Y') - $a->format('Y')) + $b->format('n') - $a->format('n');
		if (self::shift($a, $months) > $b) {
			$months--;
		}
		$years = intdiv($months, 12);
		$rest = self::shift($a, $months)->diff($b)->days;
		$detail = sprintf('%dy %dm %dd', $years, $months % 12, $rest);
		$dates = [];
		if ($until) {
			$dates[] = $start;
			$dates[] = $start->modify("-{$item['days']} days");
		} else {
			$dates[] = self::shift($start, 12 * ($years + 1));
			if ($years) {
				$dates[] = self::shift($start, 12 * $years);
			}
			foreach ([7, 30, 100, 365, $item['days']] as $offset) {
				if ($offset && $item['kind'] !== 'Yearly') {
					$dates[] = $start->modify("+$offset days");
				}
			}
		}
		sort($dates);
		$next = null;
		foreach ($dates as $date) {
			if ($date >= $now) {
				$next = $date->format('Y-m-d');
				break;
			}
		}
		return ['days' => $until ? -$days : $days, 'detail' => $detail, 'parts' => ['y' => $years, 'm' => $months % 12, 'd' => $rest], 'next' => $next, 'due' => $next === $today];
	}
}
