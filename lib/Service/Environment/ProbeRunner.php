<?php

/**
 * Stackiq probe runner.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IPromise;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * Calls the probe URLs of due environments, a few at a time, and saves each
 * result as the environment's workplace check (design D2, D4, D6). The save goes
 * through OpenRegister, so the incident and availability listeners run on it.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeRunner {

	/**
	 * How many probes run at the same time.
	 */
	public const CONCURRENCY = 5;

	/**
	 * Seconds a probe waits for an answer.
	 */
	public const TIMEOUT = 10;

	/**
	 * The most of a response body the probe reads; a keyword or status document sits at the start.
	 */
	public const MAX_BODY_BYTES = 1048576;

	/**
	 * The HTTP client of the run in progress; null between runs.
	 *
	 * @var IClient|null
	 */
	private ?IClient $client = null;

	/**
	 * Set the collaborators.
	 *
	 * @param IClientService     $clientService The HTTP client (blocks local addresses itself as well).
	 * @param ContainerInterface $container     Resolves OpenRegister's object service when a result is saved.
	 * @param ProbeCollaborators $parts         Judges an answer, guards the address, builds the row, logs.
	 * @param string             $userAgent     The user agent, `Stackiq-Probe/<version>`.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly ContainerInterface $container,
		private readonly ProbeCollaborators $parts,
		private readonly string $userAgent = 'Stackiq-Probe',
	) {
	}//end __construct()

	/**
	 * Probe the given environments, CONCURRENCY at a time, and save each result.
	 *
	 * @param list<array<string, mixed>> $environments Environment rows with a due probe.
	 * @param DateTimeImmutable          $now          The time the results carry.
	 *
	 * @return list<array<string, mixed>> The check rows written.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function run(array $environments, DateTimeImmutable $now): array {
		$written = [];
		// One client for the whole run: a client per probe left a Guzzle handler stack and curl handle behind for every environment.
		if ($environments !== []) {
			$this->client = $this->clientService->newClient();
		}

		try {
			foreach (array_chunk($environments, self::CONCURRENCY) as $batch) {
				$written = array_merge($written, $this->runBatch(batch: $batch, now: $now));
			}
		} finally {
			$this->client = null;
		}

		return $written;
	}//end run()

	/**
	 * Probe one batch of environments together and save each row.
	 *
	 * @param array<int, array<string, mixed>> $batch The environments of the batch.
	 * @param DateTimeImmutable                $now   The run time.
	 *
	 * @return array<int, array<string, mixed>> The rows written.
	 */
	private function runBatch(array $batch, DateTimeImmutable $now): array {
		$written = [];
		$pending = array_map(fn (array $environment): array => $this->start(environment: $environment), $batch);
		foreach ($pending as $call) {
			$row = $this->parts->check->row(
				environment: $call['environment'],
				verdict: $this->finish(call: $call),
				latencyMs: $call['latency']->millis,
				now: $now
			);
			$this->save(row: $row);
			$written[] = $row;
		}

		return $written;
	}//end runBatch()

	/**
	 * Start one probe call, or record why it may not be made.
	 *
	 * @param array<string, mixed> $environment The environment row.
	 *
	 * @return array<string, mixed> {environment, expect, promise (IPromise|null), refusal (string|null), latency (ProbeLatency)}
	 */
	private function start(array $environment): array {
		$probe   = (array) ($environment['probe'] ?? []);
		$url     = (string) ($probe['url'] ?? '');
		$schemes = $this->schemes(probe: $probe);
		$call    = [
			'environment' => $environment,
			'expect'      => $this->parts->expectation->resolve(url: $url, expect: (array) ($probe['expect'] ?? [])),
			'promise'     => null,
			'refusal'     => $this->parts->guard->refusal(url: $url, schemes: $schemes),
			'latency'     => new ProbeLatency(),
		];
		if ($call['refusal'] === null && $this->client !== null) {
			$call['promise'] = $this->client->getAsync($url, $this->options(latency: $call['latency']));
		}

		return $call;
	}//end start()

	/**
	 * The URL schemes a probe may use.
	 *
	 * @param array<string, mixed> $probe The probe settings.
	 *
	 * @return array<int, string>
	 */
	private function schemes(array $probe): array {
		if (($probe['allowHttp'] ?? false) === true) {
			return ['https', 'http'];
		}

		return ['https'];
	}//end schemes()

	/**
	 * Wait for one call and judge its answer.
	 *
	 * @param array{expect: array<string, mixed>, promise: IPromise|null, refusal: string|null} $call The started call.
	 *
	 * @return array{state: string, text: string}
	 */
	private function finish(array $call): array {
		if ($call['promise'] === null) {
			return ['state' => 'failed', 'text' => (string) $call['refusal']];
		}

		try {
			$response = $call['promise']->wait();
			$body = self::boundedBody(body: $response->getBody());
			return $this->parts->expectation->judge(expect: $call['expect'], status: $response->getStatusCode(), body: $body);
		} catch (Throwable $e) {
			return $this->parts->expectation->judge(expect: $call['expect'], status: null, body: '', error: self::reason(error: $e));
		}
	}//end finish()

	/**
	 * The request options of a probe call.
	 *
	 * @param ProbeLatency $latency Receives the transfer time.
	 *
	 * @return array<string, mixed>
	 */
	private function options(ProbeLatency $latency): array {
		return [
			'timeout'         => self::TIMEOUT,
			'connect_timeout' => self::TIMEOUT,
			'http_errors'     => false,
			'allow_redirects' => ['max' => 3],
			'headers'         => ['User-Agent' => $this->userAgent],
			'on_stats'        => $latency->record(...),
		];
	}//end options()

	/**
	 * Save a check row under the environment's fixed probe check uuid.
	 *
	 * @param array<string, mixed> $row The check row.
	 *
	 * @return void
	 */
	private function save(array $row): void {
		try {
			$this->container->get(ObjectServiceInterface::class)->saveObject(
				object: $row,
				options: $this->saveOptions(row: $row),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->parts->logger->warning(
				'stackiq probe: result for {environment} not saved: {error}',
				['environment' => $row['environment'], 'error' => $e->getMessage()]
			);
		}
	}//end save()

	/**
	 * Where a probe row is saved: the check register, under the environment's check id.
	 *
	 * @param array<string, mixed> $row The probe row.
	 *
	 * @return ObjectSaveOptions The save options.
	 */
	private function saveOptions(array $row): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: EnvironmentReportService::REGISTER, schema: 'environmentCheck'),
			uuid: $this->parts->check->checkId(environment: (string) $row['environment'])
		);
	}//end saveOptions()

	/**
	 * Read at most MAX_BODY_BYTES of a response body, so a large page never sits whole in the cron process.
	 *
	 * IPromise::wait() hands back Guzzle's own response, whose body is a PSR-7 stream:
	 * casting that to a string would read it whole, so it is read in bounded chunks.
	 *
	 * @param StreamInterface|string|resource $body The response body, as a PSR-7 stream, a string or a stream resource.
	 *
	 * @return string The first MAX_BODY_BYTES bytes.
	 */
	private static function boundedBody(mixed $body): string {
		if ($body instanceof StreamInterface) {
			return self::boundedStream(stream: $body);
		}

		if (is_resource($body) === true) {
			return (string) stream_get_contents($body, self::MAX_BODY_BYTES);
		}

		return substr((string) $body, 0, self::MAX_BODY_BYTES);
	}//end boundedBody()

	/**
	 * Read a PSR-7 stream from its start up to MAX_BODY_BYTES.
	 *
	 * @param StreamInterface $stream The response body.
	 *
	 * @return string The first MAX_BODY_BYTES bytes.
	 */
	private static function boundedStream(StreamInterface $stream): string {
		if ($stream->isSeekable() === true) {
			$stream->rewind();
		}

		$read = '';
		while (strlen($read) < self::MAX_BODY_BYTES && $stream->eof() === false) {
			$chunk = $stream->read(self::MAX_BODY_BYTES - strlen($read));
			if ($chunk === '') {
				break;
			}

			$read .= $chunk;
		}

		return $read;
	}//end boundedStream()

	/**
	 * A short reason for a call that got no answer.
	 *
	 * @param Throwable $error What the client threw.
	 *
	 * @return string
	 */
	private static function reason(Throwable $error): string {
		$message = strtolower($error->getMessage());
		if (str_contains($message, 'timed out') === true || str_contains($message, 'timeout') === true) {
			return 'timeout after '.self::TIMEOUT.' s';
		}

		if (str_contains($message, 'resolve') === true) {
			return 'host does not resolve';
		}

		return 'no connection';
	}//end reason()
}//end class
