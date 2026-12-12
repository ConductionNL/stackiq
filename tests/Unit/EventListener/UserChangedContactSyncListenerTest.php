<?php

/**
 * What UserChangedContactSyncListener does with Nextcloud account changes.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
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

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\EventListener\ProfileContactSync;
use OCA\Stackiq\EventListener\UserChangedContactSyncListener;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\ContactCardUpdater;
use OCA\Stackiq\Service\ProfileFieldMapper;
use OCA\Stackiq\Service\SettingsService;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\User\Events\UserChangedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for UserChangedContactSyncListener.
 */
#[CoversClass(UserChangedContactSyncListener::class)]
#[UsesClass(ProfileFieldMapper::class)]
#[UsesClass(ProfileContactSync::class)]
final class UserChangedContactSyncListenerTest extends TestCase {

	/**
	 * Log lines as [level, message, context].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * Every searchObjects query, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $searches = [];

	/**
	 * Every saveObject call as [object, options].
	 *
	 * @var list<array{0: array<string, mixed>, 1: ObjectSaveOptions}>
	 */
	private array $saved = [];

	/**
	 * Every id asked of the container, in order.
	 *
	 * @var list<string>
	 */
	private array $resolved = [];

	/**
	 * Every card update call as [uid, property, value, previous].
	 *
	 * @var list<array{0: string, 1: string, 2: string, 3: ?string}>
	 */
	private array $cards = [];

	/**
	 * A contacts service that records card updates, or throws the given failure.
	 *
	 * @param \Throwable|null $failure The failure to throw.
	 *
	 * @return ContactCardUpdater
	 */
	private function contacts(?\Throwable $failure = null): ContactCardUpdater {
		$contacts = $this->createMock(ContactCardUpdater::class);
		$contacts->method('update')->willReturnCallback(
			function (string $uid, string $property, string $value, ?string $previous = null) use ($failure): bool {
				if ($failure !== null) {
					throw $failure;
				}

				$this->cards[] = [$uid, $property, $value, $previous];
				return true;
			}
		);
		return $contacts;
	}

	/**
	 * A logger that records every line.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logged = &$this->logged;
		return new class($logged) extends AbstractLogger {
			/**
			 * Build the logger.
			 *
			 * @param array $logged The shared log.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * Record one line.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = [(string) $level, (string) $message, $context];
			}
		};
	}

	/**
	 * A contactpersoon double.
	 *
	 * @param array<string, mixed> $data The stored data.
	 * @param string               $uuid The uuid.
	 *
	 * @return ObjectEntityInterface
	 */
	private function contact(array $data, string $uuid): ObjectEntityInterface {
		$contact = $this->createMock(ObjectEntityInterface::class);
		$contact->method('getObject')->willReturn($data);
		$contact->method('getUuid')->willReturn($uuid);
		$contact->method('getRegister')->willReturn('7');
		$contact->method('getSchema')->willReturn('8');
		return $contact;
	}

