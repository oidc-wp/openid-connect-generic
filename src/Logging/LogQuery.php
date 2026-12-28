<?php
/**
 * Log query.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

/**
 * Which entries to read, and which page of them, so the repository's callers never build SQL.
 *
 * @internal
 */
final class LogQuery {

	/**
	 * Set up the query.
	 *
	 * @param string|null $type     Only entries of this type.
	 * @param int|null    $userId   Only entries for this user.
	 * @param string|null $search   Only entries whose data or URI contains this text.
	 * @param int         $page     The page to read, from 1.
	 * @param int         $perPage  How many entries a page holds.
	 * @param bool        $newestFirst Whether the newest entries come first.
	 */
	public function __construct(
		public readonly ?string $type = null,
		public readonly ?int $userId = null,
		public readonly ?string $search = null,
		public readonly int $page = 1,
		public readonly int $perPage = 20,
		public readonly bool $newestFirst = true,
	) {
	}
}
