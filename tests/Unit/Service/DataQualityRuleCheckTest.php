<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\DataQualityRuleCheck;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a rule check holds the rule's type and field and the entry's value, with an unscored start.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-completeness-score/specs/catalogue-data-quality/spec.md#requirement-req-cdq-003-a-data-quality-page-shows-how-complete-and-current-an-organisation-s-register-is
 */
class DataQualityRuleCheckTest extends TestCase {
	/**
	 * A rule without a type is a `required` rule on its field, and the entry's value for that field is taken.
	 *
	 * @return void
	 */
	public function testARuleWithoutATypeIsRequiredAndReadsTheEntryValue(): void {
		$check = new DataQualityRuleCheck(rule: ['field' => 'name'], object: ['name' => 'Alpha', 'other' => 1]);
		$this->assertSame('required', $check->type);
		$this->assertSame('name', $check->field);
		$this->assertSame('Alpha', $check->value);
	}//end testARuleWithoutATypeIsRequiredAndReadsTheEntryValue()

	/**
	 * A named type is kept, and a field the entry lacks has a null value.
	 *
	 * @return void
	 */
	public function testANamedTypeIsKeptAndAMissingFieldIsNull(): void {
		$rule  = ['field' => 'updated', 'type' => 'freshness', 'weight' => 2];
		$check = new DataQualityRuleCheck(rule: $rule, object: ['name' => 'Alpha']);
		$this->assertSame('freshness', $check->type);
		$this->assertNull($check->value);
		$this->assertSame($rule, $check->rule);
	}//end testANamedTypeIsKeptAndAMissingFieldIsNull()

	/**
	 * A new check is unscored: weight and score are 0 and the rule is not met until the derivation says so.
	 *
	 * @return void
	 */
	public function testANewCheckIsUnscored(): void {
		$check = new DataQualityRuleCheck(rule: ['field' => 'name'], object: []);
		$this->assertSame(0.0, $check->weight);
		$this->assertSame(0.0, $check->score);
		$this->assertFalse($check->met);
	}//end testANewCheckIsUnscored()
}//end class
