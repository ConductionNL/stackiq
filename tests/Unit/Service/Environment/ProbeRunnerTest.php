<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Environment\ProbeAddressGuard;
use OCA\Stackiq\Service\Environment\ProbeCheck;
use OCA\Stackiq\Service\Environment\ProbeCollaborators;
use OCA\Stackiq\Service\Environment\ProbeExpectation;
use OCA\Stackiq\Service\Environment\ProbeLatency;
use OCA\Stackiq\Service\Environment\ProbeRunner;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IPromise;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Due probes are called and each result is saved as the environment's workplace
 * check under its fixed uuid: a 200 reads ok, a 500 reads failed, a refused URL
 * is never called and reads failed with the refusal.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeRunnerTest extends TestCase {

	private const OK_ENV   = '11111111-1111-4111-8111-111111111111';
	private const DOWN_ENV = '22222222-2222-4222-8222-222222222222';
	private const BAD_ENV  = '33333333-3333-4333-8333-333333333333';

	/** @var list<array{object: array, uuid: string|null}> */
	private array $saved = [];

	/** @var list<array{url: string, options: array}> */
	private array $called = [];

	private int $clientsMade = 0;

	private function runner(): ProbeRunner {
		$answers = [
			'https://ok.example.nl/status.php'   => [200, '{"installed":true,"maintenance":false}'],
			'https://down.example.nl/status.php' => [500, ''],
			'http://down.example.nl/status.php'  => [500, ''],
		];
		$client = $this->createMock(IClient::class);
		$client->method('getAsync')->willReturnCallback(function (string $url, array $options) use ($answers): IPromise {
			$this->called[] = ['url' => $url, 'options' => $options];
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn($answers[$url][0]);
			$response->method('getBody')->willReturn($answers[$url][1]);
			$promise = $this->createMock(IPromise::class);
			$promise->method('wait')->willReturn($response);
			return $promise;
		});
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturnCallback(function () use ($client): IClient {
			$this->clientsMade++;
			return $client;
		});

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options) {
			$this->saved[] = ['object' => $object, 'uuid' => $options->uuid, 'schema' => $options->target->schema, 'register' => $options->target->register];
			return $this->createMock(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$guard = new ProbeAddressGuard(resolver: static fn (string $host): array => ($host === 'intern.example.nl' ? ['10.1.2.3'] : ['145.131.10.20']));

		return new ProbeRunner(
			clientService: $clients,
			container: $container,
			parts: new ProbeCollaborators(new ProbeExpectation(), $guard, new ProbeCheck(), $this->createMock(LoggerInterface::class)),
			userAgent: 'Stackiq-Probe/1.2.3'
		);
	}//end runner()

	private function env(string $uuid, string $url): array {
		return ['uuid' => $uuid, 'client' => 'client-1', 'probe' => ['url' => $url, 'intervalSeconds' => 60]];
	}//end env()

	public function testEachResultIsSavedAsTheWorkplaceCheck(): void {
		$rows = $this->runner()->run(
			environments: [
				$this->env(uuid: self::OK_ENV, url: 'https://ok.example.nl/status.php'),
				$this->env(uuid: self::DOWN_ENV, url: 'https://down.example.nl/status.php'),
				$this->env(uuid: self::BAD_ENV, url: 'https://intern.example.nl/status.php'),
			],
			now: new DateTimeImmutable('2026-12-18T14:10:00+00:00')
		);

		$this->assertSame(['ok', 'failed', 'failed'], array_column($rows, 'state'));
		$this->assertSame(['HTTP 200', 'HTTP 500', 'private address'], array_column($rows, 'text'));
		$this->assertSame(
			[(new ProbeCheck())->checkId(environment: self::OK_ENV), (new ProbeCheck())->checkId(environment: self::DOWN_ENV), (new ProbeCheck())->checkId(environment: self::BAD_ENV)],
			array_column($this->saved, 'uuid')
		);
		$this->assertSame('workplace', $this->saved[0]['object']['service']);
		$this->assertSame('environmentCheck', $this->saved[0]['schema']);
		$this->assertSame(\OCA\Stackiq\Service\Environment\EnvironmentReportService::REGISTER, $this->saved[0]['register']);
		$this->assertSame('client-1', $this->saved[0]['object']['client']);
	}//end testEachResultIsSavedAsTheWorkplaceCheck()

	public function testOneClientServesTheWholeRun(): void {
		$this->runner()->run(
			environments: [
				$this->env(uuid: self::OK_ENV, url: 'https://ok.example.nl/status.php'),
				$this->env(uuid: self::DOWN_ENV, url: 'https://down.example.nl/status.php'),
				$this->env(uuid: self::BAD_ENV, url: 'https://intern.example.nl/status.php'),
			],
			now: new DateTimeImmutable('2026-12-18T14:10:00+00:00')
		);

		$this->assertSame(1, $this->clientsMade);
	}//end testOneClientServesTheWholeRun()

	public function testNoClientIsMadeWhenNothingIsDue(): void {
		$this->runner()->run(environments: [], now: new DateTimeImmutable('2026-12-18T14:10:00+00:00'));

		$this->assertSame(0, $this->clientsMade);
	}//end testNoClientIsMadeWhenNothingIsDue()

	public function testARefusedUrlIsNeverCalledAndCallsCarryTheLimits(): void {
		$this->runner()->run(
			environments: [
				$this->env(uuid: self::OK_ENV, url: 'https://ok.example.nl/status.php'),
				$this->env(uuid: self::BAD_ENV, url: 'https://intern.example.nl/status.php'),
			],
			now: new DateTimeImmutable('2026-12-18T14:10:00+00:00')
		);

		$this->assertSame(['https://ok.example.nl/status.php'], array_column($this->called, 'url'));
		$options = $this->called[0]['options'];
		$this->assertSame(10, $options['timeout']);
		$this->assertFalse($options['http_errors']);
		$this->assertSame('Stackiq-Probe/1.2.3', $options['headers']['User-Agent']);
	}//end testARefusedUrlIsNeverCalledAndCallsCarryTheLimits()

	public function testPlainHttpIsOnlyCalledWhenTheProbeAllowsIt(): void {
		$closed  = $this->env(uuid: self::OK_ENV, url: 'http://ok.example.nl/status.php');
		$allowed = $this->env(uuid: self::DOWN_ENV, url: 'http://down.example.nl/status.php');
		$allowed['probe']['allowHttp'] = true;

		$this->runner()->run(environments: [$closed, $allowed], now: new DateTimeImmutable('2026-12-18T14:10:00+00:00'));

		$this->assertSame(['http://down.example.nl/status.php'], array_column($this->called, 'url'));
	}//end testPlainHttpIsOnlyCalledWhenTheProbeAllowsIt()

	public function testATimeoutFailsWithItsReason(): void {
		$client = $this->createMock(IClient::class);
		$promise = $this->createMock(IPromise::class);
		$promise->method('wait')->willThrowException(new RuntimeException('cURL error 28: Operation timed out after 10001 milliseconds'));
		$client->method('getAsync')->willReturn($promise);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(ObjectServiceInterface::class));

		$runner = new ProbeRunner(
			clientService: $clients,
			container: $container,
			parts: new ProbeCollaborators(
				new ProbeExpectation(),
				new ProbeAddressGuard(resolver: static fn (string $host): array => ['145.131.10.20']),
				new ProbeCheck(),
				$this->createMock(LoggerInterface::class)
			)
		);
		$rows = $runner->run(environments: [$this->env(uuid: self::OK_ENV, url: 'https://slow.example.nl/')], now: new DateTimeImmutable());
		$this->assertSame(['state' => 'failed', 'text' => 'timeout after 10 s'], ['state' => $rows[0]['state'], 'text' => $rows[0]['text']]);
		$this->assertArrayNotHasKey('latencyMs', $rows[0]);
	}//end testATimeoutFailsWithItsReason()

	public function testOnlyTheStartOfALargeBodyIsRead(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, str_repeat('a', ProbeRunner::MAX_BODY_BYTES).'late-keyword');
		rewind($stream);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn($stream);
		$promise = $this->createMock(IPromise::class);
		$promise->method('wait')->willReturn($response);
		$client = $this->createMock(IClient::class);
		$client->method('getAsync')->willReturn($promise);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(ObjectServiceInterface::class));
		$runner = new ProbeRunner(
			clientService: $clients,
			container: $container,
			parts: new ProbeCollaborators(
				new ProbeExpectation(),
				new ProbeAddressGuard(resolver: static fn (string $host): array => ['145.131.10.20']),
				new ProbeCheck(),
				$this->createMock(LoggerInterface::class)
			)
		);
		$environment = $this->env(uuid: self::OK_ENV, url: 'https://big.example.nl/');
		$environment['probe']['expect'] = ['keyword' => 'late-keyword'];

		$rows = $runner->run(environments: [$environment], now: new DateTimeImmutable());

		$this->assertSame('failed', $rows[0]['state']);
		$this->assertSame(ProbeRunner::MAX_BODY_BYTES, ftell($stream));
	}//end testOnlyTheStartOfALargeBodyIsRead()

	public function testAPsrStreamBodyIsReadOnlyUpToTheBound(): void {
		// IPromise::wait() returns Guzzle's response, whose body is a PSR-7 stream.
		$size = ProbeRunner::MAX_BODY_BYTES + 12;
		$offset = 0;
		$body = $this->createMock(StreamInterface::class);
		$body->method('isSeekable')->willReturn(true);
		$body->method('eof')->willReturnCallback(static function () use (&$offset, $size): bool {
			return $offset >= $size;
		});
		$body->method('read')->willReturnCallback(static function (int $length) use (&$offset, $size): string {
			$chunk = str_repeat('a', min($length, 8192, $size - $offset));
			$offset += strlen($chunk);
			return $chunk;
		});
		$body->expects($this->never())->method('__toString');
		$body->expects($this->never())->method('getContents');
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn($body);
		$promise = $this->createMock(IPromise::class);
		$promise->method('wait')->willReturn($response);
		$client = $this->createMock(IClient::class);
		$client->method('getAsync')->willReturn($promise);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(ObjectServiceInterface::class));
		$runner = new ProbeRunner(
			clientService: $clients,
			container: $container,
			parts: new ProbeCollaborators(
				new ProbeExpectation(),
				new ProbeAddressGuard(resolver: static fn (string $host): array => ['145.131.10.20']),
				new ProbeCheck(),
				$this->createMock(LoggerInterface::class)
			)
		);

		$rows = $runner->run(environments: [$this->env(uuid: self::OK_ENV, url: 'https://big.example.nl/')], now: new DateTimeImmutable());

		$this->assertSame('ok', $rows[0]['state']);
		$this->assertSame(ProbeRunner::MAX_BODY_BYTES, $offset);
	}//end testAPsrStreamBodyIsReadOnlyUpToTheBound()

	private function failingRunner(RuntimeException $error, ObjectServiceInterface $objects, LoggerInterface $logger): ProbeRunner {
		$promise = $this->createMock(IPromise::class);
		$promise->method('wait')->willThrowException($error);
		$client = $this->createMock(IClient::class);
		$client->method('getAsync')->willReturn($promise);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ProbeRunner(
			clientService: $clients,
			container: $container,
			parts: new ProbeCollaborators(
				new ProbeExpectation(),
				new ProbeAddressGuard(resolver: static fn (string $host): array => ['145.131.10.20']),
				new ProbeCheck(),
				$logger
			)
		);
	}//end failingRunner()

	public function testAnAnswerlessCallNamesWhyInPlainWords(): void {
		$cases = [
			'cURL error 6: Could not resolve host: gone.example.nl' => 'host does not resolve',
			'cURL error 7: Failed to connect to host'              => 'no connection',
		];
		foreach ($cases as $message => $text) {
			$runner = $this->failingRunner(new RuntimeException($message), $this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class));
			$rows   = $runner->run(environments: [$this->env(uuid: self::OK_ENV, url: 'https://gone.example.nl/')], now: new DateTimeImmutable());
			$this->assertSame($text, $rows[0]['text']);
		}
	}//end testAnAnswerlessCallNamesWhyInPlainWords()

	public function testAResultThatCannotBeSavedIsLoggedAndTheRunGoesOn(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('register missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('not saved'), $this->arrayHasKey('error'));

		$runner = $this->failingRunner(new RuntimeException('cURL error 7'), $objects, $logger);
		$rows   = $runner->run(environments: [$this->env(uuid: self::OK_ENV, url: 'https://down.example.nl/')], now: new DateTimeImmutable());

		$this->assertCount(1, $rows);
	}//end testAResultThatCannotBeSavedIsLoggedAndTheRunGoesOn()

	public function testTheLatencyComesFromTheTransferStatistics(): void {
		$latency = new ProbeLatency();
		$latency->record(stats: new class {
			public function hasResponse(): bool {
				return true;
			}

			public function getTransferTime(): float {
				return 0.2124;
			}
		});
		$this->assertSame(212, $latency->millis);
	}//end testTheLatencyComesFromTheTransferStatistics()
}//end class
