<?php

/**
 * Marks a compliance claim verified for a reviewer outside the supplier.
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
 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-compliance-assessment/spec.md#requirement-a-claim-reads-verified-only-after-a-reviewer-outside-the-supplier-checks-it-req-clr-022
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The verify action. Every refusal is decided before the write; the write
 * itself runs with RBAC off because a reviewer of another organisation has no
 * update right on the supplier's record, and only the verification fields
 * change. ComplianceVerificationGuard refuses those fields on every other
 * write, so this is the only way to set them.
 *
 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-compliance-assessment/spec.md#requirement-a-claim-reads-verified-only-after-a-reviewer-outside-the-supplier-checks-it-req-clr-022
 * @SuppressWarnings(PHPMD.StaticAccess) ComplianceVerification holds the pure rules; RelationRefs is a pure reader of relation values.
*/
class ComplianceVerificationService {

	/**
	 * Whether this service is writing the verification fields right now.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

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
	 * Whether the current save is this service's own verify write.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-compliance-assessment/spec.md#requirement-a-claim-reads-verified-only-after-a-reviewer-outside-the-supplier-checks-it-req-clr-022
	 */
	public static function isWriting(): bool {
		return self::$writing;
	}//end isWriting()

	/**
	 * Mark a claim verified.
	 *
	 * @param string       $id           The compliancy uuid.
	 * @param string       $reviewer     The reviewer's display name.
	 * @param list<string> $groups       The reviewer's groups.
	 * @param string       $organisation The reviewer's active organisation uuid.
	 * @param string       $now          The ISO-8601 time to record.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-compliance-assessment/spec.md#requirement-a-claim-reads-verified-only-after-a-reviewer-outside-the-supplier-checks-it-req-clr-022
	 */
	public function verify(string $id, string $reviewer, array $groups, string $organisation, string $now): array {
		$scope = $this->scopeFor(id: $id, caller: ['groups' => $groups, 'organisation' => $organisation]);
		if ($scope === null) {
			return ['status' => 503, 'body' => ['message' => 'The compliance register is not configured']];
		}

		// The role is checked before any lookup, so a caller who may not verify learns nothing about which claims exist.
		if (array_intersect(ComplianceVerification::REVIEW_GROUPS, $groups) === []) {
			return ['status' => 403, 'body' => ['message' => 'Only a reviewer may mark a claim verified']];
		}

		$stamp = ['verifiedBy' => $reviewer, 'verifiedAt' => $now, 'verifiedByOrganisation' => $organisation];
		try {
			return $this->stampClaim(stamp: $stamp, scope: $scope) ?? ['status' => 200, 'body' => $stamp];
		} catch (Throwable $exception) {
			return $this->failureResponse(error: $exception, id: $id);
		}
	}//end verify()

	/**
	 * The reviewer's groups and organisation, the claim id and the compliancy and module targets, or null without a configured register.
	 *
	 * @param string               $id     The compliancy uuid.
	 * @param array<string, mixed> $caller The reviewer's `groups` and active `organisation`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function scopeFor(string $id, array $caller): ?array {
		$compliancy = $this->target(objectType: 'compliancy');
		$module     = $this->target(objectType: 'module');
		if ($compliancy === null || $module === null) {
			return null;
		}

		return ($caller + ['id' => $id, 'compliancy' => $compliancy, 'module' => $module]);
	}//end scopeFor()

	/**
	 * Look the claim up, refuse it when the reviewer may not verify it, and save it stamped.
	 *
	 * @param array<string, string> $stamp The verification stamp (verifiedBy, verifiedAt, verifiedByOrganisation).
	 * @param array<string, mixed>  $scope The claim `id`, the reviewer's `groups` and the `compliancy` and `module` targets.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null The refusal, or null once the claim is saved.
	 */
	private function stampClaim(array $stamp, array $scope): ?array {
		$objects = $this->lookup->objectService();
		$entity  = $objects->find(id: $scope['id'], options: new ObjectFindOptions(...$scope['compliancy']));
		if ($entity === null) {
			return ['status' => 404, 'body' => ['message' => 'Claim not found']];
		}

		$record  = (array)$entity->getObject();
		$refusal = $this->refusalFor(record: $record, scope: $scope);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->saveStamped(objects: $objects, record: array_merge($record, $stamp), target: $scope['compliancy'], id: $scope['id']);

		return null;
	}//end stampClaim()

