<?php

/**
 * AskService: the assistant and the catalogue search when parts are
 * missing or failing, and how entity rows become entries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-insight-assistant-answers-and-action-trail/specs/assistant-insight/spec.md#requirement-req-ask-001-an-answer-lists-the-catalogue-entries-it-used
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Exception\AskUnavailableException;
use OCA\Stackiq\Service\AskService;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Missing and failing parts of an ask.
 */
#[CoversClass(AskService::class)]
#[UsesClass(AskUnavailableException::class)]
final class AskServiceEdgesTest extends TestCase {

	/**
	 * Rows per schema id; a Throwable makes that schema's search throw.
	 *
	 * @var array<int, list<mixed>|\Throwable>
	 */
	private array $rows = [];

	/**
	 * Schema ids searched, in order.
	 *
	 * @var list<int>
	 */
	private array $searched = [];

	/**
	 * Logged warnings as [message, context].
	 *
	 * @var list<array{0: string, 1: array}>
	 */
	private array $warnings = [];

	/**
	 * Build the service.
	 *
	 * @param object|null                         $assistant The assistant the container gives.
	 * @param ObjectServiceInterface|\Throwable|null $objects   The object service, a failure, or none.
	 *
	 * @return AskService
	 */
	private function service(?object $assistant, ObjectServiceInterface|\Throwable|null $objects = null): AskService {
		// Organisations (schema 3) are not configured.
		$ids     = ['module' => 1, 'catalogService' => 2, 'usage' => 4, 'connection' => 5, 'compliancy' => 6, 'catalogContract' => 7];
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(50);
		$locator->method('getSchemaIdForObjectType')->willReturnCallback(static fn (string $objectType): ?int => $ids[$objectType] ?? null);

		$registers = $this->createMock(RegisterConfigReaderInterface::class);
		if ($objects instanceof \Throwable) {
			$registers->method('getObjectService')->willThrowException($objects);
		} else {
			$registers->method('getObjectService')->willReturn($objects);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($assistant);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example.nl' . $path);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new AskService(locator: $locator, registers: $registers, container: $container, urlGenerator: $urls, logger: $logger);
	}

	/**
	 * An assistant that answers with the given reply.
	 *
	 * @param string $reply The reply.
	 *
	 * @return object
	 */
	private static function assistant(string $reply): object {
		return new class ($reply) {
			public function __construct(private string $reply) {
			}

			public function converse(string $userId, ?string $sessionId, string $message, array $context): array {
				return ['sessionId' => 'session-1', 'reply' => $this->reply];
			}
		};
	}

	/**
	 * An object service over $this->rows.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query): array {
				$schema           = $query['@self']['schema'];
				$this->searched[] = $schema;
				$rows             = ($this->rows[$schema] ?? []);
				if ($rows instanceof \Throwable) {
					throw $rows;
				}

				return ['results' => $rows];
			}
		);

		return $objects;
	}

	/**
	 * A service in the container without converse() is not an assistant.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutConverseIsNotAnAssistant(): void {
		$this->expectException(AskUnavailableException::class);
		$this->expectExceptionMessage('The assistant is not available.');

		$this->service(new \stdClass(), $this->objects())->ask(question: 'zaak', sessionId: null, userId: 'alice');
	}

	/**
	 * Without OpenRegister, or when it fails, nothing is searched and the
	 * assistant is not asked.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsSearched(): void {
		$empty = ['sessionId' => 's', 'reply' => '', 'sources' => [], 'searched' => []];

		$this->assertSame($empty, $this->service(self::assistant('never'), null)->ask(question: 'zaak', sessionId: 's', userId: 'alice'));
		$this->assertSame($empty, $this->service(self::assistant('never'), new \RuntimeException('not enabled'))->ask(question: 'zaak', sessionId: 's', userId: 'alice'));
		$this->assertSame([['AskService: OpenRegister is not available', ['error' => 'not enabled']]], $this->warnings);
	}

	/**
	 * An unconfigured schema is skipped and a failing one is logged and
	 * skipped; the others still answer. Entity rows are read through
	 * jsonSerialize(), a row without a title is titled by its id, and a row
	 * that is neither becomes an empty entry.
	 *
	 * @return void
	 */
	public function testSchemasThatCannotBeSearchedAreSkipped(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'm-1', 'name' => 'Zaaksysteem'];
			}
		};
		$scalarEntity = new class implements \JsonSerializable {
			public function jsonSerialize(): string {
				return 'not an object';
			}
		};
		$this->rows = [
			1 => [$entity],
			2 => new \RuntimeException('index offline'),
			4 => [['uuid' => 'u-1', 'status' => 'actief'], $scalarEntity],
		];

		$answer = $this->service(self::assistant('E1 E2'), $this->objects())->ask(question: 'zaak', sessionId: null, userId: 'alice');

		$this->assertSame([1, 2, 4, 5, 6, 7], $this->searched);
		$this->assertSame([['AskService: catalogue search failed', ['schema' => 'catalogService', 'error' => 'index offline']]], $this->warnings);
		$this->assertSame(['m-1', 'u-1', ''], array_column($answer['searched'], 'id'));
		$this->assertSame(['Zaaksysteem', 'u-1', ''], array_column($answer['searched'], 'title'));
		$this->assertSame(['E1', 'E2'], array_column($answer['sources'], 'ref'));
	}
}
