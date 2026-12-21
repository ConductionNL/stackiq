<?php

/**
 * OrganizationSyncService: how the contact persons of one organisation are
 * looked up, and that a failing registration mail does not stop the sync.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/organization-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Contact lookup and the registration mail guard.
 */
#[CoversClass(OrganizationSyncService::class)]
final class OrganizationSyncContactLookupTest extends TestCase {

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var SymfonyEmailService&MockObject
	 */
	private SymfonyEmailService $mail;

	/**
	 * Logged calls as [level, message, context].
	 *
	 * @var list<array{0: string, 1: string, 2: array}>
	 */
	private array $logs = [];

	/**
	 * Build the service.
	 *
	 * @return OrganizationSyncService
	 */
	private function service(): OrganizationSyncService {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->mail    = $this->createMock(SymfonyEmailService::class);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context = []) use ($level): void {
					$this->logs[] = [$level, (string) $message, $context];
				}
			);
		}

		return new OrganizationSyncService(
			$this->createMock(OrganisatieService::class),
			$this->createMock(ContactpersoonService::class),
			$this->mail,
			$this->createMock(IAppConfig::class),
			$logger,
			$this->createMock(RegisterConfigReaderInterface::class),
			$this->createMock(IDBConnection::class),
			$this->createMock(ContactPersonHandler::class),
			$this->createMock(ContainerInterface::class),
			$this->objects,
			$this->createMock(OrganisationMapper::class),
		);
	}

	/**
	 * Invoke a private method.
	 *
	 * @param OrganizationSyncService $service The service.
	 * @param string                  $method  The method.
	 * @param array<string, mixed>    $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(OrganizationSyncService $service, string $method, array $args): mixed {
		return (new ReflectionMethod($service, $method))->invokeArgs($service, $args);
	}

	/**
	 * The contact persons are searched in the contact schema by organisation,
	 * at most 500, without RBAC or multitenancy (the sync runs as the system).
	 *
	 * @return void
	 */
	public function testContactPersonsAreSearchedByOrganisationInTheContactSchema(): void {
		$service  = $this->service();
		$contacts = [['id' => 'c1'], ['id' => 'c2']];
		$this->objects->expects($this->once())->method('searchObjects')->with(
			['@self' => ['register' => 4, 'schema' => 9], 'organization' => 'org-1', '_limit' => 500],
			false,
			false
		)->willReturn($contacts);

		$result = $this->call($service, 'getContactPersonsForOrganisation', ['parts' => ['organisationId' => 'org-1', 'register' => '4', 'contactSchema' => '9']]);

		$this->assertSame($contacts, $result);
	}

	/**
	 * Without a contact schema nothing is searched.
	 *
	 * @return void
	 */
	public function testWithoutAContactSchemaNothingIsSearched(): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertSame([], $this->call($service, 'getContactPersonsForOrganisation', ['parts' => ['organisationId' => 'org-1', 'register' => '4', 'contactSchema' => '']]));
	}

	/**
	 * A failing search is logged as an error and yields no contact persons.
	 *
	 * @return void
	 */
	public function testAFailingSearchYieldsNoContactPersons(): void {
		$service = $this->service();
		$this->objects->method('searchObjects')->willThrowException(new \RuntimeException('index offline'));

		$this->assertSame([], $this->call($service, 'getContactPersonsForOrganisation', ['parts' => ['organisationId' => 'org-1', 'register' => '4', 'contactSchema' => '9']]));

		$errors = array_values(array_filter($this->logs, static fn (array $log): bool => $log[0] === 'error'));
		$this->assertCount(1, $errors);
		$this->assertSame('OrganizationSyncService: Failed to get contact persons', $errors[0][1]);
		$this->assertSame(['org-1', '4', '9'], [$errors[0][2]['organisatieId'], $errors[0][2]['register'], $errors[0][2]['schema']]);
	}

	/**
	 * The registration mail's own answer is passed on.
	 *
	 * @return void
	 */
	public function testTheRegistrationMailAnswerIsPassedOn(): void {
		$service = $this->service();
		$this->mail->expects($this->once())->method('sendOrganizationRegistrationEmail')->with(['id' => 'org-1'])->willReturn(true);

		$this->assertTrue($this->call($service, 'sendOrganizationRegistrationEmail', ['organizationData' => ['id' => 'org-1']]));
	}

	/**
	 * A throwing registration mail is logged as a warning and answers false.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationMailAnswersFalse(): void {
		$service = $this->service();
		$this->mail->method('sendOrganizationRegistrationEmail')->willThrowException(new \RuntimeException('smtp down'));

		$this->assertFalse($this->call($service, 'sendOrganizationRegistrationEmail', ['organizationData' => ['id' => 'org-1', 'name' => 'Gemeente Zuidwaard']]));
		$this->assertSame(
			[['warning', 'OrganizationSyncService: Organization registration email failed', ['organizationId' => 'org-1', 'organizationName' => 'Gemeente Zuidwaard', 'error' => 'smtp down']]],
			$this->logs
		);
	}

	/**
	 * Without id or name the warning says unknown.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationMailWithoutIdOrNameIsLoggedAsUnknown(): void {
		$service = $this->service();
		$this->mail->method('sendOrganizationRegistrationEmail')->willThrowException(new \RuntimeException('smtp down'));

		$this->assertFalse($this->call($service, 'sendOrganizationRegistrationEmail', ['organizationData' => []]));
		$this->assertSame(['organizationId' => 'unknown', 'organizationName' => 'unknown', 'error' => 'smtp down'], $this->logs[0][2]);
	}
}
