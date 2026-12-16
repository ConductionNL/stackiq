<?php

/**
 * Stackiq ViewGeometry.
 *
 * The plane geometry the view image needs: a box's centre and the point where
 * a line from that centre toward another point leaves the box. Pure.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Box geometry for the drawn view.
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
 */
class ViewGeometry {

	/**
	 * The centre of a box.
	 *
	 * @param array<string, mixed> $box The node.
	 *
	 * @return array{0: float, 1: float}
	 *
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
	 */
	public function centre(array $box): array {
		return [($box['x'] + ($box['width'] / 2)), ($box['y'] + ($box['height'] / 2))];
	}//end centre()

	/**
	 * Where the line from a box's centre toward a point leaves the box.
	 *
	 * @param array<string, mixed>      $box    The node.
	 * @param array{0: float, 1: float} $toward The point the line heads for.
	 *
	 * @return array{0: float, 1: float}
	 *
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
	 */
	public function edgePoint(array $box, array $toward): array {
		[$cx, $cy] = $this->centre(box: $box);
		$deltaX = ($toward[0] - $cx);
		$deltaY = ($toward[1] - $cy);
		if ($deltaX === 0.0 && $deltaY === 0.0) {
			return [$cx, $cy];
		}

		$halfWidth = ($box['width'] / 2);
		$halfHeight = ($box['height'] / 2);
		$scaleX = INF;
		if ($deltaX !== 0.0) {
			$scaleX = ($halfWidth / abs($deltaX));
		}

		$scaleY = INF;
		if ($deltaY !== 0.0) {
			$scaleY = ($halfHeight / abs($deltaY));
		}

		$scale = min($scaleX, $scaleY, 1.0);
		return [($cx + ($deltaX * $scale)), ($cy + ($deltaY * $scale))];
	}//end edgePoint()
}//end class
