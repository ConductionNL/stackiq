<?php

/**
 * Profile Field Mapper for Stackiq
 *
 * Maps a changed Nextcloud account feature to the contactpersoon field it
 * is copied to, for UserChangedContactSyncListener.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Maps a Nextcloud UserChangedEvent feature to a Stackiq contactpersoon field.
 *
 * Nextcloud dispatches UserChangedEvent for displayName, eMailAddress,
 * enabled, quota, managers and avatar. The e-mail address and the display
 * name land on the contact card the contactpersoon links by `contactsUid`,
 * where its identity lives. The e-mail address also lands on the legacy
 * `e-mailadres` field, which is still read as a fallback. The other
 * features are account state, not contact data.
 *
 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 */
class ProfileFieldMapper {

	/**
	 * UserChangedEvent feature to contactpersoon field.
	 *
	 * @var array<string,string>
	 */
	private const FIELD_MAP = [
		'eMailAddress' => 'e-mailadres',
	];

	/**
	 * UserChangedEvent feature to contact card property.
	 *
	 * @var array<string,string>
	 */
	private const CARD_MAP = [
		'eMailAddress' => 'EMAIL',
		'displayName' => 'FN',
	];

	/**
	 * The contactpersoon field a changed account feature is copied to.
	 *
	 * @param string $feature The UserChangedEvent feature.
	 *
	 * @return string|null The contactpersoon field name, or null when the feature is not synced.
	 *
	 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function mapToContactField(string $feature): ?string {
		return self::FIELD_MAP[$feature] ?? null;
	}//end mapToContactField()

	/**
	 * The contact card property a changed account feature is written to.
	 *
	 * @param string $feature The UserChangedEvent feature.
	 *
	 * @return string|null The vCard property, or null when the card is not synced for the feature.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function mapToCardProperty(string $feature): ?string {
		return self::CARD_MAP[$feature] ?? null;
	}//end mapToCardProperty()
}//end class
