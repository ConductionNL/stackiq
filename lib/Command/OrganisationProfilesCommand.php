<?php

/**
 * Stackiq Organisation Profiles Command
 *
 * Copies each local organisation's own facts onto its organisation profile,
 * the step that has to run before OpenRegister adopts the organisations.
 *
 * @category Command
 * @package  OCA\Stackiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Command;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Organisation\OrganisationProfilePlan;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * `occ stackiq:organisations:profiles [--apply]`.
 *
 * Dry run by default, like `openregister:organisations:adopt`: it says how many
 * profiles it would create and fill, and writes them only with --apply. It
 * only adds: a profile value already set is kept, and the local organisations
 * are not touched, so running it twice, or running it and never adopting, is
 * harmless. It refuses when the organisation lookup no longer resolves to a
 * local schema (nothing left to copy) or the profile schema is not imported.
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class OrganisationProfilesCommand extends Command {

	/**
	 * The profile schema's slug.
	 */
	public const PROFILE_SCHEMA = 'catalogOrganization';

	/**
	 * The local organisation schema's slug.
	 */
	private const LOCAL_SCHEMA = 'organization';

	/**
	 * Build the command.
	 *
	 * @param ContainerInterface $container  Container, for the lazy OpenRegister and settings resolves.
	 * @param LoggerInterface    $logger     Logger, for the writes that fail.
	 * @param IAppManager        $appManager Says whether OpenRegister is there before the container is asked for it.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IAppManager $appManager,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Declare the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	protected function configure(): void {
		$this->setName('stackiq:organisations:profiles')
			->setDescription('Copy each organisation\'s own catalogue facts onto its organisation profile, before openregister:organisations:adopt.')
			->addOption('apply', null, InputOption::VALUE_NONE, 'Write the profiles. Without it, only report what would be written.');
	}//end configure()

	/**
	 * Plan the profile writes, report them, and write them with --apply.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every planned write succeeded (or a dry run), 1 otherwise.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($this->appManager->isInstalled('openregister') === false) {
			$output->writeln('<error>OpenRegister is not installed: there are no organisations to copy.</error>');
			return 1;
		}

		try {
			$target = $this->target();
		} catch (Throwable $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$pages         = new ObjectPages(objectService: $objectService);
		$organisations = $pages->allAsSystem(register: (string) $target['register'], schema: (string) $target['local']);
		$profiles      = $pages->allAsSystem(register: (string) $target['register'], schema: (string) $target['profile']);
		$writes        = (new OrganisationProfilePlan())->plan(organisations: $organisations, profiles: $profiles);

		$counts = ['create' => 0, 'fill' => 0, 'written' => 0, 'failed' => 0];
		foreach ($writes as $write) {
			$counts[$this->kind(write: $write)]++;
			$line = '  ' . $write['organization'] . ': ' . $this->kind(write: $write) . ' ' . implode(', ', array_keys($write['data']));
			$output->writeln($line, OutputInterface::VERBOSITY_VERBOSE);
		}

		$apply = ($input->getOption('apply') === true);
		if ($apply === true) {
			foreach ($writes as $write) {
				$outcome = 'failed';
				if ($this->write(objectService: $objectService, target: $target, write: $write, profiles: $profiles) === true) {
					$outcome = 'written';
				}

				$counts[$outcome]++;
			}
		}

		$output->writeln($this->summary(read: count($organisations), counts: $counts, apply: $apply));

		if ($counts['failed'] > 0) {
			return 1;
		}

		return 0;
	}//end execute()

	/**
	 * The register, the local organisation schema and the profile schema, as ids.
	 *
	 * @return array{register: int, local: int, profile: int} The ids.
	 *
	 * @throws RuntimeException When one of them does not resolve, saying which.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	private function target(): array {
		$settings     = $this->container->get('OCA\Stackiq\Service\SettingsService');
		$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');

		$register = (int) ($settings->getRegisterIdForObjectType(objectType: self::LOCAL_SCHEMA) ?? 0);
		$local    = (int) ($settings->getSchemaIdForObjectType(objectType: self::LOCAL_SCHEMA) ?? 0);
		if ($register === 0 || $local === 0 || $this->schema(schemaMapper: $schemaMapper, id: $local)->getSlug() !== self::LOCAL_SCHEMA) {
			throw new RuntimeException('No local organisation schema: organisations already resolve to the shared organisation, nothing to copy.');
		}

		try {
			$profile = (int) $this->schema(schemaMapper: $schemaMapper, id: self::PROFILE_SCHEMA)->getId();
		} catch (Throwable $e) {
			throw new RuntimeException('The ' . self::PROFILE_SCHEMA . ' schema is not imported yet: re-import the stackiq register first.');
		}

		return ['register' => $register, 'local' => $local, 'profile' => $profile];
	}//end target()

	/**
	 * One schema by id or slug, without the organisation filter.
	 *
	 * The command runs from occ, where no organisation is active, so a
	 * filtered lookup only sees schemas without an organisation and misses the
	 * profile schema the register import gave the default organisation.
	 *
	 * @param object     $schemaMapper OpenRegister's schema mapper.
	 * @param int|string $id           The schema id or slug.
	 *
	 * @return object The schema.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	private function schema(object $schemaMapper, int|string $id): object {
		return $schemaMapper->find(id: $id, _rbac: false, _multitenancy: false);
	}//end schema()

	/**
	 * Whether a write creates a profile or fills one.
	 *
	 * @param array{organization: string, profile: ?string, data: array<string, mixed>} $write The write.
	 *
	 * @return string 'create' or 'fill'.
	 */
	private function kind(array $write): string {
		if ($write['profile'] === null) {
			return 'create';
		}

		return 'fill';
	}//end kind()

	/**
	 * Save one profile: a new one, or the stored one with the missing facts added.
	 *
	 * @param object                                                                     $objectService OpenRegister's object service.
	 * @param array{register: int, local: int, profile: int}                            $target        The ids.
	 * @param array{organization: string, profile: ?string, data: array<string, mixed>} $write         The write.
	 * @param array<int, array<string, mixed>>                                           $profiles      The stored profiles.
	 *
	 * @return bool True when saved.
	 */
	private function write(object $objectService, array $target, array $write, array $profiles): bool {
		$record = [];
		foreach ($profiles as $profile) {
			if (($profile['@self']['id'] ?? $profile['id'] ?? null) === $write['profile'] && $write['profile'] !== null) {
				$record = $profile;
				break;
			}
		}

		unset($record['@self']);

		$save = static fn (): mixed => $objectService->saveObject(
			object: array_merge($record, $write['data']),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['profile']),
				uuid: $write['profile'],
				extend: []
			),
			_rbac: false,
			_multitenancy: false
		);

		try {
			$this->keepingStates(operation: $save);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('Organisation profile write failed', ['organization' => $write['organization'], 'error' => $e->getMessage()]);
			return false;
		}
	}//end write()

	/**
	 * Run a profile write so that it keeps the status it copies.
	 *
	 * The organisation's own status (Active, Inactive) is history, not a new
	 * object's choice, and the profile's lifecycle refuses anything but its
	 * initial state on create. OpenRegister's historic-import scope lets the
	 * create keep it; without that contract the write runs as is. The
	 * contract lives in OpenRegister's container, which `has()` does not see
	 * from here, so it is asked for and a missing one is caught.
	 *
	 * @param callable $operation The write.
	 *
	 * @return mixed What the write returned.
	 */
	private function keepingStates(callable $operation): mixed {
		$keeper = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\LifecycleStatesKeeperInterface';
		try {
			$scope = $this->container->get($keeper);
		} catch (Throwable $e) {
			return $operation();
		}

		return $scope->keepingStates($operation);
	}//end keepingStates()

	/**
	 * The one-line outcome.
	 *
	 * @param int                $read   The local organisations read.
	 * @param array<string, int> $counts The tallies.
	 * @param bool               $apply  Whether this run wrote.
	 *
	 * @return string The summary.
	 */
	private function summary(int $read, array $counts, bool $apply): string {
		$summary = sprintf(
			'%d organisations read, %d profiles to create, %d to fill',
			$read,
			$counts['create'],
			$counts['fill']
		);
		if ($apply === false) {
			return $summary . ' (dry run: pass --apply to write)';
		}

		return $summary . sprintf(', %d written, %d failed', $counts['written'], $counts['failed']);
	}//end summary()
}//end class
