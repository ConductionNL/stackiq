<?php

/**
 * Unit tests for EnvironmentHealthRowGuard's event handling.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\EventListener\EnvironmentHealthRowGuard;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that health, availability and back-up rows need a hosted environment and take its client, on the event.
 */
#[CoversClass(\OCA\Stackiq\EventListener\EnvironmentHealthRowGuard::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\SchemaSlugCache::class)]
class EnvironmentHealthRowGuardEventTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * Builds the guard over a container whose schema '5' is backupRun and others are something else.
	 *
	 * @return EnvironmentHealthRowGuard The guard.
	 */
	private function guard(): EnvironmentHealthRowGuard {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$mapper              = new class {
			/**
			 * Finds a schema.
			 *
			 * @param mixed $id The id.
			 *
			 * @return object The schema.
			 */
			public function find(mixed $id, array $extend=[], bool $_rbac=true, bool $_multitenancy=true): object {
				if ($id === 'boom') {
					throw new \RuntimeException('gone');
				}

				return new class ((string) $id === '5' ? 'backupRun' : 'other') {
					/**
					 * @param string $slug The slug.
					 */
					public function __construct(private string $slug) {
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}//end find()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ObjectServiceInterface::class => $this->objectService,
				LoggerInterface::class => $this->createMock(LoggerInterface::class),
				default => $mapper,
			}
		);

		return new EnvironmentHealthRowGuard(container: $container);
	}//end guard()

	/**
	 * An entity double.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string|null          $schema The schema id.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data, ?string $schema='5'): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getSchema')->willReturn($schema);
		return $entity;
	}//end entity()

	/**
	 * An environment double.
	 *
	 * @param array<string, mixed> $data The environment data.
	 *
	 * @return ObjectEntityInterface The environment.
	 */
	private function environment(array $data): ObjectEntityInterface {
		$environment = $this->createMock(ObjectEntityInterface::class);
		$environment->method('getObject')->willReturn($data);
		return $environment;
	}//end environment()

	/**
	 * A row on a hosted environment takes the environment's client.
	 *
	 * @return void
	 */
	public function testRowTakesTheClient(): void {
		$guard = $this->guard();
		$this->objectService->method('find')->willReturn($this->environment(['kind' => 'hosted', 'client' => 'c-1']));
		$event = new ObjectCreatingEvent($this->entity(['environment' => 'env-1']));

		$guard->handle($event);

		$this->assertSame(['client' => 'c-1'], $event->getModifiedData());
		$this->assertFalse($event->isPropagationStopped());
	}//end testRowTakesTheClient()

	/**
	 * A self-hosted or unknown environment refuses the row.
	 *
	 * @return void
	 */
	public function testRowRefusedOnSelfHostedOrUnknownEnvironment(): void {
		$guard = $this->guard();
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$this->environment(['kind' => 'self-hosted']),
			null,
			$this->throwException(new \RuntimeException('not found'))
		);

		$selfHosted = new ObjectUpdatingEvent($this->entity(['environment' => 'env-1']));
		$guard->handle($selfHosted);
		$this->assertTrue($selfHosted->isPropagationStopped());
		$this->assertSame(EnvironmentHealthRowGuard::SELF_HOSTED_MESSAGE, $selfHosted->getErrors()['message']);

		foreach ([1, 2] as $attempt) {
			$unknown = new ObjectUpdatingEvent($this->entity(['environment' => 'env-' . $attempt]));
			$guard->handle($unknown);
			$this->assertSame(EnvironmentHealthRowGuard::UNKNOWN_ENVIRONMENT_MESSAGE, $unknown->getErrors()['message']);
		}
	}//end testRowRefusedOnSelfHostedOrUnknownEnvironment()

	/**
	 * A row whose client already matches patches nothing.
	 *
	 * @return void
	 */
	public function testNoPatchWhenTheClientMatches(): void {
		$guard = $this->guard();
		$this->objectService->method('find')->willReturn($this->environment(['client' => 'c-1']));

		$same = new ObjectUpdatingEvent($this->entity(['environment' => 'env-1', 'client' => 'c-1']));
		$guard->handle($same);

		$this->assertSame([], $same->getModifiedData());
	}//end testNoPatchWhenTheClientMatches()

	/**
	 * Other events, unguarded or unreadable schemas, and rows without an environment are left to the schema.
	 *
	 * @return void
	 */
	public function testIgnoresUnguardedRows(): void {
		$guard = $this->guard();
		$this->objectService->expects($this->never())->method('find');

		$guard->handle(new Event());
		$cases = [['6', ['environment' => 'e']], [null, ['environment' => 'e']], ['', ['environment' => 'e']], ['boom', ['environment' => 'e']], ['5', ['environment' => '']], ['5', []]];
		foreach ($cases as [$schema, $data]) {
			$event = new ObjectCreatingEvent($this->entity($data, $schema));
			$guard->handle($event);
			$this->assertSame([], $event->getModifiedData());
			$this->assertFalse($event->isPropagationStopped());
		}
	}//end testIgnoresUnguardedRows()
}//end class
