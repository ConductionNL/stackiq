<?php

/**
 * Contact person user details answer
 *
 * The parts of the contact-persons-with-user-details answer: the contact person
 * objects as plain arrays, and the logged 500 when the lookup fails.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Build the contact-persons-with-user-details answer.
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 */
class ContactPersonUserDetailsAnswer {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a failed lookup.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Contact person objects as the plain arrays the JSON answer carries.
	 *
	 * @param iterable $contactPersons The contact person objects.
	 *
	 * @return array<int, array<string, mixed>> One array per contact person: id, uuid, object, register, schema, created, modified.
	 *
	 * @spec openspec/specs/contactpersonen-api/spec.md
	 */
	public function rows(iterable $contactPersons): array {
		$rows = [];
		foreach ($contactPersons as $contactPerson) {
			$rows[] = [
				'id' => $contactPerson->getId(),
				'uuid' => $contactPerson->getUuid(),
				'object' => $contactPerson->getObject(),
				'register' => $contactPerson->getRegister(),
				'schema' => $contactPerson->getSchema(),
				'created' => $contactPerson->getCreated(),
				'modified' => $contactPerson->getModified(),
			];
		}

		return $rows;
	}//end rows()

	/**
	 * Log a failed contact person lookup and answer it with a 500.
	 *
	 * @param \Exception $exception        The failure.
	 * @param string     $organizationUuid The organisation the lookup was for.
	 *
	 * @return JSONResponse The failure answer.
	 *
	 * @spec openspec/specs/contactpersonen-api/spec.md
	 */
	public function failure(\Exception $exception, string $organizationUuid): JSONResponse {
		$this->logger->error(
			'ContactpersonenController: Failed to get contact persons with user details for organization',
			[
				'organizationUuid' => $organizationUuid,
				'error' => $exception->getMessage(),
				'trace' => $exception->getTraceAsString(),
			]
		);

		return new JSONResponse(
			[
				'success' => false,
				'message' => 'Failed to get contact persons with user details: ' . $exception->getMessage(),
			],
			500
		);
	}//end failure()
}//end class
