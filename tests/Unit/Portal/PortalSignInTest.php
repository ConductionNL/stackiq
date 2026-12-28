<?php

/**
 * Unit tests for PortalSignIn.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Portal;

use OCA\Stackiq\Portal\PortalSignIn;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Security\VerificationToken\IVerificationToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The shape of portaliq's provision event, answered by the test's dispatcher.
 */
class FakeProvisionEvent extends Event {

	/**
	 * The answered subject reference.
	 *
	 * @var string
	 */
	public string $subjectRef = '';

	/**
	 * The refusal, or ''.
	 *
	 * @var string
	 */
	public string $refusal = '';

	/**
	 * Constructor, with portaliq's named arguments.
	 *
	 * @param string $appId        The dispatching app.
	 * @param string $audience     The audience.
	 * @param string $organisation The tenant, '' for the portal's.
	 * @param string $email        The address.
	 * @param string $displayName  The name.
	 * @param string $nextcloudUid The Nextcloud user id.
	 * @param string $portal       The portal slug.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $audience,
		public readonly string $organisation,
		public readonly string $email = '',
		public readonly string $displayName = '',
		public readonly string $nextcloudUid = '',
		public readonly string $portal = '',
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The Nextcloud user id.
	 *
	 * @return string
	 */
	public function getNextcloudUid(): string {
		return $this->nextcloudUid;
	}//end getNextcloudUid()

	/**
	 * The answered subject reference.
	 *
	 * @return string
	 */
	public function getSubjectRef(): string {
		return $this->subjectRef;
	}//end getSubjectRef()

	/**
	 * The refusal, or ''.
	 *
	 * @return string
	 */
	public function getRefusal(): string {
		return $this->refusal;
	}//end getRefusal()
}//end class

/**
 * The shape of portaliq's claim event.
 */
class FakeClaimEvent extends Event {

	/**
	 * Portaliq's answer.
	 *
	 * @var string
	 */
	public string $result = '';

	/**
	 * Constructor, with portaliq's named arguments.
	 *
	 * @param string $appId      The dispatching app.
	 * @param string $subjectRef The account.
	 * @param string $claimName  The claim.
	 * @param string $value      The value.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $subjectRef,
		public readonly string $claimName,
		public readonly string $value,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Portaliq's answer.
	 *
	 * @return string
	 */
	public function getResult(): string {
		return $this->result;
	}//end getResult()
}//end class

/**
 * Where a contact signs in, the first-password link, and the portal account.
 *
 *
 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
 * @spec openspec/specs/email-delivery/spec.md#requirement-a-contact-gets-a-portal-account-on-the-sign-in-portal-req-013
 */
#[CoversClass(\OCA\Stackiq\Portal\PortalSignIn::class)]
class PortalSignInTest extends TestCase {

	/**
	 * The stored portal setting.
	 *
	 * @var string
	 */
	private string $portal = 'softwarecatalogus';

	/**
	 * Whether portaliq is installed.
	 *
	 * @var boolean
	 */
	private bool $portaliq = true;

	/**
	 * The events the dispatcher saw.
	 *
	 * @var list<Event>
	 */
	private array $dispatched = [];

	/**
	 * What portaliq refuses the account with, or ''.
	 *
	 * @var string
	 */
	private string $refusal = '';

	/**
	 * What portaliq answers the claim with.
	 *
	 * @var string
	 */
	private string $claimResult = 'ok';

	/**
	 * Whether portaliq answers the provision event with a subject at all.
	 *
	 * @var bool
	 */
	private bool $answers = true;

	/**
	 * Whether dispatching throws, as when portaliq's listener fails.
	 *
	 * @var bool
	 */
	private bool $dispatchThrows = false;

