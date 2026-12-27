<?php

/**
 * The cross-app example sets the setup wizard offers, run through OpenRegister.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Setup
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Setup;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\AppFramework\Http;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Lists and runs the example sets that carry a part of this app, such as the Conduction set.
 *
 * Those sets live in OpenRegister: it collects every app's
 * `lib/Settings/example-sets/<set>.json`, creates the accounts a set needs and
 * runs one set at a time in the background. This class asks OpenRegister's
 * example-set service (`ExampleSetAdminServiceInterface`) by name, so stackiq
 * still works without it: then no set is offered and a run is refused.
 *
 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
 */
final class ExampleSetOffer {

	/**
	 * OpenRegister's example-set service, asked for by name.
	 *
	 * @var string
	 */
	public const SERVICE = 'OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface';

	/**
	 * HTTP status per start outcome, as OpenRegister's own example-set endpoints answer them.
	 *
	 * @var array<string, int>
	 */
	private const STATUS = [
		'queued'      => Http::STATUS_ACCEPTED,
		'busy'        => Http::STATUS_CONFLICT,
		'unknown-set' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's example-set service.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The sets with a part of this app, as the wizard's example-sets step reads them.
	 *
	 * @return array<int, array<string, mixed>> Each set with `id`, `name`, `loaded` and `createsUsers`.
	 *
	 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
	 */
	public function rows(): array {
		$service = $this->service();
		if ($service === null) {
			return [];
		}

		$rows = [];
		foreach ($service->sets() as $row) {
			if (in_array(AppIdentity::APP_ID, (array)($row['apps'] ?? []), true) === false) {
				continue;
			}

			$rows[] = [
				'id'           => (string)$row['id'],
				'name'         => (string)($row['name'] ?? ucfirst((string)$row['id'])),
				'loaded'       => (($row['loaded'] ?? false) === true),
				'createsUsers' => true,
			];
		}

		return $rows;
	}//end rows()

	/**
	 * Queue a check (dry run) or an install of each named set.
	 *
	 * Only sets that carry a part of this app can be run from here; any other
	 * id is refused before OpenRegister is asked. A set already running
	 * answers 409, as OpenRegister's own endpoint does.
	 *
	 * @param array<int, string> $sets   The set ids.
	 * @param bool               $dryRun True for a check, which writes nothing.
	 *
	 * @return array{status: int, data: array<string, mixed>} The status code and the answer.
	 *
	 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
	 */
	public function run(array $sets, bool $dryRun): array {
		$service = $this->service();
		if ($service === null) {
			return $this->refused(status: Http::STATUS_SERVICE_UNAVAILABLE, message: 'OpenRegister cannot run example sets here.');
		}

		$offered = array_column($this->rows(), 'id');
		$unknown = array_values(array_diff($sets, $offered));
		if ($sets === [] || $unknown !== []) {
			return $this->refused(status: Http::STATUS_NOT_FOUND, message: 'Unknown example set: '.implode(', ', $unknown));
		}

		$action = 'install';
		if ($dryRun === true) {
			$action = 'check';
		}

		$status   = Http::STATUS_ACCEPTED;
		$messages = [];
		$runs     = [];
		foreach ($sets as $set) {
			$outcome    = $service->start($action, $set);
			$messages[] = (string)$outcome['message'];
			$runs[$set] = ($outcome['run'] ?? null);
			if ($outcome['outcome'] !== 'queued' && $status === Http::STATUS_ACCEPTED) {
				$status = (self::STATUS[$outcome['outcome']] ?? Http::STATUS_BAD_REQUEST);
			}
		}

		return [
			'status' => $status,
			'data'   => [
				'success' => ($status === Http::STATUS_ACCEPTED),
				'message' => implode(' ', $messages),
				'preview' => $messages,
				'runs'    => $runs,
			],
		];
	}//end run()

	/**
	 * The last run of one offered set, as the wizard's example-sets step polls it.
	 *
	 * OpenRegister runs a set in the background, so the load answers 202 before
	 * any account exists. The step polls this report until the run ends; the
	 * first read after an install carries the new accounts' one-time passwords,
	 * which OpenRegister then forgets, so they are shown once, as `users`.
	 *
	 * @param string $set The set id.
	 *
	 * @return array{status: int, data: array<string, mixed>} The status code and the answer.
	 *
	 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
	 */
	public function report(string $set): array {
		$service = $this->service();
		if ($service === null) {
			return $this->refused(status: Http::STATUS_SERVICE_UNAVAILABLE, message: 'OpenRegister cannot run example sets here.');
		}

		if (in_array($set, array_column($this->rows(), 'id'), true) === false) {
			return $this->refused(status: Http::STATUS_NOT_FOUND, message: 'Unknown example set: '.$set);
		}

		$run = $service->status($set);
		if (is_array($run) === false) {
			return $this->refused(status: Http::STATUS_NOT_FOUND, message: 'This example set has not run yet.');
		}

		$users = [];
		foreach ((array)($run['passwords'] ?? []) as $username => $password) {
			$users[] = ['username' => (string)$username, 'password' => (string)$password];
		}

		unset($run['passwords']);

		return [
			'status' => Http::STATUS_OK,
			'data'   => ['success' => true, 'run' => $run, 'users' => $users],
		];
	}//end report()

	/**
	 * A refused run.
	 *
	 * @param int    $status  The status code.
	 * @param string $message Why.
	 *
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private function refused(int $status, string $message): array {
		return ['status' => $status, 'data' => ['success' => false, 'message' => $message]];
	}//end refused()

	/**
	 * OpenRegister's example-set service, or null when OpenRegister does not offer it.
	 *
	 * @return object|null The service.
	 */
	private function service(): ?object {
		try {
			$service = $this->container->get(self::SERVICE);
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end service()
}//end class
