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
 * @example cloud/failureToMatch.php
 *
 * This example shows how the hasValue function can help make sure
 * that meaningful values * are returned when checking properties
 * returned from the device detection engine.
 *
 * This example is available in full on [GitHub](https://github.com/51Degrees/51degrees-php/blob/main/device-detection/cloud/examples/cloud/failureToMatch.php).
 *
 * To run this example, you will need to create a **resource key**.
 * The resource key is used as short-hand to store the particular set of
 * properties you are interested in as well as any associated license keys
 * that entitle you to increased request limits and/or paid-for properties.
 * You can create a resource key using the 51Degrees [configuration page](https://51degrees.com/configure?utm_source=code&utm_medium=example&utm_campaign=51degrees-php&utm_content=examples-cloud-failuretomatch.php&utm_term=header).
 *
 * Expected output:
 *
 * ```
 * Does User-Agent 'Mozilla/5.0 (iPhone; CPU iPhone OS 11_2 like Mac OS X) AppleWebKit/604.4.7 (KHTML, like Gecko) Mobile/15C114' represent a mobile device?:
 * Yes
 * 
 * Does User-Agent 'xyfga' represent a mobile device?:
 * We don't know for sure. The reason given is:
 * No matching entries could be found for the supplied evidence.
 * This is because the supplied User-Agent cannot be mapped to any known device.
 * ```
 *
 * Each lookup also shows the Hardware Vendor, which needs a paid resource
 * key. When the key in use does not return it, the example says so, and
 * says what to do about it with a link to contact us.
*/

// First we include the deviceDetectionPipelineBuilder

require(__DIR__ . "/../../vendor/autoload.php");

use fiftyone\pipeline\devicedetection\DeviceDetectionPipelineBuilder;
use fiftyone\pipeline\devicedetection\examples\cloud\classes\ExampleUtils;

// We then create a pipeline with the builder. Create your own resource key for free at https://51degrees.com/configure?utm_source=code&utm_medium=example&utm_campaign=51degrees-php&utm_content=examples-cloud-failuretomatch.php&utm_term=top.

// Check if there is a resource key in the environment variable and use
// it if there is one. You will need to switch this for your own resource key.

$resourceKey = ExampleUtils::getResourceKeyFromEnv();

if (empty($resourceKey)) {
    $resourceKey = ExampleUtils::getResourceKeyFromQueryParameter();
}

if (empty($resourceKey)) {
    $message = "No resource key specified in the environment variable '" .
        ExampleUtils::RESOURCE_KEY_ENV_VAR . "' or the query parameter '" .
        ExampleUtils::RESOURCE_KEY_QUERY_PARAM . "'." . PHP_EOL;
    $message .= 'Create a resource key with the properties required by this example ';
    $message .= 'at https://51degrees.com/configure?utm_source=code&utm_medium=example&utm_campaign=51degrees-php&utm_content=examples-cloud-failuretomatch.php&utm_term=resource-key-required' . PHP_EOL;
    $message .= 'Once complete, populate the environment variable or query parameter ';
    $message .= 'mentioned at the start of this message with the key.';

    ExampleUtils::endWithoutResourceKey($message, __FILE__);
}

// A key is never printed, so an error that ends the example, which can
// hold the address of a request to the cloud service, says what went wrong
// without it.
ExampleUtils::hideKeyInErrors($resourceKey, __FILE__);

$builder = new DeviceDetectionPipelineBuilder(array(
    "resourceKey" => $resourceKey,
    "restrictedProperties" => array() // All properties by default
));

// Next we build the pipeline. We could additionally add extra engines and/or
// flowElements here before building.

// A site keeps the pipeline for the life of the process, or serializes it,
// so that the cloud requests made while it is built are not made on every
// page load. Anything kept that way has to be thrown away when the resource
// key changes, because a pipeline carries the properties of the key it was
// built with. This example builds it on every run, so the answer always
// belongs to the key the example was given.

$pipeline = $builder->build();

// Here we create a function that checks if a supplied User-Agent is a
// mobile device

function failuretomatch_checkifmobile($pipeline, $userAgent = "")
{

    // We create the flowData object that is used to add evidence to and read data from
    $flowData = $pipeline->createFlowData();

    // Add the User-Agent as evidence

    $flowData->evidence->set("header.user-agent", $userAgent);

    // Now we process the flowData
    $result = $flowData->process();

    // First we check if the property we're looking for has a meaningful result

    echo "Does User-Agent '" . ExampleUtils::bold($userAgent) . "' represent a mobile device?:";
    echo ExampleUtils::lineBreak();

    if ($result->device->ismobile->hasValue) {
        if ($result->device->ismobile->value) {
            print("Yes");
        } else {
            print("No");
        }
    } else {
        print("We don't know for sure. The reason given is:");
        echo ExampleUtils::lineBreak();
        // If it doesn't have a meaningful result, we echo out the reason why
        // it wasn't meaningful
        print($result->device->ismobile->noValueMessage);
        echo ExampleUtils::lineBreak();
        print("This is because the supplied User-Agent cannot be " .
            "mapped to any known device.");
    }

    // HardwareVendor needs a paid resource key. The value is read only
    // when the key in use returns it.
    echo ExampleUtils::lineBreak();
    echo 'Hardware Vendor: ' . ExampleUtils::getPaidValue(
        $pipeline,
        $result->device,
        'hardwarevendor'
    );

    echo ExampleUtils::lineBreak();
    echo ExampleUtils::lineBreak();
}


// Some example User-Agents to test

$iPhoneUA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 11_2 like Mac OS X) AppleWebKit/604.4.7 (KHTML, like Gecko) Mobile/15C114';
failuretomatch_checkifmobile($pipeline, $iPhoneUA);

$badUserAgent = 'xyfga';
failuretomatch_checkifmobile($pipeline, $badUserAgent);

// A free resource key, or a paid one set up without it, does not return
// HardwareVendor, so the example says once what to do about it.
$missing = ExampleUtils::getMissingProperties($pipeline, ['HardwareVendor']);
if ($missing !== []) {
    ExampleUtils::output(ExampleUtils::getPaidPropertiesMessage($missing, __FILE__));
}

ExampleUtils::printFindOutMore(__FILE__);
