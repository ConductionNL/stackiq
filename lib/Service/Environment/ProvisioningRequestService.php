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

	/**
	 * The pattern each checked text field must match.
	 *
	 * @var array<string, string>
	 */
	private const PATTERNS = [
		'client'           => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
		'contact'          => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
		'uuid'             => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
		'organisationSlug' => '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/',
		'host'             => '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
		'appId'            => '/^[a-z0-9_\-]{1,64}$/',
		'version'          => '/^\d{1,4}(\.\d{1,6}){0,3}([-+][0-9A-Za-z.\-]{1,40})?$/',
	];

	/**
	 * The values each choice field allows.
	 *
	 * @var array<string, list<string>>
	 */
	private const CHOICES = [
		'stage' => ['accept', 'production'],
		'size'  => ['s', 'm', 'l'],
	];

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
			$error = 'This address is already an environment or an open order';
			return ['status' => Http::STATUS_UNPROCESSABLE_ENTITY, 'body' => ['error' => $error]];
		}

		$request = array_merge($request, ['status' => 'requested', 'requestedAt' => $now->format(DATE_ATOM)]);
		$options = new ObjectSaveOptions(target: $this->target(schema: self::SCHEMA));
		$saved   = $this->objects()->saveObject(object: $request, options: $options, _rbac: true, _multitenancy: false);

		return ['status' => Http::STATUS_CREATED, 'body' => array_merge($request, ['id' => $saved->getUuid()])];
	}//end order()

	/**
	 * Apply one reading of the portal and the probe to one request.
	 *
	 * @param string              $uuid    The request uuid.
	 * @param ProvisioningSignals $signals The reading (see ProvisioningSignals).
	 *
	 * @return array<string, mixed>|null The fields that changed; null when the request does not exist.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function advance(string $uuid, ProvisioningSignals $signals): ?array {
		$request = $this->find(uuid: $uuid);
		if ($request === null) {
			return null;
		}

		$patch = $this->status->decide(request: $request, signals: $signals);
		if ($patch === []) {
			return [];
		}

		if (($patch['status'] ?? null) === 'ready') {
			$patch['environment'] = $this->recordEnvironment(request: $request);
		}

		$this->persist(row: array_merge($request, $patch), options: $this->saveOptions(schema: self::SCHEMA, uuid: $uuid));

		return $patch;
	}//end advance()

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
		return $this->environmentAnswersOn(host: $host) === true || $this->openOrderFor(host: $host) === true;
	}//end hostTaken()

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
		$order['host'] = strtolower(trim((string) ($order['host'] ?? '')));

		return array_merge(
			[
				'client'           => $this->match(value: $order['client'] ?? null, field: 'client'),
				'organisationSlug' => $this->match(value: $order['organisationSlug'] ?? null, field: 'organisationSlug'),
				'stage'            => $this->oneOf(value: $order['stage'] ?? null, field: 'stage'),
				'host'             => $this->match(value: $order['host'], field: 'host'),
				'apps'             => $this->apps(apps: $order['apps'] ?? null),
				'outgoingMail'     => (($order['outgoingMail'] ?? false) === true),
			],
			$this->optional(order: $order)
		);
	}//end clean()

	/**
	 * The optional fields of an order that are filled in: size and contact.
	 *
	 * @param array<string, mixed> $order The order form.
	 *
	 * @return array<string, string>
	 *
	 * @throws InvalidArgumentException When a filled-in field is malformed.
	 */
	private function optional(array $order): array {
		$fields = [];
		if (($order['size'] ?? '') !== '') {
			$fields['size'] = $this->oneOf(value: $order['size'], field: 'size');
		}

		if (($order['contact'] ?? '') !== '') {
			$fields['contact'] = $this->match(value: $order['contact'], field: 'contact');
		}

		return $fields;
	}//end optional()

	/**
	 * The apps of an order: at least one, each an app id with an optional version pin, each kept once.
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
			$entry = $this->app(app: (array) $app);
			$clean[$entry['appId']] = $entry;
		}

		return array_values($clean);
	}//end apps()

	/**
	 * One app of an order.
	 *
	 * @param array<string, mixed> $app The app as posted.
	 *
	 * @return array{appId: string, version?: string}
	 *
	 * @throws InvalidArgumentException When it is malformed.
	 */
	private function app(array $app): array {
		$entry = ['appId' => $this->match(value: $app['appId'] ?? null, field: 'appId')];
		if (($app['version'] ?? '') !== '') {
			$entry['version'] = $this->match(value: $app['version'], field: 'version');
		}

		return $entry;
	}//end app()

	/**
	 * A string that matches the field's pattern.
	 *
	 * @param mixed  $value The value.
	 * @param string $field The field, a key of PATTERNS.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it does not match.
	 */
	private function match(mixed $value, string $field): string {
		if (is_string($value) === false || preg_match(self::PATTERNS[$field], $value) !== 1) {
			throw new InvalidArgumentException($field.' is missing or malformed');
		}

		return $value;
	}//end match()

	/**
	 * One of the field's allowed values.
	 *
	 * @param mixed  $value The value.
	 * @param string $field The field, a key of CHOICES.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not allowed.
	 */
	private function oneOf(mixed $value, string $field): string {
		if (in_array($value, self::CHOICES[$field], true) === false) {
			throw new InvalidArgumentException($field.' must be one of '.implode(', ', self::CHOICES[$field]));
		}

		return (string) $value;
	}//end oneOf()

	/**
	 * Whether an environment answers on the address, as its main or another address.
	 *
	 * @param string $host The address.
	 *
	 * @return boolean
	 */
	private function environmentAnswersOn(string $host): bool {
		$rows = array_merge(
			$this->rows(schema: self::ENVIRONMENT, filter: ['host' => $host]),
			$this->rows(schema: self::ENVIRONMENT, filter: ['otherHosts' => $host])
		);
		foreach ($rows as $row) {
			$hosts = array_merge([$row['host'] ?? ''], (array) ($row['otherHosts'] ?? []));
			if (in_array($host, array_map('strtolower', array_map('strval', $hosts)), true) === true) {
				return true;
			}
		}

		return false;
	}//end environmentAnswersOn()

	/**
	 * Whether an order for the address exists that has not failed.
	 *
	 * @param string $host The address.
	 *
	 * @return boolean
	 */
	private function openOrderFor(string $host): bool {
		foreach ($this->rows(schema: self::SCHEMA, filter: ['host' => $host]) as $row) {
			if (strtolower((string) ($row['host'] ?? '')) === $host && ($row['status'] ?? null) !== 'failed') {
				return true;
			}
		}

		return false;
	}//end openOrderFor()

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

		return $this->persist(row: $environment, options: $this->saveOptions(schema: self::ENVIRONMENT, uuid: $uuid));
	}//end recordEnvironment()

	/**
	 * Where an object of a schema is saved.
	 *
	 * @param string      $schema The schema slug.
	 * @param string|null $uuid   The uuid of an existing object.
	 *
	 * @return ObjectSaveOptions
	 */
	private function saveOptions(string $schema, ?string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(target: $this->target(schema: $schema), uuid: $uuid);
	}//end saveOptions()

	/**
	 * The target of a schema in stackiq's register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectFindTarget
	 */
	private function target(string $schema): ObjectFindTarget {
		return new ObjectFindTarget(register: self::REGISTER, schema: $schema);
	}//end target()

	/**
	 * Save one object as the system and return its uuid.
	 *
	 * @param array<string, mixed> $row     The object.
	 * @param ObjectSaveOptions    $options Where it is saved.
	 *
	 * @return string
	 */
	private function persist(array $row, ObjectSaveOptions $options): string {
		return (string) $this->objects()->saveObject(object: $row, options: $options, _rbac: false, _multitenancy: false)->getUuid();
	}//end persist()

	/**
	 * One stored request, read as the system.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(string $uuid): ?array {
		if (preg_match(self::PATTERNS['uuid'], $uuid) !== 1) {
			return null;
		}

		$options = new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA);
		$entity  = $this->objects()->find(id: $uuid, options: $options, _rbac: false, _multitenancy: false);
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
		$query  = array_merge(['@self' => ['register' => self::REGISTER, 'schema' => $schema], '_limit' => 50], $filter);
		$result = $this->objects()->searchObjects(query: $query, _rbac: false, _multitenancy: false);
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
