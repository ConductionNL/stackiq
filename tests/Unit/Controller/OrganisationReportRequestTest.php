<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\OrganisationReportRequest;
use OCA\Stackiq\Kernel\Contracts\OrganisationReportAccessInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a report request is refused before any query when the caller, the organisation or the access is missing.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-and-csv-export-are-scoped-to-the-requesters-authorised-organisations
 */
class OrganisationReportRequestTest extends TestCase {
	/**
	 * The request under test.
	 *
	 * @param IUser|null $user         The signed-in user, null when nobody is.
	 * @param mixed      $organisation The `organisation` parameter.
	 * @param bool|null  $mayRead      What the access check answers; null when it must not be asked.
	 *
	 * @return OrganisationReportRequest
	 */
	private function request(?IUser $user, mixed $organisation, ?bool $mayRead): OrganisationReportRequest {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('organisation', '')->willReturn($organisation);
		$access = $this->createMock(OrganisationReportAccessInterface::class);
		if ($mayRead === null) {
			$access->expects($this->never())->method('mayRead');
		} else {
			$access->expects($this->once())->method('mayRead')->willReturn($mayRead);
		}

		return new OrganisationReportRequest($session, $request, $access);
	}//end request()

	/**
	 * Nobody signed in is 401 and the access check is never asked.
	 *
	 * @return void
	 */
	public function testNoUserIsUnauthenticated(): void {
		$refusal = $this->request(null, 'org-1', null)->refusal();
		$this->assertSame(401, $refusal->getStatus());
	}//end testNoUserIsUnauthenticated()

	/**
	 * A request without an organisation is 400 and the access check is never asked.
	 *
	 * @return void
	 */
	public function testAMissingOrganisationIsABadRequest(): void {
		$refusal = $this->request($this->createMock(IUser::class), '', null)->refusal();
		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame(['message' => 'organisation is required'], $refusal->getData());
	}//end testAMissingOrganisationIsABadRequest()

	/**
	 * A user who may not read the organisation is 403, before any report query is built.
	 *
	 * @return void
	 */
	public function testAUserWithoutAccessIsForbidden(): void {
		$refusal = $this->request($this->createMock(IUser::class), 'org-1', false)->refusal();
		$this->assertSame(403, $refusal->getStatus());
	}//end testAUserWithoutAccessIsForbidden()

	/**
	 * A user who may read the organisation is not refused, and the organisation is kept for the report.
	 *
	 * @return void
	 */
	public function testAUserWithAccessIsNotRefusedAndTheOrganisationIsKept(): void {
		$request = $this->request($this->createMock(IUser::class), 'org-1', true);
		$this->assertNull($request->refusal());
		$this->assertSame('org-1', $request->organisation());
	}//end testAUserWithAccessIsNotRefusedAndTheOrganisationIsKept()
}//end class
