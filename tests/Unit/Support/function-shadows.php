<?php

/**
 * Namespaced pass-through shadows of global functions, switched by FunctionShadow.
 *
 * Loaded from the unit bootstrap, before any lib class runs: PHP caches where an
 * unqualified call resolves the first time it runs, so a shadow declared later
 * would never be seen.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb {

	use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Stackiq\\Service\\Cmdb\\tempnam') === false) {
		/**
		 * Shadow of \tempnam().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function tempnam(mixed ...$args): mixed {
			return FunctionShadow::call('tempnam', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\Cmdb\\rename') === false) {
		/**
		 * Shadow of \rename().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function rename(mixed ...$args): mixed {
			return FunctionShadow::call('rename', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\Cmdb\\copy') === false) {
		/**
		 * Shadow of \copy().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function copy(mixed ...$args): mixed {
			return FunctionShadow::call('copy', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\Cmdb\\register_shutdown_function') === false) {
		/**
		 * Shadow of \register_shutdown_function().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function register_shutdown_function(mixed ...$args): mixed {
			return FunctionShadow::call('register_shutdown_function', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\Cmdb\\glob') === false) {
		/**
		 * Shadow of \glob().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function glob(mixed ...$args): mixed {
			return FunctionShadow::call('glob', $args);
		}
	}

}

namespace OCA\Stackiq\Service\Export {

	use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Stackiq\\Service\\Export\\tempnam') === false) {
		/**
		 * Shadow of \tempnam().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function tempnam(mixed ...$args): mixed {
			return FunctionShadow::call('tempnam', $args);
		}
	}

}

namespace OCA\Stackiq\Service {

	use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Stackiq\\Service\\file_get_contents') === false) {
		/**
		 * Shadow of \file_get_contents().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function file_get_contents(mixed ...$args): mixed {
			return FunctionShadow::call('file_get_contents', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\fopen') === false) {
		/**
		 * Shadow of \fopen().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function fopen(mixed ...$args): mixed {
			return FunctionShadow::call('fopen', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\stream_get_contents') === false) {
		/**
		 * Shadow of \stream_get_contents().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function stream_get_contents(mixed ...$args): mixed {
			return FunctionShadow::call('stream_get_contents', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\class_exists') === false) {
		/**
		 * Shadow of \class_exists().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function class_exists(mixed ...$args): mixed {
			return FunctionShadow::call('class_exists', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\simplexml_load_string') === false) {
		/**
		 * Shadow of \simplexml_load_string().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function simplexml_load_string(mixed ...$args): mixed {
			return FunctionShadow::call('simplexml_load_string', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\interface_exists') === false) {
		/**
		 * Shadow of \interface_exists().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function interface_exists(mixed ...$args): mixed {
			return FunctionShadow::call('interface_exists', $args);
		}
	}

	if (function_exists('OCA\\Stackiq\\Service\\glob') === false) {
		/**
		 * Shadow of \glob().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function glob(mixed ...$args): mixed {
			return FunctionShadow::call('glob', $args);
		}
	}

}

namespace OCA\Stackiq\Service\Settings {

	use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Stackiq\\Service\\Settings\\class_exists') === false) {
		/**
		 * Shadow of \class_exists().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function class_exists(mixed ...$args): mixed {
			return FunctionShadow::call('class_exists', $args);
		}
	}

}

namespace OCA\Stackiq\EventListener {

	use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Stackiq\\EventListener\\class_exists') === false) {
		/**
		 * Shadow of \class_exists().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function class_exists(mixed ...$args): mixed {
			return FunctionShadow::call('class_exists', $args);
		}
	}

}
