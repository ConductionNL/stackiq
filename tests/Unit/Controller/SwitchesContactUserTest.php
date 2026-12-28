<?php

/**
 * Unit tests for the SwitchesContactUser trait: the permission gate, the service
 * call per direction and the status each failure is answered with.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\SwitchesContactUser;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for SwitchesContactUser.
 */
#[CoversTrait(\OCA\Stackiq\Controller\SwitchesContactUser::class)]
final class SwitchesContactUserTest extends TestCase {

	/**
	 * Build a host controller around a service double and an optional permission answer.
	 *
	 * @param object            $service The contactpersoon service double.
	 * @param JSONResponse|null $denied  What the permission check answers, null to allow.
	 *
	 * @return object The host with a public switchUser().
	 */
	private function host(object $service, ?JSONResponse $denied=null): object {
		$user = new class {
			public function getUID(): string {
				return 'admin';
			}
		};
		return new class($service, $denied, $user) {
			use SwitchesContactUser {
				switchUser as public;
			}

			public array $errors = [];
			public array $infos  = [];
			public object $logger;
			public object $userSession;

			public function __construct(public object $contactSvc, private ?JSONResponse $denied, object $user) {
				$self              = $this;
				$this->userSession = new class($user) {
					public function __construct(private object $user) {
					}

					public function getUser(): object {
						return $this->user;
					}
				};
				$this->logger      = new class($self) {
					public function __construct(private object $host) {
					}

					public function error(string $message, array $context=[]): void {
						$this->host->errors[] = [$message, $context];
					}

					public function info(string $message, array $context=[]): void {
						$this->host->infos[] = [$message, $context];
					}
				};
			}

			public function validateConvertToUserPermission(): ?JSONResponse {
				return $this->denied;
			}
		};
	}

	/**
	 * A service double recording calls and optionally throwing.
	 *
	 * @param \Throwable|null $throws What every call throws.
	 *
	 * @return object The service double.
	 */
	private function service(?\Throwable $throws=null): object {
		return new class($throws) {
			public array $calls = [];

			public function __construct(private ?\Throwable $throws) {
			}

			public function enableUserForContactpersoon(string $id): void {
				$this->calls[] = ['enable', $id];
				if ($this->throws !== null) {
					throw $this->throws;
				}
			}

			public function disableUserForContactpersoon(string $id): void {
				$this->calls[] = ['disable', $id];
				if ($this->throws !== null) {
					throw $this->throws;
				}
			}
		};
	}

	/**
	 * Enabling calls only the enable service and answers success.
	 *
	 * @return void
	 */
	public function testEnableCallsEnableOnlyAndAnswersSuccess(): void {
		$service  = $this->service();
		$host     = $this->host($service);
		$response = $host->switchUser('abc', true);

		self::assertSame([['enable', 'abc']], $service->calls);
		self::assertSame(200, $response->getStatus());
		self::assertSame(['success' => true, 'message' => 'User account enabled successfully'], $response->getData());
		self::assertSame('admin', $host->infos[0][1]['enabled_by']);
	}

	/**
	 * Disabling calls only the disable service and names the disabling user.
	 *
	 * @return void
	 */
	public function testDisableCallsDisableOnlyAndAnswersSuccess(): void {
		$service  = $this->service();
		$host     = $this->host($service);
		$response = $host->switchUser('abc', false);

		self::assertSame([['disable', 'abc']], $service->calls);
		self::assertSame('User account disabled successfully', $response->getData()['message']);
		self::assertSame('admin', $host->infos[0][1]['disabled_by']);
	}

	/**
	 * A failed permission check is answered as is and the service is never called.
	 *
	 * @return void
	 */
	public function testDeniedPermissionShortCircuitsTheSwitch(): void {
		$service  = $this->service();
		$denied   = new JSONResponse(['success' => false], 403);
		$response = $this->host($service, $denied)->switchUser('abc', true);

		self::assertSame($denied, $response);
		self::assertSame([], $service->calls);
	}

	/**
	 * An unknown contactpersoon is a 404 and is not logged as an error.
	 *
	 * @return void
	 */
	public function testUnknownContactpersoonAnswers404(): void {
		$host     = $this->host($this->service(new DoesNotExistException('x')));
		$response = $host->switchUser('abc', true);

		self::assertSame(404, $response->getStatus());
		self::assertSame('Contactpersoon not found', $response->getData()['message']);
		self::assertFalse($response->getData()['success']);
		self::assertSame([], $host->errors);
	}

	/**
	 * A contactpersoon without an account is a 409.
	 *
	 * @return void
	 */
	public function testContactWithoutAccountAnswers409(): void {
		$host     = $this->host($this->service(new ContactPersonWithoutAccountException(message: 'none')));
		$response = $host->switchUser('abc', false);

		self::assertSame(409, $response->getStatus());
		self::assertSame('This contact person has no user account', $response->getData()['message']);
	}

	/**
	 * Any other exception is a 500 whose message names the verb and the cause, and is logged.
	 *
	 * @return void
	 */
	public function testOtherFailureAnswers500AndIsLogged(): void {
		$host     = $this->host($this->service(new RuntimeException('boom')));
		$response = $host->switchUser('abc', false);

		self::assertSame(500, $response->getStatus());
		self::assertSame('Failed to disable user account: boom', $response->getData()['message']);
		self::assertSame('Failed to disable user account', $host->errors[0][0]);
		self::assertSame('boom', $host->errors[0][1]['error']);
	}
}
