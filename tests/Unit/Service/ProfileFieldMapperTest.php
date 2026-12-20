<?php

/**
 * ProfileFieldMapper maps the UserChangedEvent features that have a contactpersoon field and no others.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ProfileFieldMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProfileFieldMapper.
 */
#[CoversClass(ProfileFieldMapper::class)]
class ProfileFieldMapperTest extends TestCase {
	/**
	 * The account e-mail address lands in the contactpersoon's e-mailadres.
	 *
	 * @return void
	 */
	public function testTheEmailAddressMapsToEMailadres(): void {
		self::assertSame('e-mailadres', (new ProfileFieldMapper())->mapToContactField(feature: 'eMailAddress'));
	}

	/**
	 * Every other feature Nextcloud dispatches, and the keys of the retired
	 * OpenRegister profile event, are not synced.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unmappedFeatureProvider(): array {
		return [
			'displayName'          => ['displayName'],
			'enabled'              => ['enabled'],
			'quota'                => ['quota'],
			'managers'             => ['managers'],
			'avatar'               => ['avatar'],
			'retired firstName'    => ['firstName'],
			'retired middleName'   => ['middleName'],
			'retired lastName'     => ['lastName'],
			'retired role'         => ['role'],
			'retired email key'    => ['email'],
		];
	}

	/**
	 * An unmapped feature maps to nothing.
	 *
	 * @param string $feature The feature.
	 *
	 * @return void
	 */
	#[DataProvider('unmappedFeatureProvider')]
	public function testAnUnmappedFeatureMapsToNothing(string $feature): void {
		self::assertNull((new ProfileFieldMapper())->mapToContactField(feature: $feature));
	}

	/**
	 * The card property a changed feature is written to: e-mail and display
	 * name are synced to the vCard, anything else is not.
	 *
	 * @return void
	 */
	public function testTheCardPropertyOfAChangedFeature(): void {
		$mapper = new ProfileFieldMapper();
		self::assertSame('EMAIL', $mapper->mapToCardProperty(feature: 'eMailAddress'));
		self::assertSame('FN', $mapper->mapToCardProperty(feature: 'displayName'));
		self::assertNull($mapper->mapToCardProperty(feature: 'avatar'));
	}
}