	/**
	 * The refusal for a claim the reviewer may not verify, or null.
	 *
	 * @param array<string, mixed> $record The claim.
	 * @param array<string, mixed> $scope  The reviewer's `groups` and `organisation`, and the `module` target.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private function refusalFor(array $record, array $scope): ?array {
		$supplier = $this->supplierOf(record: $record, target: $scope['module']);
		$refusal  = ComplianceVerification::refusal(
			groups: $scope['groups'],
			organisation: $scope['organisation'],
			supplier: $supplier,
			record: $record
		);
		if ($refusal === null) {
			return null;
		}

		return ['status' => $refusal[0], 'body' => ['message' => $refusal[1]]];
	}//end refusalFor()

	/**
	 * The answer for a verification that threw: not found for an unknown id, otherwise a logged failure.
	 *
	 * @param Throwable $error What was thrown.
	 * @param string    $id    The compliancy uuid.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function failureResponse(Throwable $error, string $id): array {
		// OpenRegister throws its DoesNotExistException for an unknown id: the claim is missing, not the save failed.
		if (str_ends_with(get_class($error), 'DoesNotExistException') === true) {
			return ['status' => 404, 'body' => ['message' => 'Claim not found']];
		}

		$this->logger->error('ComplianceVerificationService: could not mark the claim verified', ['id' => $id, 'exception' => $error->getMessage()]);
		return ['status' => 500, 'body' => ['message' => 'Could not mark the claim verified']];
	}//end failureResponse()

	/**
	 * Saves the stamped claim system-wide, with the writing flag up so the
	 * verification guard lets the verified fields through.
	 *
	 * @param object                            $objects The OpenRegister ObjectService.
	 * @param array<string, mixed>              $record  The claim with its verification stamp.
	 * @param array{register: int, schema: int} $target  The compliancy register and schema.
	 * @param string                            $id      The compliancy uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-compliance-assessment/spec.md#requirement-a-claim-reads-verified-only-after-a-reviewer-outside-the-supplier-checks-it-req-clr-022
	 */
	private function saveStamped(object $objects, array $record, array $target, string $id): void {
		self::$writing = true;
		try {
			$findTarget = new ObjectFindTarget(register: $target['register'], schema: $target['schema']);
			$objects->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: $findTarget, uuid: $id, extend: []),
				_rbac: false,
				_multitenancy: false
			);
		} finally {
			self::$writing = false;
		}
	}//end saveStamped()

	/**
	 * The supplier organisation of a claim: its module's provider, or null when unknown.
	 *
	 * @param array<string, mixed>              $record The compliancy record.
	 * @param array{register: int, schema: int} $target The module register and schema.
	 *
	 * @return string|null
	 */
	private function supplierOf(array $record, array $target): ?string {
		$moduleId = RelationRefs::ref(value: ($record['module'] ?? null));
		if ($moduleId === null) {
			return null;
		}

		$module = $this->findModule(moduleId: $moduleId, target: $target);
		if ($module === null) {
			return null;
		}

		return RelationRefs::ref(value: (((array)$module->getObject())['provider'] ?? null));
	}//end supplierOf()

	/**
	 * A module, read without RBAC, multitenancy, rendering or audit trail.
	 *
	 * @param string                            $moduleId The module's id.
	 * @param array{register: int, schema: int} $target   The module register and schema.
	 *
	 * @return mixed The module entity, or null when there is none.
	 */
	private function findModule(string $moduleId, array $target): mixed {
		return $this->lookup->objectService()->find(
			id: $moduleId,
			options: new ObjectFindOptions(register: $target['register'], schema: $target['schema'], render: false, audit: false),
			_rbac: false,
			_multitenancy: false
		);
	}//end findModule()

	/**
	 * The configured register and schema of an object type, or null when either is missing.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return array{register: int, schema: int}|null
	 */
	private function target(string $objectType): ?array {
		$register = $this->types->getRegisterIdForObjectType($objectType);
		$schema   = $this->types->getSchemaIdForObjectType($objectType);
		if ($register === null || $schema === null) {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end target()
}//end class
