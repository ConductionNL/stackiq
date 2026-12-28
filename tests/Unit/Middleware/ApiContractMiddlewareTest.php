<?php

/**
 * Unit tests for the API contract middleware.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Middleware
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Middleware;

use OCA\Stackiq\Middleware\ApiContractMiddleware;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Pins the `API-Version` header and the problem details shape of API errors.
 */
#[CoversClass(\OCA\Stackiq\Middleware\ApiContractMiddleware::class)]
#[CoversClass(\OCA\Stackiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Stackiq\Middleware\Support\StandardProtocolPaths::class)]
class ApiContractMiddlewareTest extends TestCase {

	/**
	 * Run the middleware for a request on the given path.
	 *
	 * @param string|false $path     The request path info.
	 * @param Response     $response The controller response.
	 *
	 * @return Response The decorated response.
	 */
	private function decorate(string|false $path, Response $response): Response {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn('/index.php'.(string) $path.'?q=1');
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('1.2.3');

		return (new ApiContractMiddleware(request: $request, appManager: $appManager))
			->afterController(controller: null, methodName: 'any', response: $response);
	}//end decorate()

	/**
	 * A successful API response carries the installed version and keeps its body.
	 *
	 * @return void
	 */
	public function testApiResponseCarriesTheVersionHeader(): void {
		$response = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: ['id' => 1]));

		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
		$this->assertSame(expected: ['id' => 1], actual: $response->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $response)['Content-Type']);
	}//end testApiResponseCarriesTheVersionHeader()

	/**
	 * A page response outside the API is left alone.
	 *
	 * @return void
	 */
	public function testNonApiResponseIsUntouched(): void {
		$response = $this->decorate(path: '/apps/stackiq/', response: new JSONResponse(data: ['error' => 'x'], statusCode: 404));

		$this->assertArrayNotHasKey(key: 'API-Version', array: $this->headersOf(response: $response));
		$this->assertSame(expected: ['error' => 'x'], actual: $response->getData());

		$missing = $this->decorate(path: false, response: new JSONResponse(data: []));
		$this->assertArrayNotHasKey(key: 'API-Version', array: $this->headersOf(response: $missing));
	}//end testNonApiResponseIsUntouched()

	/**
	 * A JSON error becomes problem details and keeps the members it had.
	 *
	 * @return void
	 */
	public function testJsonErrorBecomesProblemDetails(): void {
		$response = $this->decorate(
			path: '/apps/stackiq/api/things/7',
			response: new JSONResponse(data: ['error' => 'Thing not found'], statusCode: 404)
		);

		$expected = [
			'type'   => 'about:blank',
			'title'  => 'Not Found',
			'status' => 404,
			'detail' => 'Thing not found',
			'error'  => 'Thing not found',
		];
		$this->assertSame(expected: $expected, actual: $response->getData());
		$this->assertSame(expected: ApiContractMiddleware::PROBLEM_CONTENT_TYPE, actual: $this->headersOf(response: $response)['Content-Type']);
		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
	}//end testJsonErrorBecomesProblemDetails()

	/**
	 * `message` is used as detail when there is no `detail`, and an unknown status still gets a title.
	 *
	 * @return void
	 */
	public function testMessageIsUsedAsDetailAndUnknownStatusHasATitle(): void {
		$response = $this->decorate(
			path: '/apps/stackiq/api/things',
			response: new JSONResponse(data: ['message' => 'Teapot', 'error' => 'ignored'], statusCode: 418)
		);

		$data = $response->getData();
		$this->assertSame(expected: 'Error', actual: $data['title']);
		$this->assertSame(expected: 'Teapot', actual: $data['detail']);
		$this->assertSame(expected: 418, actual: $data['status']);
	}//end testMessageIsUsedAsDetailAndUnknownStatusHasATitle()

	/**
	 * A body that uses a problem member for something else, or is a list, keeps its shape.
	 *
	 * @return void
	 */
	public function testConflictingOrListBodiesAreLeftAlone(): void {
		$conflict = $this->decorate(
			path: '/apps/stackiq/api/things',
			response: new JSONResponse(data: ['status' => 'error', 'message' => 'No'], statusCode: 400)
		);
		$this->assertSame(expected: ['status' => 'error', 'message' => 'No'], actual: $conflict->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $conflict)['Content-Type']);

		$list = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: ['a', 'b'], statusCode: 400));
		$this->assertSame(expected: ['a', 'b'], actual: $list->getData());
	}//end testConflictingOrListBodiesAreLeftAlone()

	/**
	 * A body that already is problem details is kept, and an empty body gets the members.
	 *
	 * @return void
	 */
	public function testExistingProblemAndEmptyBodies(): void {
		$problem = ['type' => 'about:blank', 'title' => 'Forbidden', 'status' => 403, 'detail' => 'No access'];
		$kept    = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: $problem, statusCode: 403));
		$this->assertSame(expected: $problem, actual: $kept->getData());

		$empty = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: [], statusCode: 500));
		$this->assertSame(expected: ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500], actual: $empty->getData());
	}//end testExistingProblemAndEmptyBodies()

	/**
	 * A non-JSON error response gets the header but no body rewrite.
	 *
	 * @return void
	 */
	public function testNonJsonErrorOnlyGetsTheHeader(): void {
		$response = $this->decorate(path: '/apps/stackiq/api/files', response: new DataDisplayResponse(data: 'gone', statusCode: 410));

		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
		$this->assertSame(expected: 'gone', actual: $response->getData());
	}//end testNonJsonErrorOnlyGetsTheHeader()

	/**
	 * An unversioned API path keeps answering and names its `/api/v1/` successor.
	 *
	 * @return void
	 */
	public function testUnversionedPathAnnouncesItsSuccessor(): void {
		$response = $this->decorate(path: '/apps/stackiq/api/things/7/parts', response: new JSONResponse(data: ['id' => 7]));
		$headers  = $this->headersOf(response: $response);

		$this->assertSame(expected: ['id' => 7], actual: $response->getData());
		$this->assertSame(expected: '@1794441600', actual: $headers['Deprecation']);
		$this->assertSame(expected: '</index.php/apps/stackiq/api/v1/things/7/parts>; rel="successor-version"', actual: $headers['Link']);
	}//end testUnversionedPathAnnouncesItsSuccessor()

	/**
	 * A versioned API path is not deprecated, and still carries the version.
	 *
	 * @return void
	 */
	public function testVersionedPathIsNotDeprecated(): void {
		$headers = $this->headersOf(response: $this->decorate(path: '/apps/stackiq/api/v1/things/7', response: new JSONResponse(data: [])));

		$this->assertSame(expected: '1.2.3', actual: $headers['API-Version']);
		$this->assertArrayNotHasKey(key: 'Deprecation', array: $headers);
		$this->assertArrayNotHasKey(key: 'Link', array: $headers);
	}//end testVersionedPathIsNotDeprecated()

	/**
	 * A path that speaks a protocol defined elsewhere keeps the contract it always
	 * had (version header, problem details) but is not announced as deprecated.
	 *
	 * @return void
	 */
	public function testStandardProtocolPathKeepsTheContractWithoutDeprecation(): void {
		$response = $this->decorate(path: '/apps/stackiq/api/progress/1/stream', response: new JSONResponse(data: ['error' => 'x'], statusCode: 400));
		$headers  = $this->headersOf(response: $response);

		$this->assertSame(expected: '1.2.3', actual: $headers['API-Version']);
		$this->assertSame(expected: 'x', actual: $response->getData()['error']);
		$this->assertSame(expected: 400, actual: $response->getData()['status']);
		$this->assertArrayNotHasKey(key: 'Deprecation', array: $headers);
		$this->assertArrayNotHasKey(key: 'Link', array: $headers);
	}//end testStandardProtocolPathKeepsTheContractWithoutDeprecation()

	/**
	 * The detail comes from detail, then message, then error, skipping empty
	 * and non-string members; with none usable there is no detail. (A body's
	 * own members are merged last, so they always keep their value.)
	 *
	 * @return void
	 */
	public function testDetailPrecedenceSkipsUnusableMembers(): void {
		$cases = [
			[['detail' => 'Own detail', 'message' => 'm', 'error' => 'e'], 'Own detail'],
			[['message' => 'From message', 'error' => 'e'], 'From message'],
			[['message' => '', 'error' => 'From error'], 'From error'],
			[['message' => ['nested'], 'error' => 'From error'], 'From error'],
			[['message' => 42, 'error' => ''], null],
		];
		foreach ($cases as [$body, $detail]) {
			$data = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: $body, statusCode: 422))->getData();

			$this->assertSame(expected: 'Unprocessable Content', actual: $data['title']);
			if ($detail === null) {
				$this->assertArrayNotHasKey(key: 'detail', array: $data);
				continue;
			}

			$this->assertSame(expected: $detail, actual: $data['detail']);
		}
	}//end testDetailPrecedenceSkipsUnusableMembers()

	/**
	 * A non-array error body and a body with its own problem type are left as
	 * they are, with the plain JSON content type.
	 *
	 * @return void
	 */
	public function testScalarAndCustomTypedBodiesAreLeftAlone(): void {
		$scalar = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: 'plain failure', statusCode: 500));
		$this->assertSame(expected: 'plain failure', actual: $scalar->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $scalar)['Content-Type']);

		$typed = ['type' => 'https://stackiq.example/problems/quota', 'detail' => 'Over quota'];
		$custom = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: $typed, statusCode: 429));
		$this->assertSame(expected: $typed, actual: $custom->getData());
	}//end testScalarAndCustomTypedBodiesAreLeftAlone()

	/**
	 * Status 399 is not an error; 400 is.
	 *
	 * @return void
	 */
	public function testTheErrorBoundaryIs400(): void {
		$below = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: ['message' => 'x'], statusCode: 399));
		$this->assertSame(expected: ['message' => 'x'], actual: $below->getData());

		$at = $this->decorate(path: '/apps/stackiq/api/things', response: new JSONResponse(data: ['message' => 'x'], statusCode: 400));
		$this->assertSame(expected: 'Bad Request', actual: $at->getData()['title']);
	}//end testTheErrorBoundaryIs400()

	/**
	 * The headers a response set, read without the server container that
	 * Response::getHeaders() needs.
	 *
	 * @param Response $response The response.
	 *
	 * @return array<string,string> The headers by name.
	 */
	private function headersOf(Response $response): array {
		$property = new ReflectionProperty(Response::class, 'headers');

		return $property->getValue($response);
	}//end headersOf()
}//end class
