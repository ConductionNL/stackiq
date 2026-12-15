<?php

/**
 * Bootstrap file for PHPUnit tests
 *
 * @category Test
 * @package  OCA\Stackiq\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://SoftwareCatalog.app
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// Without an installed Nextcloud to boot, nothing provides OCP or the
// OpenRegister classes the tests mock. Such a run goes through the standalone
// bootstrap that phpunit-unit.xml uses, which maps vendor/nextcloud/ocp and the
// tests/Stubs tree. Booting a tree that is not installed is unsafe, see
// stackiq_nc_root_is_installed() below.
$stackiqNcRoot = realpath(__DIR__ . '/../../..');
if ($stackiqNcRoot === false
	|| file_exists($stackiqNcRoot . '/lib/base.php') === false
	|| stackiq_nc_root_is_installed($stackiqNcRoot) === false
) {
	unset($stackiqNcRoot);
	require __DIR__ . '/bootstrap-unit.php';
	return;
}

// Define that we're running PHPUnit
define('PHPUNIT_RUN', 1);

// Include Composer's autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// THE OpenRegister CONTRACT INTERFACES, OPTED INTO RATHER THAN AUTOLOADED.
//
// conduction/hydra-gates claims `OCA\OpenRegister\Contract\` as a RUNTIME psr-4
// prefix, so consumers get these interfaces implicitly. That prefix is LONGER
// than openregister's own `OCA\OpenRegister\` -> `lib/`, and PSR-4 is
// longest-prefix-wins, so whichever app's autoloader registers first defines
// OpenRegister's contract for the whole process (ConductionNL/.github#531).
//
// Loaded here, immediately after the autoloader and before the OpenRegister
// stubs below, for the same reason those stubs are loaded early: what is
// declared first wins, and the contract must exist before anything implementing
// it is declared.
//
// interface_exists() is order-independent — it asks whether the interface is
// RESOLVABLE, not who registered first. Appending a fallback autoloader does
// NOT work: spl_autoload_register appends relative to registration order, and
// that order across independently loaded apps is what nobody controls.
// OpenRegister main's ObjectServiceInterface, as bootstrap-unit.php loads it: hydra-gates still ships the
// release's copy, which predates the value-object signatures. Loaded first so the hydra-gates loop below
// skips it, and kept out of the stub glob further down, which would otherwise declare it a second time.
if (interface_exists('\\OCA\\OpenRegister\\Contract\\ObjectServiceInterface') === false) {
	require_once __DIR__ . '/Stubs/Contract/ObjectServiceInterface.php';
}

foreach (['ObjectEntityInterface', 'ObjectServiceInterface'] as $contract) {
	if (interface_exists('\\OCA\\OpenRegister\\Contract\\' . $contract) === false) {
		$shipped = __DIR__ . '/../vendor/conduction/hydra-gates/hydra-gates/contracts/' . $contract . '.php';
		if (file_exists($shipped) === true) {
			require_once $shipped;
		}
	}
}

// OpenRegister test stubs. The real OCA\OpenRegister\Db\ObjectEntity has
// __call magic getters that PHPUnit cannot configure on a mock, so the unit
// tests use the explicit stub in tests/Stubs/. It is loaded HERE, BEFORE
// Nextcloud's app bootstrap, so the stub class wins over the real OR class
// when PHPUnit later resolves `OCA\OpenRegister\Db\ObjectEntity` for mock
// generation. We do NOT use a composer `autoload-dev` PSR-4 mapping for the
// foreign `OCA\OpenRegister\` namespace — that would shadow the real
// OpenRegister classes in any deployment whose vendor/ retains dev autoload
// entries (breaking every OR-backed app, see PR #232 / issue #230).
foreach (glob(__DIR__ . '/Stubs/{,**/}*.php', GLOB_BRACE) ?: [] as $stub) {
	if (str_starts_with($stub, __DIR__ . '/Stubs/Contract/') === true) {
		// Loaded above, only when the interface was not declared yet.
		continue;
	}

	require_once $stub;
}

/**
 * Tell whether a Nextcloud root is an INSTALLED instance, not just a source tree.
 *
 * `lib/base.php` from a source tree that was never installed (the workspace
 * checkout above apps-extra/ has a 0-byte config/config.php) still declares
 * `OC` and builds `\OC::$server` before it throws "Not installed". That server
 * cannot be undone (`OC::$server` is a typed static), so from then on every
 * `\OC::$server->get()` in the code under test hits a container that knows
 * none of this app's registrations and autowires from scratch; constructor
 * cycles then recurse until memory runs out (19 GB and 6 GB of swap in one
 * openregister run on 2026-09-08). So the decision has to be made BEFORE
 * base.php is loaded, and the only cheap signal is the `installed` flag in
 * config/config.php.
 *
 * @param string $ncRoot Candidate Nextcloud root.
 *
 * @return bool True when config/config.php declares `installed => true`.
 */
