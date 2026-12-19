<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Since\Controller;

use OCA\Since\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Routes are declared as PHP attributes on the methods, which is the current idiom;
 * appinfo/routes.php still works and is what older apps use.
 *
 * Access is deny-by-default: without #[NoAdminRequired] a route is admin-only, and
 * every route requires a logged-in user unless it carries #[PublicPage].
 */
class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IURLGenerator $urls,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The app's page. #[NoCSRFRequired] is needed because the browser navigates here
	 * directly, without a token; never put it on a state-changing route.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		return new TemplateResponse(Application::APP_ID, 'index');
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/manifest')]
	public function manifest(): JSONResponse {
		$url = $this->urls->linkToRoute('since.page.index');
		return new JSONResponse([
			'name' => 'Since', 'short_name' => 'Since', 'display' => 'standalone',
			'start_url' => $url, 'scope' => $url, 'theme_color' => '#14675f',
			'icons' => [['src' => $this->urls->imagePath('since', 'standalone.svg'), 'type' => 'image/svg+xml', 'sizes' => 'any']],
		]);
	}
}
