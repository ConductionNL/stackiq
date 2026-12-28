<?php

/**
 * Tests for the parts of OrganizationSyncService::processNestedContactPersons()
 * the inline-contact tests leave open: contacts given as uuid references, a
 * missing voorzieningen config, a reference that resolves to nothing, and an
 * organisatie that cannot be read.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organization-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins how nested contact persons given by reference are resolved.
 */
#[CoversClass(\OCA\Stackiq\Service\OrganizationSyncService::class)]
final class OrganizationSyncNestedContactReferencesTest extends TestCase {

	/**
	 * Every log line as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * The ids the object service was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $found = [];

	/**
	 * Run the nested contact processing.
	 *
	 * @param array<string, mixed>                       $organisatieData The organisatie object data.
	 * @param array<string, mixed>                       $config          The voorzieningen config.
	 * @param array<string, ObjectEntityInterface|null> $references      What each referenced uuid resolves to.
	 * @param \Throwable|null                            $readFailure     What reading the organisatie throws.
	 *
	 * @return array<string, mixed> The statistics after the run.
	 */
	private function process(
		array $organisatieData,
		array $config=['register' => 'reg', 'contactpersoon_schema' => 'contact'],
		array $references=[],
		?\Throwable $readFailure=null
	): array {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning', 'error', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context=[]): void {
					$this->logged[] = [(string)$message, $context];
				}
			);
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($references) {
				$seenBefore = in_array($id, $this->found, true);
				$this->found[] = $id;
				$this->assertSame('reg', $options->register);
				$this->assertSame('contact', $options->schema);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				if ($seenBefore === true || array_key_exists($id, $references) === false) {
					// Past the reference lookup is not under test.
					throw new \RuntimeException('not under test');
				}

				return $references[$id];
			}
		);
		$objectService->method('saveObject')->willThrowException(new \RuntimeException('not under test'));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(IUserManager::class));
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->method($this->anything())->willThrowException(new \RuntimeException('not under test'));

		$reflection = new \ReflectionClass(OrganizationSyncService::class);
		$service = $reflection->newInstanceWithoutConstructor();
		$properties = [
			'logger' => $logger,
			'settingsService' => $settings,
			'container' => $container,
			'objectService' => $objectService,
			'organisationMapper' => $mapper,
			'contactpersonHandler' => $this->createMock(ContactPersonHandler::class),
		];
		foreach ($properties as $name => $value) {
			$reflection->getProperty($name)->setValue($service, $value);
		}

		$organisatie = $this->createMock(ObjectEntity::class);
		if ($readFailure !== null) {
			$organisatie->method('getObject')->willThrowException($readFailure);
		} else {
			$organisatie->method('getObject')->willReturn($organisatieData);
		}

		$organisatie->method('getUuid')->willReturn('o-1');

		$organisation = new Organisation();
		$organisation->setUuid('o-1');

		$stats = ['errors' => [], 'contactPersonsProcessed' => 0, 'usersCreated' => 0, 'usersUpdated' => 0, 'contactPersonsCreated' => 0];
		(new \ReflectionMethod(OrganizationSyncService::class, 'processNestedContactPersons'))
			->invokeArgs($service, [['object' => $organisatie, 'entity' => $organisation], &$stats]);
		return $stats;
	}//end process()

	/**
	 * The context of the first log line with this message, or null.
	 *
	 * @param string $message The log message.
	 *
	 * @return array<string, mixed>|null
	 */
	private function logContext(string $message): ?array {
		foreach ($this->logged as [$line, $context]) {
			if ($line === $message) {
				return $context;
			}
		}

		return null;
	}//end logContext()

	/**
	 * A contact person object.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function contact(string $uuid, array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end contact()

	/**
	 * An organisatie without contact persons processes nothing.
	 *
	 * @return void
	 */
	public function testAnOrganisatieWithoutContactPersonsProcessesNothing(): void {
		$stats = $this->process(['naam' => 'Gemeente Zuiddrecht']);

		$this->assertSame([], $this->found);
		$this->assertSame([], $stats['errors']);
		$this->assertNotNull($this->logContext('[FLOW] No nested contact persons found in organization'));
	}//end testAnOrganisatieWithoutContactPersonsProcessesNothing()

	/**
	 * Without a register or contact schema the contact persons are left alone.
	 *
	 * @return void
	 */
	public function testWithoutTheVoorzieningenConfigNothingIsProcessed(): void {
		$stats = $this->process(['contactpersonen' => ['c-1']], ['register' => 'reg']);

		$this->assertSame([], $this->found);
		$this->assertSame([], $stats['errors']);
		$this->assertSame(
			['organizationId' => 'o-1', 'register' => 'reg', 'contactSchema' => ''],
			$this->logContext('[FLOW] Contact person processing skipped - configuration missing')
		);
	}//end testWithoutTheVoorzieningenConfigNothingIsProcessed()

	/**
	 * A reference that resolves to nothing is skipped and the next one still runs.
	 *
	 * @return void
	 */
	public function testAReferenceThatResolvesToNothingIsSkipped(): void {
		$stats = $this->process(
			['contactPersons' => ['c-missing', 'c-2']],
			['register' => 'reg', 'contactpersoon_schema' => 'contact'],
			['c-missing' => null, 'c-2' => null]
		);

		$this->assertSame(['c-missing', 'c-2'], $this->found);
		$this->assertSame([], $stats['errors']);
		$this->assertSame(
			['organizationId' => 'o-1', 'contactUuid' => 'c-missing'],
			$this->logContext('[FLOW] Contact person not found by UUID')
		);
		$this->assertNull($this->logContext('[FLOW] Processing nested contact person'));
	}//end testAReferenceThatResolvesToNothingIsSkipped()

	/**
	 * A reference is resolved to its object's data, which carries the object's
	 * uuid as id, and is then processed.
	 *
	 * @return void
	 */
	public function testAReferenceIsResolvedToItsObjectAndProcessed(): void {
		$this->process(
			['contactpersonen' => ['c-1']],
			['register' => 'reg', 'contactpersoon_schema' => 'contact'],
			['c-1' => $this->contact('c-1', ['e-mailadres' => 'anna@example.org'])]
		);

		$this->assertSame('c-1', $this->found[0]);
		$this->assertSame(
			['organizationId' => 'o-1', 'contactIndex' => 0, 'contactEmail' => 'anna@example.org'],
			$this->logContext('[FLOW] Processing nested contact person')
		);
		// The resolved id is what the existing-contact lookup asks for next.
		$this->assertSame(['c-1', 'c-1'], $this->found);
	}//end testAReferenceIsResolvedToItsObjectAndProcessed()

	/**
	 * A resolved object that names its own id keeps it.
	 *
	 * @return void
	 */
	public function testAResolvedObjectKeepsItsOwnId(): void {
		$this->process(
			['contactpersonen' => ['c-1']],
			['register' => 'reg', 'contactpersoon_schema' => 'contact'],
			['c-1' => $this->contact('c-1', ['id' => 'c-own', 'email' => 'bram@example.org'])]
		);

		$this->assertSame(['c-1', 'c-own'], $this->found);
	}//end testAResolvedObjectKeepsItsOwnId()

	/**
	 * A failing reference lookup is recorded against its index.
	 *
	 * @return void
	 */
	public function testAFailingReferenceLookupIsRecorded(): void {
		$stats = $this->process(['contactpersonen' => ['c-broken']]);

		$this->assertSame(['Contact person 0: not under test'], $stats['errors']);
	}//end testAFailingReferenceLookupIsRecorded()

	/**
	 * An organisatie that cannot be read is recorded as a whole.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrganisatieIsRecorded(): void {
		$stats = $this->process([], readFailure: new \RuntimeException('object corrupt'));

		$this->assertSame(['Failed to process nested contact persons: object corrupt'], $stats['errors']);
	}//end testAnUnreadableOrganisatieIsRecorded()
}//end class
