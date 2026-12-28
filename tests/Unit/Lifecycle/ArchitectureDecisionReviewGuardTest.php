<?php

/**
 * Unit tests for ArchitectureDecisionReviewGuard.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-architecture-decision-register/tasks.md#task-2-review-guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Lifecycle\ArchitectureDecisionReviewGuard;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The review rules: submit, accept and reject, supersede.
 */
#[CoversClass(\OCA\Stackiq\Lifecycle\ArchitectureDecisionReviewGuard::class)]
class ArchitectureDecisionReviewGuardTest extends TestCase {

	/**
	 * Users that exist.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * Resolves the object service.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators; users `anna` and `bram` exist.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->users = $this->createMock(originalClassName: IUserManager::class);
		$this->users->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, ['anna', 'bram'], true)
		);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The guard under test.
	 *
	 * @return ArchitectureDecisionReviewGuard
	 */
	private function guard(): ArchitectureDecisionReviewGuard {
		return new ArchitectureDecisionReviewGuard(
			userManager: $this->users,
			container: $this->container,
			logger: $this->logger
		);
	}//end guard()

	/**
	 * Submit passes with a reviewer who is another existing user.
	 *
	 * @return void
	 */
	public function testSubmitWithAColleagueAsReviewerIsAllowed(): void {
		$result = $this->guard()->check(object: ['title' => 'x', 'reviewer' => 'bram'], action: 'submit', userId: 'anna');

		$this->assertTrue(condition: $result->isAllowed());
		$this->assertNull(actual: $result->getMessage());
	}//end testSubmitWithAColleagueAsReviewerIsAllowed()

	/**
	 * Submit is denied without a reviewer, with an unknown one, and with the caller as reviewer.
	 *
	 * @return void
	 */
	public function testSubmitIsDeniedWithoutAValidSecondReviewer(): void {
		$cases = [
			'empty'   => [['reviewer' => ''], 'Name a reviewer before you submit the decision.'],
			'missing' => [[], 'Name a reviewer before you submit the decision.'],
			'unknown' => [['reviewer' => 'nobody'], 'The reviewer is not a user of this Nextcloud.'],
			'self'    => [['reviewer' => 'anna'], 'The reviewer must be someone other than you.'],
		];

		foreach ($cases as $name => [$object, $message]) {
			$result = $this->guard()->check(object: $object, action: 'submit', userId: 'anna');
			$this->assertFalse(condition: $result->isAllowed(), message: $name);
			$this->assertSame(expected: $message, actual: $result->getMessage(), message: $name);
		}
	}//end testSubmitIsDeniedWithoutAValidSecondReviewer()

	/**
	 * Only the reviewer accepts or rejects.
	 *
	 * @return void
	 */
	public function testOnlyTheReviewerAcceptsOrRejects(): void {
		foreach (['accept', 'reject'] as $action) {
			$this->assertTrue(
				condition: $this->guard()->check(object: ['reviewer' => 'bram'], action: $action, userId: 'bram')->isAllowed(),
				message: $action
			);

			$denied = $this->guard()->check(object: ['reviewer' => 'bram'], action: $action, userId: 'anna');
			$this->assertFalse(condition: $denied->isAllowed(), message: $action);
			$this->assertSame(expected: 'Only the reviewer of the decision can accept or reject it.', actual: $denied->getMessage());

			$this->assertFalse(
				condition: $this->guard()->check(object: ['reviewer' => ''], action: $action, userId: '')->isAllowed(),
				message: $action . ' without reviewer'
			);
		}
	}//end testOnlyTheReviewerAcceptsOrRejects()

	/**
	 * Supersede reads an embedded superseding decision without a request.
	 *
	 * @return void
	 */
	public function testSupersedeReadsAnEmbeddedDecision(): void {
		$this->container->expects($this->never())->method('get');

		$this->assertTrue(
			condition: $this->guard()->check(
				object: ['supersededBy' => ['id' => 'u2', 'status' => 'accepted']],
				action: 'supersede',
				userId: 'anna'
			)->isAllowed()
		);

		$denied = $this->guard()->check(object: ['supersededBy' => ['id' => 'u2', 'status' => 'draft']], action: 'supersede', userId: 'anna');
		$this->assertFalse(condition: $denied->isAllowed());
		$this->assertStringContainsString(needle: 'accepted decision', haystack: (string) $denied->getMessage());
	}//end testSupersedeReadsAnEmbeddedDecision()

	/**
	 * A superseding decision named by uuid is fetched from the stackiq register.
	 *
	 * @return void
	 */
	public function testSupersedeFetchesADecisionNamedByUuid(): void {
		$this->expectFind(uuid: 'u2', status: 'accepted');

		$this->assertTrue(
			condition: $this->guard()->check(object: ['supersededBy' => 'u2'], action: 'supersede', userId: 'anna')->isAllowed()
		);
	}//end testSupersedeFetchesADecisionNamedByUuid()