function stackiq_nc_root_is_installed(string $ncRoot): bool
{
	$configFile = $ncRoot . '/config/config.php';
	if (is_file($configFile) === false || filesize($configFile) === 0) {
		return false;
	}

	// The config file is a plain `$CONFIG = [...]` script; including it in a
	// closure keeps `$CONFIG` out of the global scope.
	$config = (static function () use ($configFile): array {
		$CONFIG = [];
		try {
			include $configFile;
		} catch (\Throwable) {
			return [];
		}

		if (is_array($CONFIG) === false) {
			return [];
		}

		return $CONFIG;
	})();

	return ($config['installed'] ?? false) === true;
}//end stackiq_nc_root_is_installed()

// Namespaced pass-through shadows (see bootstrap-unit.php), so the unit tests
// that switch them behave the same under the full suite. Loaded BEFORE the
// server boots: loading the apps below runs stackiq's registration
// (ListenerRegistrar calls class_exists()), and PHP binds an unqualified call
// to the global function for good the first time it runs, so a shadow
// declared after the boot is never reached from that call site.
require_once __DIR__ . '/Unit/Support/FunctionShadow.php';
require_once __DIR__ . '/Unit/Support/function-shadows.php';

// Bootstrap the installed Nextcloud found above (a tree that is not installed
// never gets here, see the top of this file). NC's tests/autoload.php requires
// lib/base.php itself, so it sits behind the same guard, and so do the OC_App
// calls that need a booted server.
if (!defined('OC_CONSOLE')) {
	try {
		require_once $stackiqNcRoot . '/lib/base.php';

		// Load Test\TestCase and other NC test classes (NC convention).
		if (file_exists($stackiqNcRoot . '/tests/autoload.php') === true) {
			require_once $stackiqNcRoot . '/tests/autoload.php';
		}

		// Load all enabled apps, then our specific app, then clear hooks
		// for testing. These need a booted server, so they belong inside the
		// same try: when base.php fails part-way there is no OC_App to call,
		// and the warning below is the whole answer.
		\OC_App::loadApps();
		\OC_App::loadApp('stackiq');
		OC_Hook::clear();
	} catch (\Throwable $e) {
		// The tree IS installed, so the dangerous case this guard exists for
		// (loading a bare source tree) did not happen. base.php still failed
		// part-way.
		//
		// This does NOT abort. `OC::$server` is a typed static, so a half-built
		// container cannot be unset, and aborting was tried: it turned all six
		// PHPUnit legs red on a suite that passes (humaniq, 2026-09-08). The
		// runaway this guard exists for needs an autowiring lookup to reach the
		// poisoned container, this app has none in lib, and phpunit.xml's 2G cap
		// bounds one anyway.
		//
		// So: say plainly that the container is unreliable, and let the pure unit
		// tests run. A container-bound test failing loudly is the intended outcome.
		fwrite(
			STDERR,
			sprintf(
				"[stackiq/tests/bootstrap] Nextcloud at %s could not finish booting (%s).\n"
				. "  \\OC::\$server now holds a HALF-BUILT container and cannot be unset. Pure unit tests\n"
				. "  continue; anything resolving a service from that container is UNVERIFIED by this run.\n",
				$stackiqNcRoot,
				$e->getMessage()
			)
		);
	}
}

unset($stackiqNcRoot);

// Integriq's connection-registry events (adopt-connection-registry).
// ConnectionReportService sends them by string class name behind class_exists
// (ADR-041), so stackiq stays installable without integriq. The stubs mirror
// hydra connection-registry design D6 and integriq's own classes, and load only
// when the real classes are absent. They sit two directories deep on purpose:
// the tests/Stubs glob in tests/bootstrap.php loads one level and would shadow
// a real integriq before Nextcloud boots.
// Without a booted Nextcloud or OCP on the autoload path the stubs' parent
// class is missing, so they are skipped rather than fatal.
foreach (['ConnectionStatusReportedEvent', 'ConnectionRefreshRequestedEvent'] as $integriqStubEvent) {
	if (class_exists('\\OCP\\EventDispatcher\\Event') === true
		&& class_exists('\\OCA\\Integriq\\Event\\' . $integriqStubEvent) === false
	) {
		require_once __DIR__ . '/Stubs/Integriq/Event/' . $integriqStubEvent . '.php';
	}
}

unset($integriqStubEvent);

// OpenRegister's ObjectCreatedEvent, deferred for the same reason. It extends
// OCP\EventDispatcher\Event, and nextcloud/ocp ships no autoload section, so
// OCP only becomes resolvable once lib/base.php has run above. Loading it in
// the early tests/Stubs glob killed every CI PHPUnit leg in this bootstrap
// with `Class "OCP\EventDispatcher\Event" not found` before a single test ran.
// It sits two directories deep so that glob cannot reach it. When the real
// OpenRegister is enabled, class_exists() loads the real event and the stub
// stays out of the way.
if (class_exists('\\OCP\\EventDispatcher\\Event') === true
	&& class_exists('\\OCA\\OpenRegister\\Event\\ObjectCreatedEvent') === false
) {
	require_once __DIR__ . '/Stubs/OpenRegister/Event/ObjectCreatedEvent.php';
}

// Doctrine and Symfony classes only the server ships, for a run without a
// booted server. After a boot class_exists() finds the real ones.
require_once __DIR__ . '/bootstrap-stubs.php';

