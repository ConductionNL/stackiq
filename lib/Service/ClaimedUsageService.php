<?php

/**
 * Stackiq ClaimedUsageService
 *
 * The usages other organisations claim of a supplier's products, and the
 * supplier's answer to each: accepted or declined. The usage stays the
 * claiming organisation's record either way; only the answer, its date and
 * the answering user are written on it.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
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
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists and answers the usages claimed of the active organisation's products.
 *
 * A claimed usage has the active organisation as `provider`, is owned
 * (`@self.organisation`) by another organisation, and has no
 * `providerResponse` yet. Only a member of the provider answers, and that
 * check runs before anything is written.
 *
 * @spec openspec/changes/archive/2026-11-24-supplier-accepts-claimed-usage/specs/aanbod-listings/spec.md#requirement-a-supplier-answers-the-usages-claimed-of-its-products-req-010
 */
class ClaimedUsageService {

	/**
	 * The answers a supplier can give.
	 *
	 * @var array<int, string>
	 */
	public const ANSWERS = ['accepted', 'declined'];

	/**
	 * The relations a listed claim is shown with.
	 *
	 * @var array<int, string>
	 */
	private const EXTEND = ['consumer', 'module', 'moduleVersion'];

	/**
	 * Constructor.
	 *
	 * @param IAppManager                   $appManager App manager, to find OpenRegister.
	 * @param ContainerInterface            $container  Container, for OpenRegister's services.
	 * @param IUserSession                  $userSession The session.
	 * @param LoggerInterface               $logger      The logger.
	 * @param RegisterConfigReaderInterface $settings    The register and the usage schema.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settings,
	) {
	}//end __construct()

	/**
	 * The unanswered usages other organisations claim of the active organisation's products.
	 *
	 * @return array{status: string, organisation: string|null, results: array<int, array<string, mixed>>}
	 *   status `ok`, or `no_organisation` / `unavailable` with no results; `organisation`
	 *   is the active organisation the claims are of, so a page shows them only on its own page.
	 *
	 * @spec openspec/changes/archive/2026-11-24-supplier-accepts-claimed-usage/specs/aanbod-listings/spec.md#requirement-a-supplier-answers-the-usages-claimed-of-its-products-req-010
	 */
	public function claimed(): array {
		$where = $this->where();
		if ($where['status'] !== 'ok') {
			return ['status' => $where['status'], 'organisation' => $where['supplier'], 'results' => []];
		}

		$supplier = (string)$where['supplier'];
		try {
			$found = $this->lookup()->objectService()->searchObjectsPaginated(
				query: [
					'@self'    => $where['location'],
					'provider' => $supplier,
					'_extend'  => self::EXTEND,
					'_limit'   => 500,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Exception $e) {
			$this->logger->warning('Stackiq: claimed usages could not be read', ['exception' => $e->getMessage()]);
			return ['status' => 'unavailable', 'organisation' => $supplier, 'results' => []];
		}

		$claims = array_map(fn (mixed $row): ?array => $this->claim(row: $row, supplier: $supplier), (array)($found['results'] ?? []));

		$claims = array_values(array_filter($claims, static fn (?array $claim): bool => $claim !== null));

		return ['status' => 'ok', 'organisation' => $supplier, 'results' => $claims];
	}//end claimed()

	/**
	 * Record the active organisation's answer on a usage claimed of its product.
	 *
	 * @param string $uuid   The usage.
	 * @param string $answer `accepted` or `declined`.
	 *
	 * @return array{status: string, usage?: array<string, mixed>}
	 *   status `ok`; `invalid` for another answer; `no_organisation`; `not_found`;
	 *   `forbidden` when the active organisation is not the usage's provider,
	 *   or the usage is its own; `unavailable` when OpenRegister fails.
	 *
	 * @spec openspec/changes/archive/2026-11-24-supplier-accepts-claimed-usage/specs/aanbod-listings/spec.md#requirement-a-supplier-answers-the-usages-claimed-of-its-products-req-010
	 */
	public function answer(string $uuid, string $answer): array {
		if (in_array($answer, self::ANSWERS, true) === false || trim($uuid) === '') {
			return ['status' => 'invalid'];
		}

		$where = $this->where();
		if ($where['status'] !== 'ok') {
			return ['status' => $where['status']];
		}

		try {
			$objectService = $this->lookup()->objectService();
		} catch (Exception $e) {
			return ['status' => 'unavailable'];
		}

		return $this->answerFound(objectService: $objectService, act: ['uuid' => $uuid, 'answer' => $answer] + $where);
	}//end answer()

	/**
	 * Record an answer given on the portal by a member of the usage's provider.
	 *
	 * The portal subject has no active organisation, so the provider is read
	 * from the usage itself and the user must be one of that organisation's
	 * members. The check runs before anything is written.
	 *
	 * @param string $uuid   The usage.
	 * @param string $answer `accepted` or `declined`.
	 * @param string $userId The Nextcloud user id the portal session belongs to.
	 *
	 * @return array{status: string, usage?: array<string, mixed>}
	 *   status `ok`; `invalid` for another answer or a missing usage or user;
	 *   `not_found`; `forbidden` when the user is not a member of the usage's
	 *   provider, or the provider owns the usage; `unavailable` when OpenRegister fails.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
	 */
	public function answerAsMember(string $uuid, string $answer, string $userId): array {
		if ($this->isUsableAnswer(uuid: $uuid, answer: $answer, userId: $userId) === false) {
			return ['status' => 'invalid'];
		}

		$found = $this->usageOf(uuid: $uuid);
		if ($found['status'] !== 'ok') {
			return ['status' => $found['status']];
		}

		if ($this->mayAnswer(usage: $found['usage'], userId: $userId, uuid: $uuid) === false) {
			return ['status' => 'forbidden'];
		}

		return $this->write(objectService: $found['objectService'], usage: $found['usage'], answer: $answer, answeredBy: $userId);
	}//end answerAsMember()

	/**
	 * Whether the answer is one of the known answers and the usage and user are named.
	 *
	 * @param string $uuid   The usage.
	 * @param string $answer The answer given.
	 * @param string $userId The Nextcloud user id.
	 *
	 * @return bool
	 */
	private function isUsableAnswer(string $uuid, string $answer, string $userId): bool {
		return in_array($answer, self::ANSWERS, true) === true && trim($uuid) !== '' && trim($userId) !== '';
	}//end isUsableAnswer()

	/**
	 * Find a usage with the object service that stores it.
	 *
	 * @param string $uuid The usage.
	 *
	 * @return array{status: string, objectService?: mixed, usage?: mixed}
	 *   status `ok` with both; `unavailable` without a usage register or object service; `not_found`.
	 */
	private function usageOf(string $uuid): array {
		$store = $this->storeOrNull();
		if ($store === null) {
			return ['status' => 'unavailable'];
		}

		$usage = $this->findUsage(objectService: $store['objectService'], uuid: $uuid, location: $store['location']);
		if ($usage === null) {
			return ['status' => 'not_found'];
		}

		return ['status' => 'ok', 'objectService' => $store['objectService'], 'usage' => $usage];
	}//end usageOf()

	/**
	 * Where the usages live and the object service that stores them, or null when either is missing.
	 *
	 * @return array{objectService: mixed, location: array{register: mixed, schema: mixed}}|null
	 */
	private function storeOrNull(): ?array {
		$location = $this->usageLocation();
		if ($location === null) {
			return null;
		}

		try {
			return ['objectService' => $this->lookup()->objectService(), 'location' => $location];
		} catch (Exception $e) {
			return null;
		}
	}//end storeOrNull()

	/**
	 * Whether the user may answer for the usage: a member of its provider, never on the provider's own record.
	 *
	 * The check runs before anything is written; a refusal is logged.
	 *
	 * @param mixed  $usage  The usage.
	 * @param string $userId The Nextcloud user id.
	 * @param string $uuid   The usage's uuid, for the log.
	 *
	 * @return bool
	 */
	private function mayAnswer(mixed $usage, string $userId, string $uuid): bool {
		$provider = (string)($this->partyId(party: ($usage->getObject()['provider'] ?? null)) ?? '');
		$allowed = $provider !== ''
			&& $this->isClaimOf(usage: $usage, supplier: $provider) === true
			&& $this->isMember(userId: $userId, organisation: $provider) === true;
		if ($allowed === true) {
			return true;
		}

		$this->logger->warning(
			'Stackiq: refused a portal answer on a usage by a user who is not a member of its provider',
			['usage' => $uuid, 'user' => $userId]
		);
		return false;
	}//end mayAnswer()

	/**
	 * Whether a user is a member of an organisation, as OpenRegister records it.
	 *
	 * @param string $userId       The Nextcloud user id.
	 * @param string $organisation The organisation's uuid.
	 *
	 * @return bool False when the organisation cannot be read.
	 */
	private function isMember(string $userId, string $organisation): bool {
		try {
			$entity = $this->container->get('OCA\OpenRegister\Db\OrganisationMapper')->findByUuid($organisation);
		} catch (\Throwable $e) {
			$this->logger->warning('Stackiq: the provider of a usage could not be read', ['organisation' => $organisation, 'exception' => $e->getMessage()]);
			return false;
		}

		return $entity->hasUser($userId);
	}//end isMember()

	/**
	 * The active organisation and where the usages live, or why there is none.
	 *
	 * @return array{status: string, supplier: string|null, location?: array{register: mixed, schema: mixed}}
	 *   status `ok` with both; `no_organisation` without an active organisation;
	 *   `unavailable` when the usage register is not configured.
	 */
	private function where(): array {
		$supplier = $this->lookup()->activeOrganisationUuid();
		if ($supplier === null) {
			return ['status' => 'no_organisation', 'supplier' => null];
		}

		$location = $this->usageLocation();
		if ($location === null) {
			return ['status' => 'unavailable', 'supplier' => $supplier];
		}

		return ['status' => 'ok', 'supplier' => $supplier, 'location' => $location];
	}//end where()

	/**
	 * Record the answer on the usage once it is found and the supplier is its provider.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param array<string, mixed>   $act           The usage `uuid`, the `answer`, the `supplier` and the `location`.
	 *
	 * @return array{status: string, usage?: array<string, mixed>}
	 */
	private function answerFound(ObjectServiceInterface $objectService, array $act): array {
		$uuid     = (string)$act['uuid'];
		$supplier = (string)$act['supplier'];
		$usage    = $this->findUsage(objectService: $objectService, uuid: $uuid, location: (array)$act['location']);
		if ($usage === null) {
			return ['status' => 'not_found'];
		}

		// The access check, before any write: only the provider answers, and never on its own record.
		if ($this->isClaimOf(usage: $usage, supplier: $supplier) === false) {
			$this->logger->warning(
				'Stackiq: refused an answer on a usage by an organisation that is not its provider',
				['usage' => $uuid, 'organisation' => $supplier]
			);
			return ['status' => 'forbidden'];
		}

		return $this->write(
			objectService: $objectService,
			usage: $usage,
			answer: (string)$act['answer'],
			answeredBy: (string)($this->userSession->getUser()?->getUID() ?? '')
		);
	}//end answerFound()

	/**
	 * The usage, read as the system, or null when it is not found.
	 *
	 * @param ObjectServiceInterface             $objectService OpenRegister's object service.
	 * @param string                             $uuid          The usage.
	 * @param array{register: mixed, schema: mixed} $location   The register and schema of the usages.
	 *
	 * @return ObjectEntityInterface|null
	 */
	private function findUsage(ObjectServiceInterface $objectService, string $uuid, array $location): ?ObjectEntityInterface {
		try {
			return $objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $location['register'], schema: $location['schema']),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Exception $e) {
			return null;
		}
	}//end findUsage()

	/**
	 * Save the answer on the usage, keeping its owner and organisation.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param ObjectEntityInterface  $usage         The usage.
	 * @param string                 $answer        The answer.
	 * @param string                 $answeredBy    The user id of the supplier's member who answered.
	 *
	 * @return array{status: string, usage?: array<string, mixed>}
	 */
	private function write(ObjectServiceInterface $objectService, ObjectEntityInterface $usage, string $answer, string $answeredBy): array {
		$data = $usage->getObject();
		$data['providerResponse']   = $answer;
		$data['providerResponseAt'] = date(DATE_ATOM);
		$data['providerResponseBy'] = $answeredBy;
		$data['@self'] = array_filter(
			['organisation' => $usage->getOrganisation(), 'owner' => $usage->getOwner()],
			static fn (?string $value): bool => $value !== null
		);

		try {
			$saver = new ObjectSaver();
			$saved = $saver->save(
				objectService: $objectService,
				object: $data,
				target: $saver->target(register: $usage->getRegister(), schema: $usage->getSchema(), uuid: $usage->getUuid()),
				checks: ['rbac' => false, 'multitenancy' => false]
			);
		} catch (Exception $e) {
			$this->logger->error('Stackiq: the answer on a claimed usage was not saved', ['usage' => $usage->getUuid(), 'exception' => $e->getMessage()]);
			return ['status' => 'unavailable'];
		}

		return ['status' => 'ok', 'usage' => $saved->getObject()];
	}//end write()

	/**
	 * Whether a usage is a claim of the supplier's product: the supplier is its
	 * provider and another organisation owns it.
	 *
	 * @param ObjectEntityInterface $usage    The usage.
	 * @param string                $supplier The active organisation.
	 *
	 * @return bool
	 */
	private function isClaimOf(ObjectEntityInterface $usage, string $supplier): bool {
		$provider = $this->partyId(party: ($usage->getObject()['provider'] ?? null));
		return $provider === $supplier && $usage->getOrganisation() !== $supplier;
	}//end isClaimOf()

	/**
	 * A found row as a listed claim, or null when it is not an unanswered claim of the supplier.
	 *
	 * @param mixed  $row      The row: an entity or a serialised array.
	 * @param string $supplier The active organisation.
	 *
	 * @return array<string, mixed>|null
	 */
	private function claim(mixed $row, string $supplier): ?array {
		[$data, $self] = $this->rowParts(row: $row);
		// Only an unanswered usage of the supplier's product that another organisation owns.
		$refused = [
			$this->partyId(party: ($data['provider'] ?? null)) !== $supplier,
			in_array(($self['organisation'] ?? null), [null, $supplier], true),
			in_array(($data['providerResponse'] ?? null), self::ANSWERS, true),
		];
		if (in_array(true, $refused, true) === true) {
			return null;
		}

		return $this->entry(data: $data, self: $self);
	}//end claim()

	/**
	 * The claim row of an unanswered usage.
	 *
	 * @param array<string, mixed> $data The usage data.
	 * @param array<string, mixed> $self The usage's @self block.
	 *
	 * @return array<string, string> The row.
	 */
	private function entry(array $data, array $self): array {
		return [
			'id'            => (string)($self['id'] ?? $data['id'] ?? ''),
			'organisation'  => $this->label(value: ($data['consumer'] ?? null)),
			'module'        => $this->label(value: ($data['module'] ?? null)),
			'moduleVersion' => $this->label(value: ($data['moduleVersion'] ?? null)),
			'claimedAt'     => (string)($self['created'] ?? ''),
		];
	}//end entry()

	/**
	 * The data and @self of a found row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
	 */
	private function rowParts(mixed $row): array {
		if ($row instanceof ObjectEntityInterface) {
			$data = $row->getObject();
			return [$data, ['id' => $row->getUuid(), 'organisation' => $row->getOrganisation(), 'created' => ($data['@self']['created'] ?? null)]];
		}

		if (is_array($row) === true) {
			return [$row, (array)($row['@self'] ?? [])];
		}

		return [[], []];
	}//end rowParts()

	/**
	 * A relation as shown: its name or title when expanded, else its id.
	 *
	 * @param mixed $value The relation.
	 *
	 * @return string
	 */
	private function label(mixed $value): string {
		if (is_array($value) === true) {
			return (string)($value['name'] ?? $value['title'] ?? $value['id'] ?? '');
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end label()

	/**
	 * A party reference as an id: a uuid string, or an expanded object's id.
	 *
	 * @param mixed $party The reference.
	 *
	 * @return string|null
	 */
	private function partyId(mixed $party): ?string {
		if (is_array($party) === true) {
			$party = ($party['id'] ?? null);
		}

		if (is_scalar($party) === false || (string)$party === '') {
			return null;
		}

		return (string)$party;
	}//end partyId()

	/**
	 * The register and schema of the usages, or null when they are not configured.
	 *
	 * @return array{register: mixed, schema: mixed}|null
	 */
	private function usageLocation(): ?array {
		$config   = $this->settings->getVoorzieningenConfig();
		$register = ($config['register'] ?? null);
		$schema   = ($config['gebruik_schema'] ?? null);
		if (in_array($register, [null, ''], true) === true || in_array($schema, [null, ''], true) === true) {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end usageLocation()

	/**
	 * OpenRegister's lookups for this request.
	 *
	 * @return OpenRegisterLookup
	 */
	private function lookup(): OpenRegisterLookup {
		return new OpenRegisterLookup(
			appManager: $this->appManager,
			container: $this->container,
			userSession: $this->userSession,
			logger: $this->logger
		);
	}//end lookup()
}//end class