	/**
	 * An object service whose username search and `_search` searches answer as given.
	 *
	 * @param array                $byUsername The username search result.
	 * @param array<string, array> $bySearch   The `_search` results per address.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(array $byUsername, array $bySearch = []): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query, bool $_rbac, bool $_multitenancy) use ($byUsername, $bySearch) {
				$this->searches[] = $query + ['_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				if (isset($query['username']) === true) {
					return $byUsername;
				}

				return ($bySearch[$query['_search']] ?? []);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) {
				$this->saved[] = [$object, $options];
				return $this->contact(data: $object, uuid: (string) $options->uuid);
			}
		);
		return $objects;
	}

	/**
	 * A container serving the logger, the settings and the object service; a Throwable is thrown.
	 *
	 * @param array<string, mixed> $services The services by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services) {
				$this->resolved[] = $id;
				if (array_key_exists($id, $services) === false) {
					throw new RuntimeException('no ' . $id);
				}

				if ($services[$id] instanceof \Throwable) {
					throw $services[$id];
				}

				return $services[$id];
			}
		);
		return $container;
	}

	/**
	 * The settings service with the given voorzieningen configuration.
	 *
	 * @param array<string, mixed> $config The configuration.
	 *
	 * @return SettingsService
	 */
	private function settings(array $config = ['register' => '7', 'contactpersoon_schema' => '8']): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);
		return $settings;
	}

	/**
	 * The full set of services for a sync over the given object service.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 *
	 * @return array<string, mixed>
	 */
	private function services(ObjectServiceInterface $objects, ?ContactCardUpdater $contacts = null): array {
		return [
			LoggerInterface::class => $this->logger(),
			SettingsServiceInterface::class => $this->settings(),
			ObjectServiceInterface::class => $objects,
			ContactCardUpdater::class => ($contacts ?? $this->contacts()),
		];
	}

	/**
	 * An account change of user alice, whose current address is new@example.com.
	 *
	 * @param string $feature  The feature.
	 * @param mixed  $value    The new value.
	 * @param mixed  $oldValue The previous value.
	 *
	 * @return UserChangedEvent
	 */
	private function event(string $feature, mixed $value = 'new@example.com', mixed $oldValue = 'old@example.com'): UserChangedEvent {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getEMailAddress')->willReturn('new@example.com');
		return new UserChangedEvent($user, $feature, $value, $oldValue);
	}

	/**
	 * Run the listener over the given container.
	 *
	 * @param ContainerInterface $container The container.
	 * @param Event              $event     The event.
	 *
	 * @return void
	 */
	private function handle(ContainerInterface $container, Event $event): void {
		(new UserChangedContactSyncListener(container: $container, fieldMapper: new ProfileFieldMapper()))->handle($event);
	}

	/**
	 * Another event type is ignored without touching the container.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$this->handle(container: $this->container(services: []), event: new Event());

		self::assertSame([], $this->resolved);
	}

	/**
	 * The account features that have no contactpersoon field.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function unmappedFeatureProvider(): array {
		return [
			'enabled'     => ['enabled', false],
			'quota'       => ['quota', '5 GB'],
			'managers'    => ['managers', ['bob']],
			'avatar'      => ['avatar', ''],
		];
	}

	/**
	 * An unmapped feature returns before any service is resolved, so it never logs or writes.
	 *
	 * @param string $feature The feature.
	 * @param mixed  $value   The new value.
	 *
	 * @return void
	 */
	#[DataProvider('unmappedFeatureProvider')]
	public function testAnUnmappedFeatureResolvesNothing(string $feature, mixed $value): void {
		$this->handle(container: $this->container(services: []), event: $this->event(feature: $feature, value: $value, oldValue: null));

		self::assertSame([], $this->resolved);
		self::assertSame([], $this->logged);
	}

	/**
	 * A contactpersoon found by username gets the new address and keeps every other field.
	 *
	 * @return void
	 */
	public function testANewAddressIsPatchedOntoTheContactFoundByUsername(): void {
		$stored  = ['username' => 'alice', 'e-mailadres' => 'old@example.com', 'role' => 'Beheerder', 'contactsUid' => 'c-1'];
		$objects = $this->objects(byUsername: [$this->contact(data: $stored, uuid: 'cp-1')]);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress'));

		self::assertSame(
			[['@self' => ['register' => 7, 'schema' => 8], 'username' => 'alice', '_limit' => 5, '_rbac' => false, '_multitenancy' => true]],
			$this->searches
		);
		self::assertCount(1, $this->saved);
		[$object, $options] = $this->saved[0];
		self::assertSame(['username' => 'alice', 'e-mailadres' => 'new@example.com', 'role' => 'Beheerder', 'contactsUid' => 'c-1'], $object);
		self::assertSame('cp-1', $options->uuid);
		self::assertSame('7', $options->target->register);
		self::assertSame('8', $options->target->schema);
		self::assertTrue($options->policy->silent);
		self::assertFalse($options->policy->validation);
		self::assertSame(
			['info', '[UserChangedContactSyncListener] Successfully synced account change to contactpersoon', ['userId' => 'alice', 'contactpersoonId' => 'cp-1', 'patchedFields' => ['e-mailadres']]],
			$this->logged[array_key_last($this->logged)]
		);
	}

	/**
	 * Without a username match the contact still carrying the previous address
	 * is found, patched, and gets the username backfilled.
	 *
	 * @return void
	 */
	public function testTheEmailFallbackFindsTheContactByThePreviousAddress(): void {
		$stored  = ['e-mailadres' => 'OLD@example.com', 'role' => 'Beheerder'];
		$objects = $this->objects(
			byUsername: [],
			bySearch: ['old@example.com' => [$this->contact(data: ['e-mailadres' => 'someone-else@example.com'], uuid: 'cp-x'), $this->contact(data: $stored, uuid: 'cp-2')]]
		);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress'));

		self::assertSame('old@example.com', $this->searches[1]['_search']);
		self::assertCount(2, $this->searches, 'the first matching candidate ends the search');
		self::assertCount(1, $this->saved);
		self::assertSame('cp-2', $this->saved[0][1]->uuid);
		self::assertSame(['e-mailadres' => 'new@example.com', 'role' => 'Beheerder', 'username' => 'alice'], $this->saved[0][0]);
	}

	/**
	 * A removed address is stored as an empty string.
	 *
	 * @return void
	 */
	public function testARemovedAddressIsStoredEmpty(): void {
		$objects = $this->objects(byUsername: [$this->contact(data: ['username' => 'alice', 'e-mailadres' => 'old@example.com'], uuid: 'cp-1')]);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress', value: ''));

		self::assertSame(['username' => 'alice', 'e-mailadres' => ''], $this->saved[0][0]);
	}

	/**
	 * Without any matching contactpersoon nothing is written and the miss is logged.
	 *
	 * @return void
	 */
	public function testNoContactPersonWritesNothing(): void {
		$objects = $this->objects(byUsername: []);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress'));

		self::assertSame([], $this->saved);
		self::assertSame(
			['old@example.com', 'new@example.com', 'alice'],
			array_column(array_slice($this->searches, 1), '_search')
		);
		self::assertSame(
			['info', '[UserChangedContactSyncListener] No contactpersoon found for user', ['userId' => 'alice', 'register' => '7', 'schema' => '8']],
			$this->logged[array_key_last($this->logged)]
		);
	}

	/**
	 * A missing voorzieningen configuration stops the sync before OpenRegister is resolved.
	 *
	 * @return void
	 */
	public function testAMissingConfigurationStopsBeforeOpenRegister(): void {
		$container = $this->container(services: [LoggerInterface::class => $this->logger(), SettingsServiceInterface::class => $this->settings(config: [])]);

		$this->handle(container: $container, event: $this->event(feature: 'eMailAddress'));

		self::assertNotContains(ObjectServiceInterface::class, $this->resolved);
		self::assertSame(
			['warning', '[UserChangedContactSyncListener] Voorzieningen config missing register or contactpersoon_schema', []],
			$this->logged[array_key_last($this->logged)]
		);
	}

	/**
	 * When OpenRegister cannot be resolved the failure is logged, not thrown into the account change.
	 *
	 * @return void
	 */
	public function testAMissingOpenRegisterIsLoggedNotThrown(): void {
		$container = $this->container(
			services: [
				LoggerInterface::class => $this->logger(),
				SettingsServiceInterface::class => $this->settings(),
				ObjectServiceInterface::class => new \Error('OpenRegister is disabled'),
			]
		);

		$this->handle(container: $container, event: $this->event(feature: 'eMailAddress'));

		$error = $this->logged[array_key_last($this->logged)];
		self::assertSame('error', $error[0]);
		self::assertSame('[UserChangedContactSyncListener] Error syncing account change to contactpersoon', $error[1]);
		self::assertSame('alice', $error[2]['userId']);
		self::assertSame('eMailAddress', $error[2]['feature']);
		self::assertSame('OpenRegister is disabled', $error[2]['exception']);
	}

	/**
	 * When even the logger cannot be resolved the failure is swallowed.
	 *
	 * @return void
	 */
	public function testAFailureWithoutALoggerIsSwallowed(): void {
		$this->handle(
			container: $this->container(services: [LoggerInterface::class => new RuntimeException('no logger')]),
			event: $this->event(feature: 'eMailAddress')
		);

		self::assertSame([], $this->logged);
		self::assertSame([LoggerInterface::class, LoggerInterface::class], $this->resolved);
	}

	/**
	 * A new address also replaces the previous one on the linked contact card.
	 *
	 * @return void
	 */
	public function testANewAddressReachesTheLinkedContactCard(): void {
		$stored  = ['username' => 'alice', 'e-mailadres' => 'old@example.com', 'contactsUid' => ' c-1 '];
		$objects = $this->objects(byUsername: [$this->contact(data: $stored, uuid: 'cp-1')]);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress'));

		self::assertSame([['c-1', 'EMAIL', 'new@example.com', 'old@example.com']], $this->cards);
		self::assertSame('new@example.com', $this->saved[0][0]['e-mailadres'], 'the legacy field is still patched');
	}

	/**
	 * A new display name becomes the linked card's name and writes nothing to the contactpersoon.
	 *
	 * @return void
	 */
	public function testANewDisplayNameReachesTheLinkedContactCardOnly(): void {
		$objects = $this->objects(byUsername: [$this->contact(data: ['username' => 'alice', 'contactsUid' => 'c-1'], uuid: 'cp-1')]);

		$this->handle(
			container: $this->container(services: $this->services(objects: $objects)),
			event: $this->event(feature: 'displayName', value: 'Alice Doe', oldValue: 'Alice')
		);

		self::assertSame([['c-1', 'FN', 'Alice Doe', 'Alice']], $this->cards);
		self::assertSame([], $this->saved);
	}

	/**
	 * A contactpersoon without a linked card resolves no contacts service and still gets the legacy field.
	 *
	 * @return void
	 */
	public function testWithoutALinkedCardOnlyTheLegacyFieldIsPatched(): void {
		$objects = $this->objects(byUsername: [$this->contact(data: ['username' => 'alice', 'e-mailadres' => 'old@example.com'], uuid: 'cp-1')]);

		$this->handle(container: $this->container(services: $this->services(objects: $objects)), event: $this->event(feature: 'eMailAddress'));

		self::assertNotContains(ContactCardUpdater::class, $this->resolved);
		self::assertSame(['username' => 'alice', 'e-mailadres' => 'new@example.com'], $this->saved[0][0]);
	}

	/**
	 * A failing card update is logged as a warning and the legacy field is still patched.
	 *
	 * @return void
	 */
	public function testAFailingCardUpdateIsLoggedAndTheLegacyFieldStillPatched(): void {
		$objects = $this->objects(byUsername: [$this->contact(data: ['username' => 'alice', 'contactsUid' => 'c-1'], uuid: 'cp-1')]);
		$services = $this->services(objects: $objects, contacts: $this->contacts(failure: new RuntimeException('address book gone')));

		$this->handle(container: $this->container(services: $services), event: $this->event(feature: 'eMailAddress'));

		$warnings = array_values(array_filter($this->logged, static fn (array $line): bool => $line[0] === 'warning'));
		self::assertSame(
			[['warning', '[UserChangedContactSyncListener] Error syncing account change to contact card', ['userId' => 'alice', 'contactsUid' => 'c-1', 'property' => 'EMAIL', 'exception' => 'address book gone']]],
			$warnings
		);
		self::assertSame('new@example.com', $this->saved[0][0]['e-mailadres']);
	}
}
