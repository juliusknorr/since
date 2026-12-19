<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\Since\Controller;

use OCA\Since\Book;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\{FrontpageRoute, NoAdminRequired, UserRateLimit};
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

final class BookController extends Controller {
	public function __construct(IRequest $request, private Book $book, private ?string $userId) {
		parent::__construct('since', $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/book')]
	public function index(): JSONResponse {
		$book = $this->book->read($this->userId);
		$book["stats"] = array_map(fn ($item) => \OCA\Since\Calendar::describe($item, $book["today"]), $book["items"]);
		return new JSONResponse($book);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 90, period: 60)]
	#[FrontpageRoute(verb: 'PUT', url: '/book')]
	public function save(int $revision, array $items): JSONResponse {
		try {
			if (!$this->book->save($this->userId, $revision, $items)) {
				return new JSONResponse([], 409);
			}
			return $this->index();
		} catch (\InvalidArgumentException) {
			return new JSONResponse([], 422);
		}
	}
}
