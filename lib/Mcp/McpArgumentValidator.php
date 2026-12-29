<?php

/**
 * StackIQ McpArgumentValidator
 *
 * Typed argument checks for the MCP tools. Each returns a structured error,
 * or null when the argument is valid, so a tool refuses before it authorises
 * or calls a service (mcp-full-action-surface task 2.3).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Mcp
 * @package  OCA\Stackiq\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mcp-tool-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Mcp;

/**
 * Argument checks returning structured MCP errors.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $required marks an optional argument; the check is the same either way.
 * @spec openspec/specs/mcp-tool-surface/spec.md
 */
class McpArgumentValidator {

	private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The structured error every tool answers a refusal with.
	 *
	 * @param string $code    validation_error, unauthenticated, forbidden, not_found, unavailable or unknown_tool.
	 * @param string $message A sentence for the agent.
	 *
	 * @return array{isError: true, error: string, message: string}
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	public static function error(string $code, string $message): array {
		return ['isError' => true, 'error' => $code, 'message' => $message];
	}//end error()

	/**
	 * A service result with `ok: false` as a structured error; any other result as it is.
	 *
	 * @param array<string, mixed> $result The service result.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	public static function okOrError(array $result): array {
		if (($result['ok'] ?? true) === false) {
			return self::error(code: 'validation_error', message: (string)($result['reason'] ?? 'The request was refused.'));
		}

		return $result;
	}//end okOrError()

	/**
	 * A required UUID argument.
	 *
	 * @param array<string, mixed> $args The arguments.
	 * @param string               $name The argument name.
	 *
	 * @return array<string, mixed>|null The error, or null.
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	public function uuid(array $args, string $name): ?array {
		$value = ($args[$name] ?? null);
		if (is_string($value) === false || preg_match(self::UUID_PATTERN, $value) !== 1) {
			return self::error(code: 'validation_error', message: "Argument {$name} must be a UUID.");
		}

		return null;
	}//end uuid()

	/**
	 * A string argument of a bounded length; absent is allowed when not required.
	 *
	 * @param array<string, mixed> $args     The arguments.
	 * @param string               $name     The argument name.
	 * @param int                  $max      The maximum length.
	 * @param bool                 $required Whether it must be present.
	 *
	 * @return array<string, mixed>|null The error, or null.
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	public function string(array $args, string $name, int $max, bool $required=true): ?array {
		if (array_key_exists($name, $args) === false && $required === false) {
			return null;
		}

		if (self::isBoundedString(args: $args, name: $name, max: $max) === false) {
			return self::error(code: 'validation_error', message: "Argument {$name} must be a non-empty string of at most {$max} characters.");
		}

		return null;
	}//end string()

	/**
	 * Whether the argument is a non-empty string of at most the given length.
	 *
	 * @param array<string, mixed> $args The arguments.
	 * @param string               $name The argument name.
	 * @param int                  $max  The maximum length.
	 *
	 * @return bool
	 */
	private static function isBoundedString(array $args, string $name, int $max): bool {
		$value = ($args[$name] ?? null);

		return is_string($value) === true && $value !== '' && mb_strlen($value) <= $max;
	}//end isBoundedString()

	/**
	 * An argument that must be one of a closed list of strings; absent is allowed when not required.
	 *
	 * @param array<string, mixed> $args     The arguments.
	 * @param string               $name     The argument name.
	 * @param array<int, string>   $allowed  The allowed values.
	 * @param bool                 $required Whether it must be present.
	 *
	 * @return array<string, mixed>|null The error, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-mcp-full-action-surface/tasks.md#6.3
	 */
	public function oneOf(array $args, string $name, array $allowed, bool $required=true): ?array {
		if (array_key_exists($name, $args) === false && $required === false) {
			return null;
		}

		if (in_array(($args[$name] ?? null), $allowed, true) === false) {
			return self::error(code: 'validation_error', message: "Argument {$name} must be one of: ".implode(separator: ', ', array: $allowed).'.');
		}

		return null;
	}//end oneOf()

	/**
	 * An object argument (a JSON object, so a PHP array that is not a list).
	 *
	 * @param array<string, mixed> $args The arguments.
	 * @param string               $name The argument name.
	 *
	 * @return array<string, mixed>|null The error, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-mcp-full-action-surface/tasks.md#6.3
	 */
	public function object(array $args, string $name): ?array {
		$value = ($args[$name] ?? null);
		if (is_array($value) === false || $value === [] || array_is_list($value) === true) {
			return self::error(code: 'validation_error', message: "Argument {$name} must be a non-empty object.");
		}

		return null;
	}//end object()

	/**
	 * An optional whole number in a range.
	 *
	 * @param array<string, mixed> $args The arguments.
	 * @param string               $name The argument name.
	 * @param int                  $min  The smallest allowed value.
	 * @param int                  $max  The largest allowed value.
	 *
	 * @return array<string, mixed>|null The error, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-mcp-full-action-surface/tasks.md#6.3
	 */
	public function optionalInt(array $args, string $name, int $min, int $max): ?array {
		if (array_key_exists($name, $args) === false) {
			return null;
		}

		$value = $args[$name];
		if (is_int($value) === false || $value < $min || $value > $max) {
			return self::error(code: 'validation_error', message: "Argument {$name} must be a whole number from {$min} to {$max}.");
		}

		return null;
	}//end optionalInt()
}//end class