	/**
	 * Nextcloud's reset tokens.
	 *
	 * @var IVerificationToken&MockObject
	 */
	private IVerificationToken&MockObject $tokens;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->tokens = $this->createMock(originalClassName: IVerificationToken::class);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @param string $provisionEvent The provision event class.
	 *
	 * @return PortalSignIn
	 */
	private function signIn(string $provisionEvent = FakeProvisionEvent::class): PortalSignIn {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				if ($app === 'stackiq' && $key === PortalSignIn::CONFIG_KEY) {
					return $this->portal;
				}

				return $default;
			}
		);

		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(fn (string $app): bool => $app === 'portaliq' && $this->portaliq);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static function (string $route, array $parameters = []): string {
				if ($route === 'portaliq.session.nextcloud' && ($parameters['portal'] ?? '') === 'missing-route') {
					throw new RuntimeException('no route');
				}

				return 'https://cloud.example/' . $route . '?' . http_build_query($parameters);
			}
		);

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
				if ($this->dispatchThrows === true) {
					throw new RuntimeException('portaliq listener failed');
				}

				if ($event instanceof FakeProvisionEvent) {
					$event->refusal = $this->refusal;
					if ($this->refusal === '' && $this->answers === true) {
						$event->subjectRef = $event->nextcloudUid;
					}
				}

				if ($event instanceof FakeClaimEvent) {
					$event->result = $this->claimResult;
				}
			}
		);

		return new PortalSignIn(
			appConfig: $config,
			appManager: $apps,
			urlGenerator: $urls,
			tokens: $this->tokens,
			dispatcher: $dispatcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			provisionEventClass: $provisionEvent,
			claimEventClass: FakeClaimEvent::class
		);
	}//end signIn()

	/**
	 * A user double.
	 *
	 * @param string $email The address.
	 *
	 * @return IUser
	 */
	private function user(string $email = 'carla@centric.example'): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('carla');
		$user->method('getEMailAddress')->willReturn($email);
		$user->method('getDisplayName')->willReturn('Carla de Vries');
		return $user;
	}//end user()

	/**
	 * Ask for Carla's portal account.
	 *
	 * @param string            $organisation The organisation uuid.
	 * @param string            $type         The organisation type.
	 * @param PortalSignIn|null $signIn       The service, or the default one.
	 *
	 * @return string The outcome.
	 */
	private function grant(string $organisation, string $type, ?PortalSignIn $signIn = null): string {
		return ($signIn ?? $this->signIn())->grantAccount(user: $this->user(), organisationUuid: $organisation, organisationType: $type);
	}//end grant()

	/**
	 * With a portal set, contacts sign in on its Nextcloud account route; without one, or without portaliq, on Nextcloud's login page.
	 *
	 * @return void
	 */
	public function testTheLoginAddressIsThePortalsAccountRoute(): void {
		self::assertSame(expected: 'https://cloud.example/portaliq.session.nextcloud?portal=softwarecatalogus', actual: $this->signIn()->loginUrl());

		$this->portaliq = false;
		self::assertSame(expected: 'https://cloud.example/core.login.showLoginForm?', actual: $this->signIn()->loginUrl());

		$this->portaliq = true;
		$this->portal = '';
		self::assertSame(expected: 'https://cloud.example/core.login.showLoginForm?', actual: $this->signIn()->loginUrl());

		$this->portal = 'missing-route';
		self::assertSame(expected: 'https://cloud.example/core.login.showLoginForm?', actual: $this->signIn()->loginUrl());
	}//end testTheLoginAddressIsThePortalsAccountRoute()

	/**
	 * The first-password link is Nextcloud's reset form with Nextcloud's own token, bound to the user's address.
	 *
	 * @return void
	 */
	public function testTheFirstPasswordLinkUsesNextcloudsResetToken(): void {
		$this->tokens->expects($this->once())->method('create')
			->with($this->isInstanceOf(className: IUser::class), 'lostpassword', 'carla@centric.example')
			->willReturn('tok123');

		self::assertSame(
			expected: 'https://cloud.example/core.lost.resetform?userId=carla&token=tok123',
			actual: $this->signIn()->firstPasswordUrl(user: $this->user())
		);
	}//end testTheFirstPasswordLinkUsesNextcloudsResetToken()

	/**
	 * A user without an address gets no link and no token.
	 *
	 * @return void
	 */
	public function testNoAddressNoLink(): void {
		$this->tokens->expects($this->never())->method('create');

		self::assertSame(expected: '', actual: $this->signIn()->firstPasswordUrl(user: $this->user(email: '')));
	}//end testNoAddressNoLink()

	/**
	 * A supplier contact gets a vendor-org account on the portal, without an
	 * organisation slug, and the organisation claim.
	 *
	 * @return void
	 */
	public function testASupplierContactGetsAVendorAccountAndTheClaim(): void {
		self::assertSame(expected: 'granted', actual: $this->grant(organisation: 'org-centric', type: 'Supplier'));

		[$provision, $claim] = $this->dispatched;
		self::assertInstanceOf(expected: FakeProvisionEvent::class, actual: $provision);
		self::assertSame(
			expected: ['stackiq', 'vendor-org', '', 'carla', 'softwarecatalogus', 'carla@centric.example'],
			actual: [
				$provision->appId,
				$provision->audience,
				$provision->organisation,
				$provision->nextcloudUid,
				$provision->portal,
				$provision->email,
			]
		);
		self::assertInstanceOf(expected: FakeClaimEvent::class, actual: $claim);
		self::assertSame(expected: ['carla', 'organisationId', 'org-centric'], actual: [$claim->subjectRef, $claim->claimName, $claim->value]);
	}//end testASupplierContactGetsAVendorAccountAndTheClaim()

	/**
	 * A municipality contact is a participant.
	 *
	 * @return void
	 */
	public function testAMunicipalityContactIsAParticipant(): void {
		$this->grant(organisation: 'org-zuiddrecht', type: 'municipality');

		self::assertSame(expected: 'participant-org', actual: $this->dispatched[0]->audience);
	}//end testAMunicipalityContactIsAParticipant()

	/**
	 * Nothing is asked without a portal, for another organisation type, or
	 * from a portaliq without the Nextcloud provisioning.
	 *
	 * @return void
	 */
	public function testNothingIsAskedWhenItCannotBeGiven(): void {
		self::assertSame(expected: 'no-audience', actual: $this->grant(organisation: 'org-x', type: 'Other'));
		self::assertSame(expected: 'no-audience', actual: $this->grant(organisation: '', type: 'Supplier'));
		$old = $this->signIn(provisionEvent: FakeClaimEvent::class);
		self::assertSame(expected: 'portaliq-too-old', actual: $this->grant(organisation: 'org-x', type: 'Supplier', signIn: $old));

		$this->portal = '';
		self::assertSame(expected: 'no-portal', actual: $this->grant(organisation: 'org-x', type: 'Supplier'));

		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testNothingIsAskedWhenItCannotBeGiven()

	/**
	 * A refused account writes no claim; a refused claim is reported.
	 *
	 * @return void
	 */
	public function testRefusalsAreReported(): void {
		$this->refusal = 'conflict';
		self::assertSame(expected: 'conflict', actual: $this->grant(organisation: 'org-centric', type: 'Supplier'));
		self::assertCount(expectedCount: 1, haystack: $this->dispatched);

		$this->refusal = '';
		$this->claimResult = 'refused';
		self::assertSame(expected: 'claim-refused', actual: $this->grant(organisation: 'org-centric', type: 'Supplier'));
	}//end testRefusalsAreReported()

	/**
	 * A provision event nobody answers is reported as unanswered and asks no
	 * claim; a failing listener is reported as unavailable.
	 *
	 * @return void
	 */
	public function testAnUnansweredOrFailingPortalGrantsNothing(): void {
		$this->answers = false;
		self::assertSame(expected: 'unanswered', actual: $this->grant(organisation: 'org-centric', type: 'Supplier'));
		self::assertCount(expectedCount: 1, haystack: $this->dispatched);

		$this->answers        = true;
		$this->dispatchThrows = true;
		self::assertSame(expected: 'unavailable', actual: $this->grant(organisation: 'org-centric', type: 'Supplier'));
	}//end testAnUnansweredOrFailingPortalGrantsNothing()
}//end class
