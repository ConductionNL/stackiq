<?php

/**
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

use OCP\Util;

$appId = OCA\Stackiq\AppInfo\Application::APP_ID;
// The webpack build emits a separate runtime chunk (runtimeChunk: { name: 'runtime' })
// plus shared vendor/nc-vue chunks. All must be loaded in dependency order BEFORE
// the entry chunk, otherwise __webpack_require__ is never bootstrapped and Vue never
// mounts. See GH issue #322 for the full diagnosis.
Util::addScript($appId, $appId . '-runtime');
Util::addScript($appId, $appId . '-shared-vendor');
Util::addScript($appId, $appId . '-shared-nc-vue');
Util::addScript($appId, $appId . '-settings');
// The nextcloud-vue stylesheet is copied to css/ by webpack (LibraryStylesheetCopy), not
// inserted from the bundle: without it the shell's underline tab strip draws as pills.
Util::addStyle($appId, 'nextcloud-vue');
Util::addStyle($appId, 'main');

?>

<div id="stackiq-settings"></div>
