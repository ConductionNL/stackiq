<?php

/**
 * Bootstrap file for PHPUnit unit tests (minimal — no Nextcloud bootstrap required).
 *
 * @category Test
 * @package  OCA\Stackiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conductio.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// Define that we're running PHPUnit.
define('PHPUNIT_RUN', 1);

// Include Composer's autoloader.
require_once __DIR__ . '/../vendor/autoload.php';

// THE OpenRegister CONTRACT INTERFACES, OPTED INTO RATHER THAN AUTOLOADED.
//
// conduction/hydra-gates claims `OCA\OpenRegister\Contract\` as a RUNTIME psr-4
// prefix, so consumers get these interfaces implicitly. That prefix is LONGER
// than openregister's own `OCA\OpenRegister\` -> `lib/`, and PSR-4 is
// longest-prefix-wins, so whichever app's autoloader registers first defines
// OpenRegister's contract for the whole process (ConductionNL/.github#531).
//
// Note the stub prefixes registered just below are `OCA\OpenRegister\Db\` and
// `...\Service\` — neither covers `...\Contract\`, so once hydra-gates stops
// declaring it nothing else in this app resolves it.
//
// interface_exists() is order-independent — it asks whether the interface is
// RESOLVABLE, not who registered first. Appending a fallback autoloader does
// NOT work: spl_autoload_register appends relative to registration order, and
// that order across independently loaded apps is what nobody controls.
foreach (['ObjectEntityInterface'] as $contract) {
	if (interface_exists('\\OCA\\OpenRegister\\Contract\\' . $contract) === false) {
		$shipped = __DIR__ . '/../vendor/conduction/hydra-gates/hydra-gates/contracts/' . $contract . '.php';
		if (file_exists($shipped) === true) {
			require_once $shipped;
		}
	}
}

// Register OCP/NCU classes from nextcloud/ocp package.
// nextcloud/ocp has no autoload section in its composer.json, so we register it manually.
spl_autoload_register(function (string $class): void {
	$prefixMap = [
		'OCP\\' => __DIR__ . '/../vendor/nextcloud/ocp/OCP/',
		'NCU\\' => __DIR__ . '/../vendor/nextcloud/ocp/NCU/',
		// OpenRegister stubs — Db entities and Services used by tests.
		'OCA\\OpenRegister\\Db\\' => __DIR__ . '/Stubs/Db/',
		'OCA\\OpenRegister\\Service\\' => __DIR__ . '/Stubs/Service/',
		// A copy of OpenRegister's ObjectCreatedEvent, so listener tests construct the real shape.
		'OCA\\OpenRegister\\Event\\' => __DIR__ . '/Stubs/OpenRegister/Event/',
		// OpenRegister's lifecycle guard contract (architecture-decision-register).
		'OCA\\OpenRegister\\Lifecycle\\' => __DIR__ . '/Stubs/OpenRegister/Lifecycle/',
		// OpenRegister's MCP provider interface (mcp-full-action-surface).
		'OCA\\OpenRegister\\Mcp\\' => __DIR__ . '/Stubs/OpenRegister/Mcp/',
		// OpenRegister main's notification recipient resolver contract.
		'OCA\\OpenRegister\\Notifications\\' => __DIR__ . '/Stubs/OpenRegister/Notifications/',
		'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\' => __DIR__ . '/Stubs/Kernel/Contracts/Value/',
		// Copies of OpenRegister main's search contracts (Contract\SearchOptions,
		// Contract\ObjectSelection), the pair SearchSelection tries first; a real
		// OpenRegister, autoloaded before this, wins. Only these two files exist
		// under the prefix, so every other Contract name falls through.
		'OCA\\OpenRegister\\Contract\\' => __DIR__ . '/Stubs/OpenRegister/Contract/',
		// Copies of OpenRegister's older search contracts (SearchOptions, ObjectSelection). After
		// the longer Contracts\Value\ prefix: the first matching prefix wins.
		'OCA\\OpenRegister\\Kernel\\Contracts\\' => __DIR__ . '/Stubs/OpenRegister/Kernel/Contracts/',
	];

	foreach ($prefixMap as $prefix => $dir) {
		if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
			continue;
		}

		$relative = str_replace(search: '\\', replace: '/', subject: substr($class, strlen($prefix)));
		$file = $dir . $relative . '.php';
		if (file_exists($file) === true) {
			require_once $file;
		}

		break;
	}//end foreach
});

// OpenRegister's migration-pack validator has no stub here (CmdbImportProfile
// reads MigrationPack\PackDefinitionValidator by name): load that namespace from
// a sibling OpenRegister checkout when there is one, the apps-extra layout of
// the dev environment. Only that namespace, so every other OpenRegister class
// still comes from the stubs.
spl_autoload_register(function (string $class): void {
	$prefix = 'OCA\\OpenRegister\\Service\\MigrationPack\\';
	if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
		return;
	}

	$file = __DIR__ . '/../../openregister/lib/Service/MigrationPack/' . str_replace(search: '\\', replace: '/', subject: substr($class, strlen($prefix))) . '.php';
	if (file_exists($file) === true) {
		require_once $file;
	}
});

// Integriq's connection-registry events (adopt-connection-registry).
// ConnectionReportService sends them by string class name behind class_exists
// (ADR-041), so stackiq stays installable without integriq. The stubs mirror
// hydra connection-registry design D6 and integriq's own classes, and load only
// when the real classes are absent. They sit two directories deep on purpose:
// the tests/Stubs glob in tests/bootstrap.php loads one level and would shadow
// a real integriq before Nextcloud boots.
foreach (['ConnectionStatusReportedEvent', 'ConnectionRefreshRequestedEvent'] as $integriqStubEvent) {
	if (class_exists('\\OCA\\Integriq\\Event\\' . $integriqStubEvent) === false) {
		require_once __DIR__ . '/Stubs/Integriq/Event/' . $integriqStubEvent . '.php';
	}
}

unset($integriqStubEvent);

// Doctrine and Symfony classes only the server ships; see bootstrap-stubs.php.
require_once __DIR__ . '/bootstrap-stubs.php';

// OpenRegister main's ObjectServiceInterface (hydra-gates still ships the release's) and the test helpers for its option objects.
if (interface_exists('\\OCA\\OpenRegister\\Contract\\ObjectServiceInterface') === false) {
	require_once __DIR__ . '/Stubs/Contract/ObjectServiceInterface.php';
}

require_once __DIR__ . '/Support/ReleaseObjectSignatures.php';
require_once __DIR__ . '/Support/LegacyObjectArgs.php';

// Namespaced pass-through shadows of tempnam(), file_get_contents() and friends,
// so a test can reach a lib class's failure branch for a call that cannot fail
// on a healthy disk. They must exist before any lib class makes its first call.
require_once __DIR__ . '/Unit/Support/FunctionShadow.php';
require_once __DIR__ . '/Unit/Support/function-shadows.php';
