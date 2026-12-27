<?php

/**
 * Stackiq Portal Sign-in
 *
 * Where a contact person of a supplier or participant organisation signs in,
 * and how they set their first password. Contacts sign in through Portaliq's
 * Nextcloud account route of the portal named in the app setting
 * `portal_sign_in_portal`; Nextcloud checks the password. The first password
 * is set through Nextcloud's own reset form with Nextcloud's own token, so
 * stackiq keeps no secret of its own. Without the setting, or without
 * portaliq, contacts sign in on Nextcloud's login page.
 *
 * Portaliq is reached only through its typed events, looked up by name
 * (ADR-041), so stackiq stays installable without it.
 *
 * @category Portal
 * @package  OCA\Stackiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
 */

declare(strict_types=1);

namespace OCA\Stackiq\Portal;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Security\VerificationToken\IVerificationToken;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The sign-in address, the first-password link and the portal account of a contact.
 *
 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
 */
class PortalSignIn {

	/**
	 * The app setting naming the slug of the portal contacts sign in to.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'portal_sign_in_portal';

	/**
	 * Portaliq's provision event.
	 *
	 * @var string
	 */
	public const PROVISION_EVENT = 'OCA\\Portaliq\\Event\\PortalAccountProvisionRequestedEvent';

	/**
	 * Portaliq's claim event.
	 *
	 * @var string
	 */
	public const CLAIM_EVENT = 'OCA\\Portaliq\\Event\\PortalAccountClaimRequestedEvent';

	/**
	 * The claim the portal collections are scoped by (PortalContributionProvider::ORG_CLAIM).
	 *
	 * @var string
	 */
	public const ORGANISATION_CLAIM = 'organisationId';

	/**
	 * Portaliq's app id.
	 *
	 * @var string
	 */
	private const PORTALIQ = 'portaliq';

	/**
	 * Portaliq's route that turns a Nextcloud session into a portal session.
	 *
	 * @var string
	 */
	private const SIGN_IN_ROUTE = 'portaliq.session.nextcloud';

	/**
	 * The subject Nextcloud's reset form checks a token against.
	 *
	 * @var string
	 */
	private const RESET_SUBJECT = 'lostpassword';

	/**
	 * The portal audience per organisation type, the audiences the
	 * contribution serves.
	 *
	 * @var array<string, string>
	 */
	private const AUDIENCES = [
		'supplier'      => 'vendor-org',
		'municipality'  => 'participant-org',
		'collaboration' => 'participant-org',
		'community'     => 'participant-org',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig           Holds the portal setting.
	 * @param IAppManager        $appManager          Whether portaliq is installed.
	 * @param IURLGenerator      $urlGenerator        Builds the absolute addresses.
	 * @param IVerificationToken $tokens              Nextcloud's reset tokens.
	 * @param IEventDispatcher   $dispatcher          Dispatches portaliq's typed events.
	 * @param LoggerInterface    $logger              Records why an account was not given.
	 * @param string             $provisionEventClass The provision event class (overridable in tests).
	 * @param string             $claimEventClass     The claim event class (overridable in tests).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly IURLGenerator $urlGenerator,
		private readonly IVerificationToken $tokens,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
		private readonly string $provisionEventClass=self::PROVISION_EVENT,
		private readonly string $claimEventClass=self::CLAIM_EVENT,
	) {
	}//end __construct()

