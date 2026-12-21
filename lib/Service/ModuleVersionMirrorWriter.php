<?php

/**
 * Module version mirror writer.
 *
 * Writes the two fields a module version mirrors from its module onto one version.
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
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a module's publication onto one of its versions, moved out of
 * ModuleVersionPublicationService to keep its coupling down.
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */
final class ModuleVersionMirrorWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $settingsService Resolves the module schema.
	 * @param LoggerInterface            $logger          The logger.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy the publication of a version's module onto the version.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param ObjectEntityInterface  $version The saved version.
	 *
	 * @return integer 1 when the version was written, else 0.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function followModule(ObjectServiceInterface $objects, ObjectEntityInterface $version): int {
		$mirror   = new ModuleVersionMirror();
		$moduleId = $mirror->referenceOf(value: (((array) $version->getObject())['module'] ?? null));
		if ($moduleId === null) {
			return 0;
		}

		try {
			$module = $objects->find(
				id: $moduleId,
				options: new ObjectFindOptions(
					register: $this->settingsService->getRegisterIdForObjectType('module'),
					schema: $this->settingsService->getSchemaIdForObjectType('module')
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$module = null;
		}

		$data = [];
		if ($module !== null) {
			$data = (array) $module->getObject();
		}

		if ($this->write(objects: $objects, version: $version, mirror: $mirror->mirrorOf(module: $data)) === true) {
			return 1;
		}

		return 0;
	}//end followModule()

	/**
	 * Write the mirror onto a version when it differs from what the version holds.
	 *
	 * The version is saved without validation: only the two mirrored fields
	 * change, and a version holding older data the schema no longer accepts
	 * must still follow its module.
	 *
	 * @param ObjectServiceInterface                                                   $objects The object service.
	 * @param ObjectEntityInterface                                                    $version The version.
	 * @param array{modulePublicationDate: string|null, moduleRegisteredBy: string|null} $mirror  The values to hold.
	 *
	 * @return boolean|null True when it was written, false when it was in step, null when the write failed.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function write(ObjectServiceInterface $objects, ObjectEntityInterface $version, array $mirror): ?bool {
		$data = (array) $version->getObject();
		if (($data['modulePublicationDate'] ?? null) === $mirror['modulePublicationDate']
			&& ($data['moduleRegisteredBy'] ?? null) === $mirror['moduleRegisteredBy']
		) {
			return false;
		}

		try {
			$objects->saveObject(
				object: array_merge($data, $mirror),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $version->getRegister(), schema: $version->getSchema()),
					uuid: $version->getUuid(),
					policy: new SavePolicy(validation: false)
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$rule = new ModuleVersionMirror();
			$this->logFailure(
				message: 'ModuleVersionPublicationService: could not copy the publication onto a version',
				context: ['uuid' => $version->getUuid(), 'error' => $e->getMessage()],
				depublishes: ($rule->isPublicNow(mirror: $data) === true && $rule->isPublicNow(mirror: $mirror) === false)
			);
			return null;
		}

		return true;
	}//end write()

	/**
	 * Log a mirror that could not be written or read: critical when it leaves a version public that should not be.
	 *
	 * @param string               $message     The message.
	 * @param array<string, mixed> $context     The context.
	 * @param boolean              $depublishes Whether the write would have taken a version out of public view.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function logFailure(string $message, array $context, bool $depublishes): void {
		if ($depublishes === true) {
			$this->logger->critical($message . '; the version stays public until a later copy onto it succeeds', $context);
			return;
		}

		$this->logger->error($message, $context);
	}//end logFailure()
}//end class
