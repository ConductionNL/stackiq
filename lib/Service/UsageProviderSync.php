<?php

/**
 * Keeps a usage's hidden provider equal to its application's supplier.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-002-the-application-page-lists-the-usages-of-the-application
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeTarget;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The supplier reads the usages of its products through the usage read rule
 * on `provider` (`aanbod-beheerder`, provider = $organisation). The usage
 * form hides `provider`, so a usage a municipality adds there carries none
 * and its supplier never sees it. The provider follows the usage's module:
 * UsageProviderListener sets it on every save, BackfillUsageProvider on the
 * usages saved before.
 *
 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-002-the-application-page-lists-the-usages-of-the-application
 * @SuppressWarnings(PHPMD.StaticAccess) RelationRefs reads relation values; SearchBounds::bounded() is the shared query guard.
*/
class UsageProviderSync {

	/**
	 * The module providers read in this request, by module uuid.
	 *
	 * @var array<string, string|null>
	 */
	private array $providers = [];

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterLookup         $lookup The OpenRegister object service.
	 * @param ObjectTypeLocatorInterface $types  The configured registers and schemas.
	 * @param LoggerInterface            $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OpenRegisterLookup $lookup,
		private readonly ObjectTypeLocatorInterface $types,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The change that makes a usage's provider its module's supplier, or [].
	 *
	 * A module without a known supplier changes nothing, so a provider set by
	 * hand on such a usage stays.
	 *
	 * @param array<string, mixed> $usage    The usage.
	 * @param string|null          $supplier The module's supplier uuid.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-002-the-application-page-lists-the-usages-of-the-application
	 */
	public static function patch(array $usage, ?string $supplier): array {
		if ($supplier === null || $supplier === '' || RelationRefs::ref(value: ($usage['provider'] ?? null)) === $supplier) {
			return [];
		}

		return ['provider' => $supplier];
	}//end patch()

	/**
	 * The supplier of the module a usage names, or null when it has none or cannot be read.
	 *
	 * @param array<string, mixed> $usage The usage.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-002-the-application-page-lists-the-usages-of-the-application
	 */
	public function supplierFor(array $usage): ?string {
		$moduleId = RelationRefs::ref(value: ($usage['module'] ?? null));
		$target   = ObjectTypeTarget::forObjectType(types: $this->types, objectType: 'module');
		if ($moduleId === null || $target === null) {
			return null;
		}

		if (array_key_exists($moduleId, $this->providers) === false) {
			$this->providers[$moduleId] = $this->readSupplier(moduleId: $moduleId, target: $target);
		}

		return $this->providers[$moduleId];
	}//end supplierFor()

	/**
	 * Set the provider on every stored usage whose provider is not its module's supplier.
	 *
	 * @return int The number of usages rewritten.
	 *
	 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-002-the-application-page-lists-the-usages-of-the-application
	 */
	public function backfill(): int {
		$target = ObjectTypeTarget::forObjectType(types: $this->types, objectType: 'usage');
		if ($target === null) {
			return 0;
		}

		$objects = $this->lookup->objectService();
		$found   = $objects->searchObjects(query: SearchBounds::bounded(query: ['@self' => $target]), _rbac: false, _multitenancy: false);
		$written = 0;
		if (is_array($found) === false) {
			return 0;
		}

		foreach (($found['results'] ?? $found) as $usage) {
			$usage = self::asRecord(usage: $usage);
			$uuid  = $usage['id'] ?? $usage['@self']['id'] ?? null;
			if (is_string($uuid) === false) {
				continue;
			}

			$patch = self::patch(usage: $usage, supplier: $this->supplierFor(usage: $usage));
			if ($patch === []) {
				continue;
			}

			unset($usage['@self']);
			$write = ['target' => $target, 'uuid' => $uuid, 'object' => array_merge($usage, $patch)];
			if ($this->writePatch(objects: $objects, write: $write) === true) {
				$written++;
			}
		}//end foreach

		return $written;
	}//end backfill()

	/**
	 * Save one usage with its patch applied; a failed save is logged and does not stop the run.
	 *
	 * @param object               $objects The OpenRegister object service.
	 * @param array<string, mixed> $write   `target` (the usage register and schema), `uuid` (the usage's uuid)
	 *                                      and `object` (the usage with its patch applied).
	 *
	 * @return bool Whether the usage was saved.
	 */
	private function writePatch(object $objects, array $write): bool {
		$uuid   = $write['uuid'];
		$target = new ObjectFindTarget(register: $write['target']['register'], schema: $write['target']['schema']);
		try {
			$options = new ObjectSaveOptions(target: $target, uuid: $uuid, extend: []);
			$objects->saveObject(object: $write['object'], options: $options, _rbac: false, _multitenancy: false);

			return true;
		} catch (Throwable $exception) {
			$this->logger->warning('UsageProviderSync: could not set the provider of a usage', ['usage' => $uuid, 'exception' => $exception->getMessage()]);

			return false;
		}//end try
	}//end writePatch()

	/**
	 * A search result as a plain record: an entity is serialised, anything
	 * that is not a record becomes an empty one.
	 *
	 * @param mixed $usage The search result.
	 *
	 * @return array<string, mixed> The record.
	 */
	private static function asRecord(mixed $usage): array {
		if (is_object($usage) === true && method_exists($usage, 'jsonSerialize') === true) {
			$usage = $usage->jsonSerialize();
		}

		if (is_array($usage) === false) {
			return [];
		}

		return $usage;

	}//end asRecord()

	/**
	 * Read a module's provider with RBAC off; null when absent or unreadable.
	 *
	 * @param string                            $moduleId The module uuid.
	 * @param array{register: int, schema: int} $target   The module register and schema.
	 *
	 * @return string|null
	 */
	private function readSupplier(string $moduleId, array $target): ?string {
		$module = $this->findModule(moduleId: $moduleId, target: $target);
		if ($module === null) {
			return null;
		}

		return RelationRefs::ref(value: (((array)$module->getObject())['provider'] ?? null));
	}//end readSupplier()

	/**
	 * Read one module object, or null when it is missing or cannot be read.
	 *
	 * @param string               $moduleId The module id.
	 * @param array<string, mixed> $target   The module register and schema.
	 *
	 * @return object|null The module object.
	 */
	private function findModule(string $moduleId, array $target): ?object {
		try {
			return $this->lookup->objectService()->find(
				id: $moduleId,
				options: new ObjectFindOptions(register: $target['register'], schema: $target['schema'], render: false, audit: false),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			$this->logger->warning('UsageProviderSync: could not read the module', ['module' => $moduleId, 'exception' => $exception->getMessage()]);
			return null;
		}
	}//end findModule()
}//end class
