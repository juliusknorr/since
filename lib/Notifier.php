<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since;

use OCP\Notification\{INotification, INotifier, UnknownNotificationException};

final class Notifier implements INotifier {
	public function __construct(private \OCP\IURLGenerator $urls, private \OCP\L10N\IFactory $languages) {}
	public function getID(): string { return 'since'; }
	public function getName(): string { return 'Since'; }

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== 'since' || $notification->getSubject() !== 'milestone') {
			throw new UnknownNotificationException();
		}
		$l = $this->languages->get('since', $languageCode);
		return $notification->setParsedSubject($l->t('Milestone for %s on %s', $notification->getSubjectParameters()))
			->setLink($this->urls->linkToRouteAbsolute('since.page.index'))
			->setIcon($this->urls->getAbsoluteURL($this->urls->imagePath('since', 'app.svg')));
	}
}
