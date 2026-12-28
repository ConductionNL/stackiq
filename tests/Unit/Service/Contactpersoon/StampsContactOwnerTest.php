<?php

/**
 * Unit tests for the StampsContactOwner trait: owner and organisation stamping.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Contactpersoon;

use OCA\Stackiq\Service\Contactpersoon\StampsContactOwner;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that the owner and organisation of a contactpersoon are stamped on the object and its @self block.
 */
class StampsContactOwnerTest extends TestCase {

	/**
	 * A host of the trait with a recording logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object The host.
	 */
	private function host(LoggerInterface $logger): object {
		return new class($logger) {
			use StampsContactOwner;

			public function __construct(private readonly LoggerInterface $logger) {
			}

			private function normalizeContactDataTypes(array $data): array {
				return $data;
			}

			public function stamp(object $contact, string $uid): array {
				return $this->stampOwnerMetadata(contactObject: $contact, userUID: $uid);
			}

			public function organisation(array $data): mixed {
				return $this->organisationOf(data: $data);
			}
		};
	}//end host()

	/**
	 * A contact entity double that records what is set on it.
	 *
	 * @param array $data The object data.
	 *
	 * @return object The contact.
	 */
	private function contact(array $data): object {
		return new class($data) {
			public ?string $organisation = null;

			public ?string $owner = null;

			public function __construct(private array $data) {
			}

			public function getObject(): array {
				return $this->data;
			}

			public function setObject(array $data): void {
				$this->data = $data;
			}

			public function getUuid(): string {
				return 'contact-1';
			}

			public function setOrganisation(string $uuid): void {
				$this->organisation = $uuid;
			}

			public function setOwner(string $uid): void {
				$this->owner = $uid;
			}
		};
	}//end contact()

	public function testOrganisationOfPrefersTheBritishSpellingThenTheAmerican(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));

		$this->assertSame('a', $host->organisation(['organisation' => 'a', 'organization' => 'b']));
		$this->assertSame('b', $host->organisation(['organization' => 'b']));
		$this->assertSame('', $host->organisation([]));
	}//end testOrganisationOfPrefersTheBritishSpellingThenTheAmerican()

	public function testStampWritesOwnerAndOrganisationToTheObjectAndSelfBlock(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains('Setting @self.organisation'),
			['contactId' => 'contact-1', 'organizationUuid' => 'org-9']
		);
		$logger->expects($this->never())->method('warning');
		$contact = $this->contact(['name' => 'Jan', 'organisation' => 'org-9', '@self' => ['keep' => 1]]);

		$self = $this->host($logger)->stamp($contact, 'alice');

		$this->assertSame(['keep' => 1, 'owner' => 'alice', 'organisation' => 'org-9'], $self);
		$this->assertSame($self, $contact->getObject()['@self']);
		$this->assertSame('alice', $contact->owner);
		$this->assertSame('org-9', $contact->organisation);
	}//end testStampWritesOwnerAndOrganisationToTheObjectAndSelfBlock()

	public function testStampWithoutAnOrganisationWarnsAndLeavesTheEntityOrganisationAlone(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('No organization UUID'),
			$this->arrayHasKey('contactId')
		);
		$logger->expects($this->never())->method('info');
		$contact = $this->contact(['name' => 'Jan']);

		$self = $this->host($logger)->stamp($contact, 'bob');

		$this->assertSame(['owner' => 'bob'], $self);
		$this->assertNull($contact->organisation);
		$this->assertSame('bob', $contact->owner);
	}//end testStampWithoutAnOrganisationWarnsAndLeavesTheEntityOrganisationAlone()
}//end class
