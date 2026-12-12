<?php

/**
 * Syncs the role groups of a person when they sign in.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\User\Events\UserLoggedInEvent;
use Psr\Log\LoggerInterface;
use Override;
use Throwable;

/**
 * At sign-in, puts the person in exactly the role groups of the roles they derive.
 *
 * Runs only once the role groups are seeded and only for an account with a
 * contact person. A failure is logged and never stops the sign-in.
 *
 * Nextcloud raises UserLoggedInEvent for every request an API client signs
 * with basic auth or an app password, not only for an interactive sign-in. The
 * sync looks the contact person up in OpenRegister each time, which made it the
 * largest part of a plain objects-API request. So a sign-in is remembered for a
 * few minutes together with the person's groups, and a sign-in within that
 * window with the same groups skips the sync. A changed group set always syncs
 * again. A changed contact person or role mapping syncs through its own path
 * (GroupHandler, RoleGroupSettings) and the nightly RoleGrantSyncJob covers the
 * rest, so the remembered sign-in never hides a change for longer than that.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
class RoleGrantLoginListener implements IEventListener {

	/**
	 * How long a sign-in is remembered, in seconds.
	 */
	public const SIGN_IN_MEMO_TTL = 300;

	/**
	 * The cache prefix of the remembered sign-ins.
	 */
	private const MEMO_PREFIX = 'stackiq-role-grant-sign-in';

	/**
	 * The remembered sign-ins, null until first used or when no cache is available.
	 *
	 * @var ICache|null
	 */
	private ?ICache $memo = null;

	/**
	 * Constructor.
	 *
	 * @param RoleGrantSync      $roleGrantSync The role sync.
	 * @param RoleGroupMap       $roleGroupMap  Says whether the role groups are seeded.
	 * @param LoggerInterface    $logger        Logs a failed sync.
	 * @param IGroupManager|null $groupManager  Reads the person's groups for the remembered sign-in; null always syncs.
	 * @param ICacheFactory|null $cacheFactory  Holds the remembered sign-ins; null always syncs.
	 */
	public function __construct(
		private readonly RoleGrantSync $roleGrantSync,
		private readonly RoleGroupMap $roleGroupMap,
		private readonly LoggerInterface $logger,
		private readonly ?IGroupManager $groupManager = null,
		private readonly ?ICacheFactory $cacheFactory = null,
	) {
	}//end __construct()

	/**
	 * Sync the signing-in user.
	 *
	 * @param Event $event The event; anything but UserLoggedInEvent is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof UserLoggedInEvent) === false) {
			return;
		}

		$user = $event->getUser();
		try {
			if ($this->roleGroupMap->grantsSeeded() === false) {
				return;
			}

			if ($this->rememberedSignIn(user: $user) === true) {
				return;
			}

			$this->roleGrantSync->syncCatalogueUser(user: $user);
			// After the sync: it may just have added or removed role groups.
			$this->rememberSignIn(user: $user);
		} catch (Throwable $e) {
			$this->logger->warning(
				'RoleGrantLoginListener: role groups not synced at sign-in',
				['username' => $user->getUID(), 'error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Whether this person signed in a moment ago with the same groups.
	 *
	 * @param IUser $user The signing-in user.
	 *
	 * @return bool True when the sync can be skipped.
	 */
	private function rememberedSignIn(IUser $user): bool {
		$memo = $this->memo();
		if ($memo === null) {
			return false;
		}

		$fingerprint = $this->groupFingerprint(user: $user);
		return $fingerprint !== null && $memo->get(self::memoKey(user: $user)) === $fingerprint;
	}//end rememberedSignIn()

	/**
	 * Remember this sign-in with the person's groups as they are now.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return void
	 */
	private function rememberSignIn(IUser $user): void {
		$memo = $this->memo();
		$fingerprint = $this->groupFingerprint(user: $user);
		if ($memo === null || $fingerprint === null) {
			return;
		}

		$memo->set(self::memoKey(user: $user), $fingerprint, self::SIGN_IN_MEMO_TTL);
	}//end rememberSignIn()

	/**
	 * The person's group ids, lower-cased and sorted, as one string.
	 *
	 * @param IUser $user The user.
	 *
	 * @return string|null The fingerprint, or null when the groups cannot be read.
	 */
	private function groupFingerprint(IUser $user): ?string {
		if ($this->groupManager === null) {
			return null;
		}

		$ids = array_map(
			static fn (IGroup $group): string => mb_strtolower($group->getGID()),
			array_values($this->groupManager->getUserGroups($user))
		);
		sort($ids);

		return hash('sha256', implode("\n", $ids));
	}//end groupFingerprint()

	/**
	 * The cache that holds the remembered sign-ins.
	 *
	 * @return ICache|null The cache, or null when none is available.
	 */
	private function memo(): ?ICache {
		if ($this->memo === null && $this->cacheFactory !== null && $this->cacheFactory->isAvailable() === true) {
			$this->memo = $this->cacheFactory->createDistributed(self::MEMO_PREFIX);
		}

		return $this->memo;
	}//end memo()

	/**
	 * The cache key of one person's remembered sign-in.
	 *
	 * @param IUser $user The user.
	 *
	 * @return string The key.
	 */
	private static function memoKey(IUser $user): string {
		return hash('sha256', $user->getUID());
	}//end memoKey()
}//end class
