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

/**
 * Human Confidence gate. PHP's built-in web server. Run, from the examples
 * folder:
 *   php -S localhost:5151 cloud/humanConfidenceWeb.php
 * then open http://localhost:5151/
 *
 * Human Confidence says how likely it is that a person is looking at the
 * page. This server decides what each visit gets from it.
 *
 * 1. The first time a session asks for the page, the server sends a
 *    holding page with Cache-Control: no-store. It makes a random
 *    transaction value for the session and keeps it in the session. The
 *    holding page loads the 51Degrees script with the Resource Key and
 *    that value, which gives the page Human Confidence as a sealed value
 *    the page can't read.
 * 2. The page posts the sealed value to /human-check on this server, and
 *    loads the page again. A browser that refuses cookies gets a notice
 *    rather than the holding page again.
 * 3. The server takes the transaction value out of the session and posts
 *    it with the sealed value to the cloud's hc/redeem, with the License
 *    Key in the X-51D-License-Key header. Unless the answer is JSON with
 *    status success, the visitor counts as Medium. The server keeps the
 *    answer in the session for 30 minutes, for the IP address it was
 *    given for, and writes it to the server log. The page never gets it.
 * 4. The server acts on the answer. High gets the page, Medium a
 *    challenge, and Low a page about licensing your data. Change these to
 *    suit your site. When the cloud can't be reached in time, the server
 *    lets that one page through and checks again on the next request.
 *
 * This server is the only party holding the License Key, which the
 * browser never sees.
 *
 * Environment variables:
 *   _51DEGREES_RESOURCE_KEY    the Resource Key, required
 *   _51DEGREES_LICENSE_KEY     a License Key valid for Human Confidence,
 *                              which the server needs to redeem
 *   _51DEGREES_CLOUD_ENDPOINT  the API base including the /api/v4/
 *                              segment, defaults to
 *                              https://cloud.51degrees.com/api/v4/
 *
 * The port is the php -S argument.
 */

require_once(__DIR__ . '/../../vendor/autoload.php');

use fiftyone\pipeline\devicedetection\examples\cloud\classes\ExampleUtils;
use fiftyone\pipeline\devicedetection\examples\cloud\classes\HumanConfidenceWeb;

function main()
{
    $settings = HumanConfidenceWeb::getSettingsFromEnv();

    if (empty($settings['resourceKey'])) {
        $message = 'Set ' . ExampleUtils::RESOURCE_KEY_ENV_VAR .
            ' to the Resource Key of the page. Create a Resource Key at ' .
            ExampleUtils::getTaggedLink('configure', __FILE__, 'resource-key-required');

        ExampleUtils::endWithoutResourceKey($message, __FILE__);
    }

    (new HumanConfidenceWeb())->run($settings, function ($message) { echo $message; });
}

main();
