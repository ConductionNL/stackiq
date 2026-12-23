<?php

/**
 * Provisioning request service.
 *
 * Records an order for a new environment and moves it along the status flow.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use Psr\Container\ContainerInterface;

/**
 * Staff order a new environment (REQ-EPR-001): the order is checked, refused with 422 when its
 * address is already an environment or an open order, and stored as a provisioning request in
 * `requested`. Sending it to the portal is integriq's flow (REQ-EPR-002); this service only
 * applies what the portal and the probe report back, through ProvisioningStatus (REQ-EPR-003).
 * A request that becomes ready records its environment as active.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
 */
class ProvisioningRequestService {

	public const REGISTER = 'stackiq';

	public const SCHEMA = 'provisioningRequest';

	public const ENVIRONMENT = 'clientEnvironment';

	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	private const SLUG = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/';

	private const HOST = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

	private const APP_ID = '/^[a-z0-9_\-]{1,64}$/';

	private const VERSION = '/^\d{1,4}(\.\d{1,6}){0,3}([-+][0-9A-Za-z.\-]{1,40})?$/';

	private const STAGES = ['accept', 'production'];

	private const SIZES = ['s', 'm', 'l'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 * @param ProvisioningStatus $status    The status flow.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ProvisioningStatus $status,
	) {
	}//end __construct()

	/**
	 * Record one order.
	 *
	 * @param array<string, mixed> $order The order form: client, organisationSlug, stage, host, apps, size, outgoingMail, contact.
	 * @param DateTimeImmutable    $now   The time of the order.
	 *
	 * @return array{status: int, body: array<string, mixed>} 201 with the request, 400 for a malformed order,
	 *                                                         422 when the address is taken.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
	 */
	public function order(array $order, DateTimeImmutable $now): array {
		try {
			$request = $this->clean(order: $order);
		} catch (InvalidArgumentException $e) {
			return ['status' => Http::STATUS_BAD_REQUEST, 'body' => ['error' => $e->getMessage()]];
		}

		if ($this->hostTaken(host: $request['host']) === true) {
			return [
				'status' => Http::STATUS_UNPROCESSABLE_ENTITY,
				'body'   => ['error' => 'This address is already an environment or an open order'],
			];
		}

		$request['status']      = 'requested';
		$request['requestedAt'] = $now->format(DATE_ATOM);
		$saved = $this->objects()->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: true,
			_multitenancy: false
		);

