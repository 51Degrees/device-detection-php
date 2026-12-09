<?php
/* *********************************************************************
 * This Original Work is copyright of 51 Degrees Mobile Experts Limited.
 * Copyright 2026 51 Degrees Mobile Experts Limited, Davidson House,
 * Forbury Square, Reading, Berkshire, United Kingdom RG1 3EU.
 *
 * This Original Work is licensed under the European Union Public Licence
 * (EUPL) v.1.2 and is subject to its terms as set out below.
 *
 * If a copy of the EUPL was not distributed with this file, You can obtain
 * one at https://opensource.org/licenses/EUPL-1.2.
 *
 * The 'Compatible Licences' set out in the Appendix to the EUPL (as may be
 * amended by the European Commission) shall be deemed incompatible for
 * the purposes of the Work and the provisions of the compatibility
 * clause in Article 5 of the EUPL shall not apply.
 *
 * If using the Work as, or as part of, a network application, by
 * including the attribution notice(s) required under Article 5 of the EUPL
 * in the end user terms of the application under an appropriate heading,
 * such notice(s) shall fulfill the requirements of that article.
 * ********************************************************************* */

// A stand-in for the cloud service, served with PHP's built-in server for
// HumanConfidenceWebStandInTests. It answers the paths the Cloud Request
// Engine calls to list a key's properties, and hc/redeem.
//
// hc/redeem answers as the cloud service does. Where the call holds the
// License Key below in the X-51D-License-Key header, and a sealedResult of
// "sealed-high-" or "sealed-low-" followed by the call's transaction, the
// status is success and humanConfidence is High or Low. For anything else
// the status is unreadable and humanConfidence is Medium.
//
// Each request's path, the names of its form fields and query parameters,
// and whether it held the X-51D-License-Key header are added to a file
// named after the stand-in's port in the temporary folder, so a test can
// see what was called.

// The License Key the stand-in redeems with.
const STAND_IN_LICENSE = 'standin-license';

// A License Key the stand-in refuses.
const STAND_IN_REFUSED_LICENSE = 'refused-license-WXYZ';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$license = $_SERVER['HTTP_X_51D_LICENSE_KEY'] ?? null;
file_put_contents(
    sys_get_temp_dir() . '/hc-stand-in-' . (int) ($_SERVER['SERVER_PORT'] ?? 0) . '.log',
    $path . ' ' . implode(',', array_merge(array_keys($_POST), array_keys($_GET))) .
    ($license === null ? '' : ' X-51D-License-Key') . "\n",
    FILE_APPEND | LOCK_EX
);
header('Content-Type: application/json');

// A License Key the cloud service refuses, naming it as its errors can.
if (($_POST['license'] ?? $license) === STAND_IN_REFUSED_LICENSE) {
    http_response_code(400);
    echo json_encode(['errors' => ['The License Key ' . STAND_IN_REFUSED_LICENSE . ' is not valid.']]);

    return;
}

if ($path === '/api/v4/hc/redeem') {
    $transaction = (string) ($_POST['transaction'] ?? '');
    $sealed = (string) ($_POST['sealedResult'] ?? '');
    $level = null;
    if ($license === STAND_IN_LICENSE && $transaction !== '') {
        if ($sealed === 'sealed-high-' . $transaction) {
            $level = 'High';
        } elseif ($sealed === 'sealed-low-' . $transaction) {
            $level = 'Low';
        }
    }
    echo json_encode($level === null
        ? ['humanConfidence' => 'Medium', 'status' => 'unreadable']
        : ['humanConfidence' => $level, 'status' => 'success']);

    return;
}
if ($path === '/api/v4/evidencekeys') {
    echo json_encode(['header.user-agent', 'query.client-ip']);

    return;
}
if (strcasecmp($path, '/api/v4/accessibleProperties') === 0) {
    echo json_encode(['Products' => ['derived' => [
        'DataTier' => 'stand-in',
        'Properties' => [
            ['Name' => 'HumanConfidence', 'Type' => 'String', 'Category' => 'Bot Detection'],
            ['Name' => 'HumanConfidenceSource', 'Type' => 'String', 'Category' => 'Bot Detection']
        ]
    ]]]);

    return;
}
http_response_code(404);
echo json_encode(['errors' => ['Not found']]);
