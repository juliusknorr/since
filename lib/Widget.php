<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
namespace OCA\Since;

final class Widget implements \OCP\Dashboard\IWidget {
	public function __construct(private \OCP\IURLGenerator $urls) {}
	public function getId(): string { return 'since'; }
	public function getTitle(): string { return 'Since'; }
	public function getOrder(): int { return 40; }
	public function getIconClass(): string { return 'icon-calendar-dark'; }
	public function getUrl(): string { return $this->urls->linkToRoute('since.page.index'); }
	public function load(): void { \OCP\Util::addScript('since', 'since-dashboard'); }
}