		return ['status' => Http::STATUS_CREATED, 'body' => array_merge($request, ['id' => $saved->getUuid()])];
	}//end order()

	/**
	 * Apply what the portal and the probe report for one request.
	 *
	 * @param string               $uuid    The request uuid.
	 * @param array<string, mixed> $signals The signals: pr, argo, installed (see ProvisioningStatus).
	 * @param DateTimeImmutable    $now     The time of the reading.
	 *
	 * @return array<string, mixed>|null The fields that changed; null when the request does not exist.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function advance(string $uuid, array $signals, DateTimeImmutable $now): ?array {
		$request = $this->find(uuid: $uuid);
		if ($request === null) {
			return null;
		}

		$patch = $this->status->decide(request: $request, signals: $signals, now: $now);
		if ($patch === []) {
			return [];
		}

		if (($patch['status'] ?? null) === 'ready') {
			$patch['environment'] = $this->recordEnvironment(request: $request);
		}

		$this->save(row: array_merge($request, $patch), schema: self::SCHEMA, uuid: $uuid);

		return $patch;
	}//end advance()

	/**
	 * Check an order and keep only the fields of a request.
	 *
	 * @param array<string, mixed> $order The order form.
	 *
	 * @return array<string, mixed> The request fields.
	 *
	 * @throws InvalidArgumentException When a field is missing or malformed.
	 */
	private function clean(array $order): array {
		$request = [
			'client'           => $this->match(value: $order['client'] ?? null, pattern: self::UUID, field: 'client'),
			'organisationSlug' => $this->match(value: $order['organisationSlug'] ?? null, pattern: self::SLUG, field: 'organisationSlug'),
			'stage'            => $this->oneOf(value: $order['stage'] ?? null, allowed: self::STAGES, field: 'stage'),
			'host'             => $this->match(value: strtolower(trim((string) ($order['host'] ?? ''))), pattern: self::HOST, field: 'host'),
			'apps'             => $this->apps(apps: $order['apps'] ?? null),
			'outgoingMail'     => (($order['outgoingMail'] ?? false) === true),
		];

		$size = ($order['size'] ?? '');
		if ($size !== '') {
			$request['size'] = $this->oneOf(value: $size, allowed: self::SIZES, field: 'size');
		}

		$contact = ($order['contact'] ?? '');
		if ($contact !== '') {
			$request['contact'] = $this->match(value: $contact, pattern: self::UUID, field: 'contact');
		}

		return $request;
	}//end clean()

	/**
	 * The apps of an order: at least one, each an app id with an optional version pin.
	 *
	 * @param mixed $apps The apps as posted.
	 *
	 * @return list<array{appId: string, version?: string}>
	 *
	 * @throws InvalidArgumentException When the list is empty or an entry is malformed.
	 */
	private function apps(mixed $apps): array {
		if (is_array($apps) === false || $apps === [] || array_is_list($apps) === false) {
			throw new InvalidArgumentException('apps must list at least one app');
		}

		$clean = [];
		foreach ($apps as $app) {
			$app   = (array) $app;
			$entry = ['appId' => $this->match(value: $app['appId'] ?? null, pattern: self::APP_ID, field: 'apps.appId')];
			if (($app['version'] ?? '') !== '') {
				$entry['version'] = $this->match(value: $app['version'], pattern: self::VERSION, field: 'apps.version');
			}

			$clean[$entry['appId']] = $entry;
		}

		return array_values($clean);
	}//end apps()

	/**
	 * A string that matches a pattern.
	 *
	 * @param mixed  $value   The value.
	 * @param string $pattern The pattern.
	 * @param string $field   The field name for the error.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it does not match.
	 */
	private function match(mixed $value, string $pattern, string $field): string {
		if (is_string($value) === false || preg_match($pattern, $value) !== 1) {
			throw new InvalidArgumentException($field.' is missing or malformed');
		}

		return $value;
	}//end match()

	/**
	 * A string out of a fixed list.
	 *
	 * @param mixed        $value   The value.
	 * @param list<string> $allowed The allowed values.
	 * @param string       $field   The field name for the error.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not in the list.
	 */
	private function oneOf(mixed $value, array $allowed, string $field): string {
		if (in_array($value, $allowed, true) === false) {
			throw new InvalidArgumentException($field.' must be one of '.implode(', ', $allowed));
		}

		return (string) $value;
	}//end oneOf()

	/**
	 * Whether an address is already an environment (main or other address) or an order that has not failed.
	 *
	 * @param string $host The address.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
	 */
	public function hostTaken(string $host): bool {
		$environments = array_merge(
			$this->rows(schema: self::ENVIRONMENT, filter: ['host' => $host]),
			$this->rows(schema: self::ENVIRONMENT, filter: ['otherHosts' => $host])
		);
		foreach ($environments as $row) {
			$hosts = array_merge([(string) ($row['host'] ?? '')], array_map('strval', (array) ($row['otherHosts'] ?? [])));
			if (in_array($host, array_map('strtolower', $hosts), true) === true) {
				return true;
			}
		}

		foreach ($this->rows(schema: self::SCHEMA, filter: ['host' => $host]) as $row) {
			if (strtolower((string) ($row['host'] ?? '')) === $host && ($row['status'] ?? null) !== 'failed') {
				return true;
			}
		}

		return false;
	}//end hostTaken()

	/**
	 * Record the environment of a ready request as an active platform environment.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return string The environment uuid.
	 */
	private function recordEnvironment(array $request): string {
		$environment = [
			'name'   => (string) $request['host'],
			'host'   => (string) $request['host'],
			'kind'   => 'platform',
			'source' => 'platform',
			'client' => (string) $request['client'],
			'status' => 'active',
		];
		$uuid        = null;
		if (is_string($request['environment'] ?? null) === true) {
			$uuid = $request['environment'];
		}

		return $this->save(row: $environment, schema: self::ENVIRONMENT, uuid: $uuid);
	}//end recordEnvironment()

	/**
	 * Save one object as the system and return its uuid.
	 *
	 * @param array<string, mixed> $row    The object.
	 * @param string               $schema The schema slug.
	 * @param string|null          $uuid   The uuid of an existing object.
	 *
	 * @return string
	 */
	private function save(array $row, string $schema, ?string $uuid): string {
		$saved = $this->objects()->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema), uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);

		return (string) $saved->getUuid();
	}//end save()

	/**
	 * One stored request, read as the system.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(string $uuid): ?array {
		if (preg_match(self::UUID, $uuid) !== 1) {
			return null;
		}

		$entity = $this->objects()->find(
			id: $uuid,
			options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA),
			_rbac: false,
			_multitenancy: false
		);

		if ($entity === null) {
			return null;
		}

		return (array) ($entity->getObject() ?? []);
	}//end find()

	/**
	 * The stored objects of a schema that match a field filter, read as the system.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $filter The field filter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filter): array {
		$result = $this->objects()->searchObjects(
			query: array_merge(['@self' => ['register' => self::REGISTER, 'schema' => $schema], '_limit' => 50], $filter),
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($result) === false) {
			return [];
		}

		$rows = [];
		foreach ($result as $entity) {
			if ($entity instanceof ObjectEntityInterface) {
				$rows[] = (array) ($entity->getObject() ?? []);
			}
		}

		return $rows;
	}//end rows()

	/**
	 * OpenRegister's object service.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(): ObjectServiceInterface {
		return $this->container->get(ObjectServiceInterface::class);
	}//end objects()
}//end class
