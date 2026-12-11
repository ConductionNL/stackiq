<?php

/**
 * Profile contact sync run.
 *
 * The state of one sync of a Nextcloud account change onto its contactpersoon,
 * built and read only by UserChangedContactSyncListener.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\User\Events\UserChangedEvent;
use Psr\Log\LoggerInterface;

/**
 * One account-to-contactpersoon sync: the change, where its contactpersoon lives and what is patched.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 */
final class ProfileContactSync {

	/**
	 * The account change being synced.
	 *
	 * @var UserChangedEvent
	 */
	public UserChangedEvent $event;

	/**
	 * The OpenRegister object service the contactpersoon is read and stored with.
	 *
	 * @var ObjectServiceInterface
	 */
	public ObjectServiceInterface $objectService;

	/**
	 * The contactpersoon field the changed feature maps to, or '' when no field is patched.
	 *
	 * @var string
	 */
	public string $contactField = '';

	/**
	 * The contact card property the changed feature maps to, or '' when the card is not synced.
	 *
	 * @var string
	 */
	public string $cardProperty = '';

	/**
	 * The logger of the sync.
	 *
	 * @var LoggerInterface
	 */
	public LoggerInterface $logger;

	/**
	 * The Nextcloud user id of the change.
	 *
	 * @var string
	 */
	public string $userId = '';

	/**
	 * The voorzieningen configuration, with the register and contactpersoon schema.
	 *
	 * @var array<string, mixed>
	 */
	public array $voorzieningenConfig = [];

	/**
	 * The current data of the contactpersoon found.
	 *
	 * @var array<string, mixed>
	 */
	public array $contactData = [];

	/**
	 * The fields to patch onto the contactpersoon.
	 *
	 * @var array<string, mixed>
	 */
	public array $patch = [];

	/**
	 * The configured register.
	 *
	 * @return mixed The register, or '' when not configured.
	 */
	public function register(): mixed {
		return ($this->voorzieningenConfig['register'] ?? '');
	}//end register()

	/**
	 * The configured contactpersoon schema.
	 *
	 * @return mixed The schema, or '' when not configured.
	 */
	public function schema(): mixed {
		return ($this->voorzieningenConfig['contactpersoon_schema'] ?? '');
	}//end schema()

	/**
	 * The @self register/schema filter of the contactpersoon searches.
	 *
	 * @return array{register: int, schema: int}
	 */
	public function selfQuery(): array {
		return [
			'register' => (int)$this->register(),
			'schema' => (int)$this->schema(),
		];
	}//end selfQuery()

	/**
	 * The new value of the change, or '' when it is not a string.
	 *
	 * @return string The new value.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function newValue(): string {
		$value = $this->event->getValue();
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end newValue()

	/**
	 * The previous value of the change, or null when it is not a string.
	 *
	 * @return string|null The previous value.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function previousValue(): ?string {
		$value = $this->event->getOldValue();
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end previousValue()

	/**
	 * The trimmed `contactsUid` of the contact data, or '' when it links no card.
	 *
	 * @return string The contact UID.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function contactsUid(): string {
		$uid = ($this->contactData['contactsUid'] ?? null);
		if (is_string($uid) === false) {
			return '';
		}

		return trim($uid);
	}//end contactsUid()

	/**
	 * The addresses the e-mail fallback tries, distinct and non-empty.
	 *
	 * On an e-mail change the contactpersoon still carries the previous
	 * address, so that one is tried first. Then the account's current
	 * address, then the user id, which may itself be an address.
	 *
	 * @return array<int, string> The candidates in the order they are tried.
	 */
	public function emailCandidates(): array {
		$previous = null;
		if ($this->event->getFeature() === 'eMailAddress' && is_string($this->event->getOldValue()) === true) {
			$previous = $this->event->getOldValue();
		}

		return array_values(
			array_filter(
				array_unique([$previous, $this->event->getUser()->getEMailAddress(), $this->userId]),
				static fn ($candidate): bool => is_string($candidate) === true && $candidate !== ''
			)
		);
	}//end emailCandidates()
}//end class