	/**
	 * A draft superseding decision, none, or one that cannot be read, is denied.
	 *
	 * @return void
	 */
	public function testSupersedeIsDeniedUnlessTheSupersedingDecisionIsAccepted(): void {
		$this->expectFind(uuid: 'u3', status: 'draft');
		$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => 'u3'], action: 'supersede', userId: 'a')->isAllowed());

		$this->assertFalse(condition: $this->guard()->check(object: [], action: 'supersede', userId: 'a')->isAllowed());
		$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => ''], action: 'supersede', userId: 'a')->isAllowed());
	}//end testSupersedeIsDeniedUnlessTheSupersedingDecisionIsAccepted()

	/**
	 * A read failure fails closed and is logged.
	 *
	 * @return void
	 */
	public function testAnUnreadableSupersedingDecisionFailsClosed(): void {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('find')->willThrowException(new RuntimeException('gone'));
		$this->container->method('get')->willReturn($service);
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => 'u4'], action: 'supersede', userId: 'a')->isAllowed());
	}//end testAnUnreadableSupersedingDecisionFailsClosed()

	/**
	 * Other actions pass, and the guard reads without writing.
	 *
	 * @return void
	 */
	public function testOtherActionsPassWithoutWriting(): void {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->expects($this->never())->method('saveObject');
		$service->expects($this->never())->method('deleteObject');
		$this->container->method('get')->willReturn($service);
		$this->users->expects($this->never())->method('createUser');

		foreach (['rework', 'deprecate', 'anything'] as $action) {
			$allowed = $this->guard()->check(object: ['reviewer' => 'anna'], action: $action, userId: 'anna')->isAllowed();
			$this->assertTrue(condition: $allowed, message: $action);
		}
	}//end testOtherActionsPassWithoutWriting()

	/**
	 * A superseding decision that is not found, or whose status is not text, is denied.
	 *
	 * @return void
	 */
	public function testAMissingOrStatuslessSupersedingDecisionIsDenied(): void {
		$odd = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$odd->method('getObject')->willReturn(['status' => ['accepted']]);
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('find')->willReturnCallback(static fn (string $uuid): ?ObjectEntityInterface => $uuid === 'odd' ? $odd : null);
		$this->container->method('get')->willReturn($service);

		$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => 'missing'], action: 'supersede', userId: 'a')->isAllowed());
		$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => 'odd'], action: 'supersede', userId: 'a')->isAllowed());
	}//end testAMissingOrStatuslessSupersedingDecisionIsDenied()

	/**
	 * An embedded superseding decision without a status is fetched by its id, uuid or @self.id, trimmed.
	 *
	 * @return void
	 */
	public function testAnEmbeddedDecisionWithoutStatusIsFetchedByItsId(): void {
		foreach ([['id' => ' u5 '], ['id' => '', 'uuid' => 'u5'], ['@self' => ['id' => 'u5']]] as $embedded) {
			$this->setUp();
			$this->expectFind(uuid: 'u5', status: 'accepted');

			$this->assertTrue(
				condition: $this->guard()->check(object: ['supersededBy' => $embedded], action: 'supersede', userId: 'a')->isAllowed(),
				message: (string) json_encode($embedded)
			);
		}
	}//end testAnEmbeddedDecisionWithoutStatusIsFetchedByItsId()

	/**
	 * A superseding value that names no decision is denied without a request.
	 *
	 * @return void
	 */
	public function testAValueThatNamesNoDecisionIsDeniedWithoutARequest(): void {
		$this->container->expects($this->never())->method('get');

		foreach ([42, ['name' => 'no id'], ['id' => '  ']] as $value) {
			$this->assertFalse(condition: $this->guard()->check(object: ['supersededBy' => $value], action: 'supersede', userId: 'a')->isAllowed());
		}
	}//end testAValueThatNamesNoDecisionIsDeniedWithoutARequest()

	/**
	 * A reviewer that is not text counts as no reviewer.
	 *
	 * @return void
	 */
	public function testAReviewerThatIsNotTextIsNoReviewer(): void {
		$denied = $this->guard()->check(object: ['reviewer' => ['bram']], action: 'submit', userId: 'anna');

		$this->assertFalse(condition: $denied->isAllowed());
		$this->assertSame(expected: 'Name a reviewer before you submit the decision.', actual: $denied->getMessage());
	}//end testAReviewerThatIsNotTextIsNoReviewer()

	/**
	 * Make the object service find one decision by uuid in the stackiq register.
	 *
	 * @param string $uuid The uuid.
	 * @param string $status Its status.
	 *
	 * @return void
	 */
	private function expectFind(string $uuid, string $status): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['status' => $status]);

		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->expects($this->once())->method('find')
			->with(
				$uuid,
				$this->callback(
					callback: static fn (ObjectFindOptions $options): bool => $options->register === 'stackiq' && $options->schema === 'architectureDecision'
				)
			)
			->willReturn($entity);

		$this->container->expects($this->once())->method('get')
			->with(ObjectServiceInterface::class)
			->willReturn($service);
	}//end expectFind()
}//end class
