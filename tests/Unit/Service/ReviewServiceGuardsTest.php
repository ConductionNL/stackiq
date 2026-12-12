<?php

/**
 * ReviewService::submit(): what a review is refused for before anything is
 * stored, and what happens when storing fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ObjectTypeTarget;
use OCA\Stackiq\Service\ReviewService;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Refusals and failures of a review submission.
 */
#[CoversClass(ReviewService::class)]
#[UsesClass(ObjectTypeTarget::class)]
final class ReviewServiceGuardsTest extends TestCase {

	private const REVIEW = ['name' => 'Goed bruikbaar', 'rating' => 8];

	/**
	 * Logged errors.
	 *
	 * @var list<string>
	 */
	private array $errors = [];

	/**
	 * Build the service for a signed-in user.
	 *
	 * @param ObjectServiceInterface|null $objects    The object service, null when the container has none.
	 * @param bool                        $configured Whether the review register and schema are configured.
	 *
	 * @return ReviewService
	 */
	private function service(?ObjectServiceInterface $objects, bool $configured = true): ReviewService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects): object {
				if ($objects === null) {
					throw new \RuntimeException('OpenRegister is not enabled');
				}

				return $objects;
			}
		);

		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(3);
		$locator->method('getSchemaIdForObjectType')->willReturn($configured === true ? 9 : null);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$user->method('getDisplayName')->willReturn('Anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->errors[] = $message;
			}
		);

		return new ReviewService($container, $locator, $session, $logger);
	}

	/**
	 * The refusal for a reason.
	 *
	 * @param string $reason The reason.
	 *
	 * @return array<string, mixed>
	 */
	private static function refused(string $reason): array {
		return ['ok' => false, 'reason' => $reason, 'uuid' => null, 'status' => null];
	}

	/**
	 * A blank subject, an empty payload, too many fields and an over-long value
	 * are refused before anything is stored.
	 *
	 * @return void
	 */
	public function testInvalidSubmissionsAreRefusedUnseen(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$service = $this->service($objects);

		$tooMany = self::REVIEW;
		for ($i = 0; $i < ReviewService::MAX_FIELDS; $i++) {
			$tooMany['field' . $i] = 'x';
		}

		$this->assertSame(self::refused('subject id is required'), $service->submit(self::REVIEW, 'module', '  '));
		$this->assertSame(self::refused('empty payload'), $service->submit([], 'module', 'module-1'));
		$this->assertSame(self::refused('too many fields'), $service->submit($tooMany, 'module', 'module-1'));
		$this->assertSame(
			self::refused('field value exceeds the maximum length'),
			$service->submit(self::REVIEW + ['descriptionLong' => str_repeat('a', ReviewService::MAX_FIELD_LENGTH + 1)], 'catalogService', 'service-1')
		);
	}

	/**
	 * Without the review register or schema nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutAConfiguredTargetNothingIsStored(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$this->assertSame(self::refused('review register/schema not configured'), $this->service($objects, configured: false)->submit(self::REVIEW, 'module', 'module-1'));
	}

	/**
	 * Without OpenRegister the review is refused and the cause logged.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheReviewIsRefused(): void {
		$this->assertSame(self::refused('ObjectService unavailable'), $this->service(null)->submit(self::REVIEW, 'module', 'module-1'));
		$this->assertSame(['ReviewService: ObjectService unavailable'], $this->errors);
	}

	/**
	 * A failing save refuses the review and is logged.
	 *
	 * @return void
	 */
	public function testAFailingSaveRefusesTheReview(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->willThrowException(new \RuntimeException('disk full'));

		$this->assertSame(self::refused('could not store review'), $this->service($objects)->submit(self::REVIEW, 'module', 'module-1'));
		$this->assertSame(['ReviewService: submit failed'], $this->errors);
	}
}