	/**
	 * The slug of the portal contacts sign in to, or '' when none is set or portaliq is absent.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
	 */
	public function portal(): string {
		$slug = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, ''));
		if ($slug === '' || $this->appManager->isInstalled(self::PORTALIQ) === false) {
			return '';
		}

		return $slug;
	}//end portal()

	/**
	 * The absolute address a contact signs in at: the portal's Nextcloud
	 * account route, or Nextcloud's login page without a portal.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
	 */
	public function loginUrl(): string {
		$portal = $this->portal();
		if ($portal !== '') {
			try {
				return $this->urlGenerator->linkToRouteAbsolute(self::SIGN_IN_ROUTE, ['portal' => $portal]);
			} catch (Throwable $e) {
				$this->logger->warning('Stackiq: the portal sign-in address could not be built', ['portal' => $portal, 'exception' => $e->getMessage()]);
			}
		}

		return $this->urlGenerator->linkToRouteAbsolute('core.login.showLoginForm');
	}//end loginUrl()

	/**
	 * A link to Nextcloud's own form to set the first password, with a
	 * Nextcloud reset token that stops working once the user signs in.
	 *
	 * @param IUser $user The new user.
	 *
	 * @return string The link, or '' when the user has no e-mail address to bind the token to.
	 *
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
	 */
	public function firstPasswordUrl(IUser $user): string {
		$email = trim((string)$user->getEMailAddress());
		if ($email === '') {
			return '';
		}

		$token = $this->tokens->create($user, self::RESET_SUBJECT, $email);
		return $this->urlGenerator->linkToRouteAbsolute('core.lost.resetform', ['userId' => $user->getUID(), 'token' => $token]);
	}//end firstPasswordUrl()

	/**
	 * Give a contact an active portal account on the sign-in portal, with
	 * their organisation as the claim the portal collections are scoped by.
	 *
	 * @param IUser  $user             The contact's Nextcloud user.
	 * @param string $organisationUuid The contact's organisation.
	 * @param string $organisationType The organisation's type: Supplier, Municipality, Collaboration or Community.
	 *
	 * @return string `granted`, `no-portal` (no portal set or portaliq absent),
	 *                `portaliq-too-old`, `no-audience` (another organisation
	 *                type or no organisation), or portaliq's refusal word.
	 *
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-contact-gets-a-portal-account-on-the-sign-in-portal-req-013
	 */
	public function grantAccount(IUser $user, string $organisationUuid, string $organisationType): string {
		$portal = $this->portal();
		if ($portal === '') {
			return 'no-portal';
		}

		$audience = $this->audienceFor(organisationType: $organisationType, organisationUuid: $organisationUuid);
		if ($audience === '') {
			return 'no-audience';
		}

		if ($this->portaliqCanProvision() === false) {
			return 'portaliq-too-old';
		}

		return $this->provision(parts: ['user' => $user, 'portal' => $portal, 'audience' => $audience, 'org' => trim($organisationUuid)]);
	}//end grantAccount()

	/**
	 * The portal audience of an organisation type, or '' for another type or no organisation.
	 *
	 * @param string $organisationType The organisation's type.
	 * @param string $organisationUuid The contact's organisation.
	 *
	 * @return string The audience, or ''.
	 */
	private function audienceFor(string $organisationType, string $organisationUuid): string {
		if (trim($organisationUuid) === '') {
			return '';
		}

		return (self::AUDIENCES[mb_strtolower(trim($organisationType))] ?? '');
	}//end audienceFor()

	/**
	 * Whether the installed portaliq has the provision and claim events this class dispatches.
	 *
	 * @return bool True when both events exist and the provision event carries a Nextcloud uid.
	 */
	private function portaliqCanProvision(): bool {
		return class_exists($this->provisionEventClass) === true && class_exists($this->claimEventClass) === true
			&& method_exists($this->provisionEventClass, 'getNextcloudUid') === true;
	}//end portaliqCanProvision()

	/**
	 * Provision and claim, with a failure of portaliq answered as `unavailable`, and any outcome
	 * other than `granted` logged.
	 *
	 * @param array $parts Keyed by user, portal, audience, org, as provisionAndClaim takes them.
	 *
	 * @return string `granted`, `unavailable` or portaliq's refusal word.
	 */
	private function provision(array $parts): string {
		$uid = $parts['user']->getUID();
		try {
			$outcome = $this->provisionAndClaim(parts: $parts);
		} catch (Throwable $e) {
			$outcome = 'unavailable';
			$this->logger->warning('Stackiq: asking portaliq for a portal account failed', ['user' => $uid, 'exception' => $e->getMessage()]);
		}

		if ($outcome !== 'granted') {
			$this->logger->warning('Stackiq: no portal account for a contact', ['user' => $uid, 'portal' => $parts['portal'], 'outcome' => $outcome]);
		}

		return $outcome;
	}//end provision()

	/**
	 * Dispatch the provision event, then the claim event.
	 *
	 * The organisation is left to portaliq, which takes the portal's own.
	 *
	 * @param array $parts Keyed by user, portal, audience, org: The contact's Nextcloud user; The portal slug; The portal
	 *                     audience; The contact's organisation.
	 *
	 * @return string `granted` or portaliq's refusal word.
	 */
	private function provisionAndClaim(array $parts): string {
		$provision = new ($this->provisionEventClass)(
			appId: AppIdentity::APP_ID,
			audience: $parts['audience'],
			organisation: '',
			email: (string)$parts['user']->getEMailAddress(),
			displayName: $parts['user']->getDisplayName(),
			nextcloudUid: $parts['user']->getUID(),
			portal: $parts['portal'],
		);
		$this->dispatch(event: $provision);
		$refusal = (string)$provision->getRefusal();
		if ($refusal !== '') {
			return $refusal;
		}

		if ((string)$provision->getSubjectRef() === '') {
			return 'unanswered';
		}

		$claim = new ($this->claimEventClass)(
			appId: AppIdentity::APP_ID,
			subjectRef: (string)$provision->getSubjectRef(),
			claimName: self::ORGANISATION_CLAIM,
			value: $parts['org'],
		);
		$this->dispatch(event: $claim);
		if ((string)$claim->getResult() !== 'ok') {
			return 'claim-refused';
		}

		return 'granted';
	}//end provisionAndClaim()

	/**
	 * Dispatch one of portaliq's events, which are Nextcloud events.
	 *
	 * @param object $event The event.
	 *
	 * @return void
	 */
	private function dispatch(object $event): void {
		if ($event instanceof Event) {
			$this->dispatcher->dispatchTyped($event);
		}
	}//end dispatch()
}//end class
