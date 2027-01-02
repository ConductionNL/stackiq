<?php

/**
 * Tests for the diagnostic and failure edges of SettingsService: a stored
 * register verification that is not JSON, a verification that cannot be
 * stored, schema slugs that are blank or whose lookup throws, a voorzieningen
 * configuration whose object service lookup throws, and an SMTP setting that
 * does not form a valid mailer DSN.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-read-and-persist-every-configuration-domain-req-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;

/**
 * Pins the diagnostic edges of the settings service.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
final class SettingsServiceFailureEdgesTest extends TestCase {

	/**
	 * Every log line as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * The catalogue locator.
	 *
	 * @var CatalogueLocator&MockObject
	 */
	private CatalogueLocator&MockObject $catalogue;

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = $this->createMock(IAppConfig::class);
		$this->catalogue = $this->createMock(CatalogueLocator::class);
		$this->container = $this->createMock(ContainerInterface::class);
	}//end setUp()

	/**
	 * The service.
	 *
	 * @return SettingsService
	 */
	private function service(): SettingsService {
		$logged = &$this->logged;
		$logger = new class($logged) extends AbstractLogger {
			/**
			 * Build the logger.
			 *
			 * @param array $logged The shared log.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * Record a log line.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context=[]): void {
				$this->logged[] = [(string) $level, (string) $message];
			}
		};

		return new SettingsService(
			$this->catalogue,
			$this->config,
			$this->createMock(RoleGroupSettings::class),
			$this->container,
			$this->createMock(IAppManager::class),
			$logger,
			$this->createMock(IGroupManager::class),
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class)
		);
	}//end service()

	/**
	 * Call a non-public method.
	 *
	 * @param SettingsService $service The service.
	 * @param string          $method  The method.
	 * @param array           $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(SettingsService $service, string $method, array $args = []): mixed {
		$reflection = new \ReflectionMethod(SettingsService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * Messages logged at a level.
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, string>
	 */
	private function messages(string $level): array {
		return array_values(array_map(fn (array $line): string => $line[1], array_filter($this->logged, fn (array $line): bool => $line[0] === $level)));
	}//end messages()

	/**
	 * A stored verification that is not JSON reads as never checked.
	 *
	 * @return void
	 */
	public function testAStoredVerificationThatIsNotJsonReadsAsUnchecked(): void {
		$this->config->method('getValueString')->with('stackiq', 'register_verification_status', '')->willReturn('{not json');

		$this->assertSame(
			['ok' => true, 'checked' => false, 'missingSchemas' => [], 'unresolvedObjectTypes' => [], 'message' => null],
			$this->call($this->service(), 'getRegisterVerificationStatus')
		);
	}//end testAStoredVerificationThatIsNotJsonReadsAsUnchecked()

	/**
	 * A verification that cannot be stored is logged and does not fail the import.
	 *
	 * @return void
	 */
	public function testAVerificationThatCannotBeStoredIsOnlyLogged(): void {
		$this->config->method('setValueString')->willThrowException(new \RuntimeException('database gone'));

		$this->call($this->service(), 'persistRegisterVerificationStatus', ['verification' => ['ok' => true]]);

		$this->assertSame(['SettingsService: failed to persist register verification status'], $this->messages('warning'));
	}//end testAVerificationThatCannotBeStoredIsOnlyLogged()

	/**
	 * A blank schema slug is not looked up; a lookup that throws counts as a missing schema.
	 *
	 * @return void
	 */
	public function testBlankSlugsAreSkippedAndAThrowingLookupIsMissing(): void {
		$lookedUp = [];
		$mapper = new class($lookedUp) {
			/**
			 * Build the mapper.
			 *
			 * @param array $lookedUp The slugs looked up.
			 */
			public function __construct(private array &$lookedUp) {
			}

			/**
			 * Find a schema by slug.
			 *
			 * @param string $slug  The slug.
			 * @param \OCA\OpenRegister\Kernel\Contracts\ListQuery $query The query.
			 *
			 * @return array
			 */
			public function slugMatches(string $slug, \OCA\OpenRegister\Kernel\Contracts\ListQuery $query, bool $multitenancy): array {
				$this->lookedUp[] = $slug;
				if ($slug === 'broken') {
					throw new \RuntimeException('lookup failed');
				}

				return [['slug' => $slug]];
			}
		};
		$this->container->method('get')->willReturn($mapper);
		$this->catalogue->method('getSchemaIdForObjectType')->willReturn(1);

		$verification = $this->call(
			$this->service(),
			'verifyRegisterAgainstEffectiveConfig',
			['effectiveRegister' => ['components' => ['schemas' => ['' => [], 'module' => [], 'broken' => []]]]]
		);

		$this->assertSame(['module', 'broken'], $lookedUp);
		$this->assertSame(['ok' => false, 'missingSchemas' => ['broken'], 'unresolvedObjectTypes' => []], $verification);
	}//end testBlankSlugsAreSkippedAndAThrowingLookupIsMissing()

	/**
	 * An object service lookup that throws fails the voorzieningen configuration with the cause.
	 *
	 * @return void
	 */
	public function testAThrowingObjectServiceLookupFailsTheVoorzieningenConfiguration(): void {
		$this->catalogue->method('getObjectService')->willThrowException(new \RuntimeException('openregister broke'));
		$this->catalogue->expects($this->never())->method('setVoorzieningenConfig');

		$this->assertSame(
			[
				'success' => false,
				'message' => 'Voorzieningen configuration failed: openregister broke',
				'error' => 'openregister broke',
			],
			$this->call($this->service(), 'configureVoorzieningen')
		);
	}//end testAThrowingObjectServiceLookupFailsTheVoorzieningenConfiguration()

	/**
	 * SMTP settings without a host do not form a mailer DSN: the test mail reports it and the error is logged.
	 *
	 * @return void
	 */
	public function testSmtpSettingsWithoutAHostAreReported(): void {
		$result = $this->service()->sendTestEmail(
			'beheer@example.org',
			['enabled' => true, 'transportType' => 'smtp', 'smtpHost' => '', 'smtpEncryption' => 'none']
		);

		$this->assertSame(['success' => false, 'message' => 'Failed to send test email: The mailer DSN is invalid.'], $result);
		$this->assertContains('Stackiq: Failed to create SMTP transport', $this->messages('error'));
	}//end testSmtpSettingsWithoutAHostAreReported()
}//end class
