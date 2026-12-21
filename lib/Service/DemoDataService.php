<?php
/**
 * Stackiq DemoDataService.
 *
 * Imports `lib/Settings/stackiq_mock_register.json` — a `type: mock` descriptor generated from this
 * app's own schemas by `hydra-gates/scripts/lib/generate_mock_register.py`, so
 * every value is conformant BY CONSTRUCTION rather than written to look
 * plausible.
 *
 * 🔴 ON DEMAND ONLY, NEVER ON INSTALL. A mock register has no Repair step: demo
 * data is something an operator asks for from the setup wizard, and an install
 * that silently seeds example objects into a production instance is a defect,
 * not a convenience.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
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

namespace OCA\Stackiq\Service;

use DateTimeImmutable;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\DemoDataServiceInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Imports the shipped demo dataset on request.
 *
 * @spec exclude Demo-data import; ADR-111 rule 1, no per-app behavioural spec.
 */
class DemoDataService implements DemoDataServiceInterface {
	/**
	 * App-relative path to the generated mock descriptor.
	 *
	 * @var string
	 */
	private const DESCRIPTOR = '/lib/Settings/stackiq_mock_register.json';

	/**
	 * Configuration identity for the demo import.
	 *
	 * 🔴 ITS OWN NAMESPACE, not the app id. Sharing the app's identity would make
	 * the demo import and the real configuration import share one version gate, so
	 * installing demo data could mask a pending configuration update — or be
	 * masked by one.
	 *
	 * @var string
	 */
	private const CONFIG_APP_ID = AppIdentity::APP_ID . '.demo';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager  Resolves this app's path and version.
	 * @param ContainerInterface $container   Resolves OpenRegister's importer.
	 * @param LoggerInterface    $logger      Records what was imported.
	 * @param ITimeFactory|null  $timeFactory The clock `{{today...}}` placeholders resolve against; the system
	 *                                        clock when null.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?ITimeFactory $timeFactory = null,
	) {
	}//end __construct()

	/**
	 * Whether this app ships a demo dataset at all.
	 *
	 * @return boolean True when the descriptor is present on disk.
	 *
	 * @spec exclude Demo-data availability probe; ADR-111 rule 1 has no per-app behavioural spec.
	 */
	public function isAvailable(): bool {
		return is_file($this->descriptorPath()) === true;
	}//end isAvailable()

	/**
	 * Every answer the wizard's choice step may offer, declining included.
	 *
	 * 🔴 THE SERVER OWNS THIS LIST, AND THAT IS THE POINT. The step declares
	 * `optionsSource: datasets` and no options of its own, so the label, the
	 * description and the object count come from the descriptor that will
	 * actually be imported. A manifest that restated them could disagree with
	 * what lands, and nothing would notice.
	 *
	 * A dataset on offer also carries `objectsPerSchema`: its object count per
	 * schema slug, so a card can name what loading puts in place.
	 *
	 * @return array<int, array<string, mixed>> The answers: id, label, description, objectCount, icon.
	 *
	 * @spec exclude Demo-data choice list; ADR-111 rule 1 has no per-app behavioural spec.
	 */
	#[Override]
	public function listChoices(): array {
		$choices = [
			[
				'id'          => self::NONE_DATASET,
				'label'       => 'None, I will set this up myself',
				'description' => 'Nothing is imported. You start with an empty app and add your own data.',
				'objectCount' => 0,
				'icon'        => 'CloseCircleOutline',
			],
		];

		$descriptor = $this->shippedDescriptor();
		if ($descriptor !== null) {
			$choices[] = [
				'id'               => self::DEMO_DATASET,
				'label'            => 'Example data',
				// 🔴 NO NUMBER IN THIS SENTENCE. The wizard runs a card's
				// description through the app's translation function, which is a
				// literal lookup, so an interpolated count would make the string
				// untranslatable and leave a Dutch operator reading English. The
				// count travels as `objectCount` and the card renders it as a
				// stat, with a label the library translates.
				'description'      => (
					'Sample values for every schema this app supplies, generated from the schemas '
					. 'themselves. It shows the lists, detail pages and dashboards working rather '
					. 'than telling a story. Safe to run more than once, and you can delete it '
					. 'afterwards.'
				),
				'objectCount'      => self::objectCount(data: $descriptor),
				'objectsPerSchema' => self::objectsPerSchema(data: $descriptor),
				'icon'             => 'DatabaseOutline',
			];
		}

		return $choices;

	}//end listChoices()

	/**
	 * The shipped descriptor, decoded, or null when it ships none.
	 *
	 * Counted from the FILE, so the card promises the number that will actually
	 * be imported. A missing or malformed descriptor returns null and the app
	 * then offers only "None" — honest, rather than an import that cannot run.
	 *
	 * @return array<string, mixed>|null The decoded descriptor, or null when there is no usable descriptor.
	 */
	private function shippedDescriptor(): ?array {
		try {
			return $this->readDescriptor();
		} catch (RuntimeException) {
			return null;
		}

	}//end shippedDescriptor()

	/**
	 * Read and decode the shipped demo descriptor.
	 *
	 * @return array<string, mixed> The decoded descriptor.
	 *
	 * @throws RuntimeException When the descriptor is missing, unreadable or not valid JSON.
	 */
	private function readDescriptor(): array {
		$path = $this->descriptorPath();
		if (is_file($path) === false) {
			throw new RuntimeException('No demo dataset ships with this app (' . self::DESCRIPTOR . ' not found).');
		}

		$raw = file_get_contents($path);
		if ($raw === false) {
			throw new RuntimeException('The demo dataset could not be read: ' . $path);
		}

		$data = json_decode($raw, true);
		if (is_array($data) === false) {
			throw new RuntimeException('The demo dataset is not valid JSON: ' . $path);
		}

		return $data;

	}//end readDescriptor()

	/**
	 * How many objects a decoded descriptor carries.
	 *
	 * @param array<string, mixed> $data The decoded descriptor.
	 *
	 * @return integer The number of objects in `components.objects`, 0 when absent.
	 */
	private static function objectCount(array $data): int {
		$components = ($data['components'] ?? []);
		if (is_array($components) === false || is_array(($components['objects'] ?? null)) === false) {
			return 0;
		}

		return count($components['objects']);

	}//end objectCount()

	/**
	 * How many objects a decoded descriptor carries per schema slug.
	 *
	 * The Data tab's example data card names what loading puts in place
	 * (board SkSettingsData: so many applications, organisations,
	 * connections and contracts), so the counts travel per schema, read from
	 * each object's `@self.schema`. An object without a schema is not counted.
	 *
	 * @param array<string, mixed> $data The decoded descriptor.
	 *
	 * @return array<string, integer> The number of objects per schema slug, empty when there are none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	private static function objectsPerSchema(array $data): array {
		$objects = ($data['components']['objects'] ?? null);
		if (is_array($objects) === false) {
			return [];
		}

		$counts = [];
		foreach ($objects as $object) {
			$schema = ($object['@self']['schema'] ?? null);
			if (is_string($schema) === false || $schema === '') {
				continue;
			}

			$counts[$schema] = (($counts[$schema] ?? 0) + 1);
		}

		return $counts;

	}//end objectsPerSchema()

	/**
	 * Import the demo dataset.
	 *
	 * 🔴 THROWS RATHER THAN RETURNING A QUIET FAILURE. The caller reports the
	 * outcome to an operator who just asked for this, so "nothing happened" must
	 * not be presentable as success.
	 *
	 * @return array{objects: integer, registers: integer, schemas: integer} What was imported.
	 *
	 * @throws RuntimeException When the descriptor is missing, unreadable, or OpenRegister is absent.
	 *
	 * @spec exclude Demo-data import; ADR-111 rule 1 has no per-app behavioural spec.
	 */
	#[Override]
	public function install(): array {
		$data = $this->readDescriptor();

		// Counted from the FILE, not the importer's reply, so the number reported
		// is the number ASKED FOR. An object whose schema does not resolve is
		// SKIPPED rather than errored, so a discrepancy here is a real condition
		// an operator should be able to see.
		$result = $this->runImport(data: $data);

		$imported = [
			'objects'   => self::objectCount(data: $data),
			'registers' => count((array)($result['registers'] ?? [])),
			'schemas'   => count((array)($result['schemas'] ?? [])),
		];
		$this->logImported(imported: $imported);

		return $imported;

	}//end install()

	/**
	 * Hand the descriptor to OpenRegister's importer, relative dates resolved and schemas pinned first.
	 *
	 * @param array<string, mixed> $data The decoded descriptor.
	 *
	 * @return mixed The importer's reply.
	 *
	 * @throws RuntimeException When OpenRegister is absent.
	 * @SuppressWarnings(PHPMD.StaticAccess) RelativeDemoDates::resolveDurations() is a pure function of the data and the clock.
	*/
	private function runImport(array $data): mixed {
		$importer = $this->configurationService();

		// Dates written as `{{today+45d}}` become real dates of the import day, so
		// a demo contract seeded to read Expiring still does months later.
		$data = (new RelativeDemoDates())->resolve(data: $data, today: $this->today());

		// Empty relation placeholders ({} and [{}]) would be created as blank
		// related objects, and the row holding them would not import.
		$data = (new EmptyDemoPlaceholders())->strip(data: $data);

		return $importer->importFromApp(
			appId: self::CONFIG_APP_ID,
			data: $this->pinSchemasToTheirRegisters(data: RelativeDemoDates::resolveDurations(data: $data, now: new DateTimeImmutable())),
			version: $this->appManager->getAppVersion(AppIdentity::APP_ID),
			force: true
		);

	}//end runImport()

	/**
	 * The import day.
	 *
	 * @return DateTimeImmutable
	 */
	private function today(): DateTimeImmutable {
		if ($this->timeFactory !== null) {
			$now = $this->timeFactory->getDateTime();
			return (new DateTimeImmutable())->setTimezone($now->getTimezone())->setTimestamp($now->getTimestamp());
		}

		return new DateTimeImmutable();
	}//end today()

	/**
	 * Log what an import brought in.
	 *
	 * @param array{objects: integer, registers: integer, schemas: integer} $imported The counts.
	 *
	 * @return void
	 */
	private function logImported(array $imported): void {
		$this->logger->info(
			'[DemoDataService] imported demo data: '
			. $imported['objects'] . ' object(s), '
			. $imported['registers'] . ' register(s), '
			. $imported['schemas'] . ' schema(s).',
			['app' => AppIdentity::APP_ID]
		);

	}//end logImported()

	/**
	 * Point every demo object at its schema in its own register, by id.
	 *
	 * The descriptor carries no schema definitions (the live register's are the
	 * ones the objects must satisfy), so each object names its schema by slug.
	 * OpenRegister resolves a slug it has no definition for across the whole
	 * instance, and a slug such as `organization` is also another app's
	 * (OpenCatalogi's), whose schema the importer then skips as foreign. The
	 * register the object names lists the right schema, so the slug is
	 * resolved there and replaced by that schema's id. A slug the register does
	 * not list, or a register that cannot be read, is left for the importer.
	 *
	 * @param array<string, mixed> $data The descriptor.
	 *
	 * @return array<string, mixed> The descriptor with resolved schema ids.
	 *
	 * @spec exclude Demo-data import; ADR-111 rule 1 has no per-app behavioural spec.
	 */
	private function pinSchemasToTheirRegisters(array $data): array {
		$objects = ($data['components']['objects'] ?? null);
		if (is_array($objects) === false) {
			return $data;
		}

		$bySlug = [];
		foreach ($objects as $index => $object) {
			$schemaId = $this->schemaIdInOwnRegister(object: $object, bySlug: $bySlug);
			if ($schemaId !== '') {
				$data['components']['objects'][$index]['@self']['schema'] = $schemaId;
			}
		}

		return $data;
	}//end pinSchemasToTheirRegisters()

	/**
	 * The id of a demo object's schema in the register it names, or '' when it names none or the register does
	 * not list it.
	 *
	 * @param mixed                            $object The demo object.
	 * @param array<string, array<string, int>> $bySlug The schema ids per register read so far; a register read
	 *                                                 here is added.
	 *
	 * @return string
	 */
	private function schemaIdInOwnRegister(mixed $object, array &$bySlug): string {
		$register = (string) ($object['@self']['register'] ?? '');
		$schema   = (string) ($object['@self']['schema'] ?? '');
		if ($register === '' || $schema === '') {
			return '';
		}

		$bySlug[$register] ??= $this->schemaIdsOfRegister(registerSlug: $register);
		if (isset($bySlug[$register][$schema]) === false) {
			return '';
		}

		return (string) $bySlug[$register][$schema];
	}//end schemaIdInOwnRegister()

	/**
	 * The schemas a register lists, as slug => id.
	 *
	 * @param string $registerSlug The register.
	 *
	 * @return array<string, int> The schema ids by slug; empty when the register cannot be read.
	 */
	private function schemaIdsOfRegister(string $registerSlug): array {
		try {
			$register = $this->container->get('OCA\OpenRegister\Db\RegisterMapper')->find($registerSlug, _rbac: false, _multitenancy: false);
			$schemas  = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->findMultiple($register->getSchemas(), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[DemoDataService] could not read the schemas of a demo register; its objects are resolved by slug',
				['register' => $registerSlug, 'error' => $e->getMessage()]
			);
			return [];
		}

		return $this->idsBySlug(schemas: $schemas);
	}//end schemaIdsOfRegister()

	/**
	 * Map each schema's slug to its numeric id.
	 *
	 * @param iterable<object> $schemas The register's schemas.
	 *
	 * @return array<string,int> The ids keyed by slug.
	 */
	private function idsBySlug(iterable $schemas): array {
		$ids = [];
		foreach ($schemas as $schema) {
			$ids[(string) $schema->getSlug()] = (int) $schema->getId();
		}

		return $ids;
	}//end idsBySlug()

	/**
	 * Absolute path to the shipped descriptor.
	 *
	 * @return string The path.
	 */
	private function descriptorPath(): string {
		return $this->appManager->getAppPath(AppIdentity::APP_ID) . self::DESCRIPTOR;
	}//end descriptorPath()

	/**
	 * OpenRegister's configuration importer.
	 *
	 * 🔴 A CROSS-APP CLASS IS A RUNTIME LOOKUP. OpenRegister may not be installed,
	 * and asking the container for a class from a missing app raises something the
	 * caller cannot act on. Check first and say which app is missing.
	 *
	 * 🔴 THE RETURN TYPE IS `object`, NOT THE CLASS, AND THAT IS THE POINT. Naming
	 * a class from an OPTIONAL app in a native return type makes PHP resolve it
	 * whenever this method returns, so on an instance without OpenRegister the
	 * failure is a TypeError about a class nobody mentioned instead of the
	 * RuntimeException above that names the missing app.
	 *
	 * @return object The importer — an OCA\OpenRegister\Service\ConfigurationService.
	 *
	 * @psalm-return \OCA\OpenRegister\Service\ConfigurationService
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function configurationService(): object {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			throw new RuntimeException('Demo data needs OpenRegister, which is not installed.');
		}

		return $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
	}//end configurationService()
}//end class
