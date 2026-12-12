<?php

/**
 * Test stub for OCA\OpenRegister\Db\Register.
 *
 * The real Register is an NC AppFramework Entity in the OpenRegister app,
 * which is not a Composer dependency of Stackiq. SettingsService only asks
 * whether a register is an instance of it and, if so, serialises it; this
 * stub carries exactly that surface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Stubs\Db
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Stub for the OpenRegister Register entity.
 */
class Register implements \JsonSerializable {

	/**
	 * Build the register from its serialised form.
	 *
	 * @param array<string, mixed> $data The serialised register.
	 */
	public function __construct(private array $data=[]) {
	}

	/**
	 * The serialised register.
	 *
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return $this->data;
	}

}//end class
