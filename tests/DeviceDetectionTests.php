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

namespace fiftyone\pipeline\devicedetection\tests;

// Fake remote address for web integration

$_SERVER['REMOTE_ADDR'] = '0.0.0.0';

use fiftyone\pipeline\devicedetection\DeviceDetectionPipelineBuilder;
use fiftyone\pipeline\devicedetection\examples\cloud\classes\ExampleUtils;
use fiftyone\pipeline\devicedetection\tests\classes\Constants;
use fiftyone\pipeline\devicedetection\tests\classes\ResourceKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeviceDetectionTests extends TestCase
{
    /**
     * The timeout a test gives a request to the cloud service. It is far
     * above anything measured on a runner, because a test must not fail
     * when the service or the network is slow. The package's own default of
     * 2 seconds, which the specification sets, is left as it is.
     */
    private const CLOUD_TIMEOUT_SECONDS = 30;

    protected $CSVDataFile = __DIR__ . '/51Degrees.csv';

    protected $iPhoneUA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 11_2 like Mac OS X) AppleWebKit/604.4.7 (KHTML, like Gecko) Mobile/15C114';

    // TODO: Fix the test
    public function __SKIP__testValueTypes()
    {
        $builder = new DeviceDetectionPipelineBuilder([
            'resourceKey' => $this->getResourceKey(),
            'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS
        ]);

        $pipeline = $builder->build();

        $flowData = $pipeline->createFlowData();

        $flowData->evidence->set('header.user-agent', $this->iPhoneUA);

        $result = $flowData->process();

        $properties = $pipeline->getElement('device')->getProperties();

        // TODO remove setheader properties from this list once UACH datafile is released.
        $excludedProperties = ['setheaderbrowseraccept-ch', 'setheaderplatformaccept-ch', 'setheaderhardwareaccept-ch'];

        foreach ($properties as &$property) {
            $key = strtolower($property['name']);

            if (!in_array($key, $excludedProperties)) {
                $apv = $result->device->getInternal($key);

                $expectedType = $property['type'];

                $this->assertNotNull($apv, $key);

                $value = $apv->value;

                switch ($expectedType) {
                    case 'Boolean':
                        if (method_exists($this, 'assertInternalType')) {
                            $this->assertInternalType('boolean', $value, $key);
                        } else {
                            $this->assertIsBool($value, $key);
                        }
                        break;
                    case 'JavaScript':
                    case 'String':
                        if (method_exists($this, 'assertInternalType')) {
                            $this->assertInternalType('string', $value, $key);
                        } else {
                            $this->assertIsString($value, $key);
                        }
                        break;
                    case 'Int32':
                        if (method_exists($this, 'assertInternalType')) {
                            $this->assertInternalType('integer', $value, $key);
                        } else {
                            $this->assertIsInt($value, $key);
                        }
                        break;
                    case 'Double':
                        if (method_exists($this, 'assertInternalType')) {
                            $this->assertInternalType('double', $value, $key);
                        } else {
                            $this->assertIsFloat($value, $key);
                        }
                        break;
                    case 'Array':
                        if (method_exists($this, 'assertInternalType')) {
                            $this->assertInternalType('array', $value, $key);
                        } else {
                            $this->assertIsArray($value, $key);
                        }
                        break;
                    default:
                        $this->fail('expected type for ' . $key . ' was ' . $expectedType);
                }
            }
        }
    }

    public function testPropertyValueBad()
    {
        $builder1 = new DeviceDetectionPipelineBuilder([
            'resourceKey' => $this->getResourceKey(),
            'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS
        ]);

        $badUA = '~';

        $pipeline1 = $builder1->build();

        $flowData1 = $pipeline1->createFlowData();

        $flowData1->evidence->set('header.user-agent', $badUA);

        $result = $flowData1->process();

        $this->assertFalse($result->device->ismobile->hasValue);
        $this->assertStringStartsWith(
            'No matching profiles could be found for the supplied evidence. ' .
            "A 'best guess' can be returned by configuring more lenient matching rules. " .
            'See https://51degrees.com/documentation/_device_detection__features__false_positive_control.html',
            $result->device->ismobile->noValueMessage
        );
    }

    public function testPropertyValueGood()
    {
        $builder = new DeviceDetectionPipelineBuilder([
            'resourceKey' => $this->getResourceKey(),
            'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS
        ]);

        $pipeline = $builder->build();

        $flowData = $pipeline->createFlowData();

        $flowData->evidence->set('header.user-agent', $this->iPhoneUA);

        $result = $flowData->process();

        $this->assertTrue($result->device->ismobile->value);
    }

    public function testGetProperties()
    {
        $builder = new DeviceDetectionPipelineBuilder([
            'resourceKey' => $this->getResourceKey(),
            'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS
        ]);

        $pipeline = $builder->build();

        $flowData = $pipeline->createFlowData();

        $flowData->evidence->set('header.user-agent', $this->iPhoneUA);
        $flowData->process();

        $properties = $pipeline->getElement('device')->getProperties();

        $this->assertSame('IsMobile', $properties['ismobile']['name']);
        $this->assertSame('Boolean', $properties['ismobile']['type']);
        $this->assertSame('Device', $properties['ismobile']['category']);
    }

    public function testAvailableProperties()
    {
        $rows = 0;
        $expectedProperties = [];

        // TODO remove setheader properties from this list once UACH datafile is released.
        $excludedProperties = ['setheaderbrowseraccept-ch', 'setheaderplatformaccept-ch', 'setheaderhardwareaccept-ch'];
        if (($handle = fopen($this->CSVDataFile, 'r')) !== false) {
            while (($row = fgetcsv($handle, 5000, ',', '"', '\\')) !== false && $rows == 0) {
                $expectedProperties = $row;
                ++$rows;
            }
        } else {
            throw new \Exception("Failed to open {$this->CSVDataFile}");
        }

        $builder = new DeviceDetectionPipelineBuilder([
            'resourceKey' => $this->getResourceKey(),
            'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS
        ]);

        $pipeline = $builder->build();

        $flowData = $pipeline->createFlowData();

        $flowData->evidence->set('header.user-agent', $this->iPhoneUA);

        $result = $flowData->process();

        $properties = $pipeline->getElement('device')->getProperties();

        foreach ($expectedProperties as &$property) {
            $key = strtolower($property);

            if (!in_array($key, $excludedProperties)) {
                // ServiceWorkers is listed in the data file but the cloud does
                // not publish it yet, so no resource key can carry it until the
                // next cloud release. Check it only when this key's accessible
                // properties include it, and otherwise skip this one assertion
                // and say why. The full check returns on its own once the cloud
                // adds the property.
                if ($key === 'serviceworkers' && !array_key_exists($key, $properties)) {
                    fwrite(STDERR, "Skipping the ServiceWorkers check: it is not in this resource key's accessible properties yet.\n");
                    continue;
                }

                $apv = $result->device->get($key);

                $this->assertNotNull($apv, $key);

                if ($apv->hasValue) {
                    $this->assertNotNull($apv->value, $key);
                } else {
                    $this->assertNotNull($apv->noValueMessage, $key);
                }
            }
        }
    }

    public static function providerCloudRequestOriginTestData()
    {
        return [
            ['', true],
            ['test.com', true],
            ['51Degrees.com', false]
        ];
    }

    /**
     * Verify that making requests using a resource key that
     * is limited to particular origins will fail or succeed
     * in the expected scenarios.
     * This is an integration test that uses the live cloud service
     * so any problems with that service could affect the result
     * of this test.
     *
     * @dataProvider providerCloudRequestOriginTestData
     * @param mixed $origin
     * @param mixed $expectException
     */
    #[DataProvider('providerCloudRequestOriginTestData')]
    public function testCloudRequestOrigin($origin, $expectException)
    {
        $exception = false;

        try {
            $builder = new DeviceDetectionPipelineBuilder([
                'resourceKey' => 'AQS5HKcyVj6B8wNG2Ug',
                'timeoutSeconds' => self::CLOUD_TIMEOUT_SECONDS,
                'cloudRequestOrigin' => $origin
            ]);

            $pipeline = $builder->build();

            $flowData = $pipeline->createFlowData();

            $flowData->evidence->set('header.user-agent', $this->iPhoneUA);

            $result = $flowData->process();
        } catch (\Exception $e) {
            $exception = true;

            $expectedMessage = "This resource key is not authorised for the domain '" . $origin . "'.";

            $this->assertStringContainsString(
                $expectedMessage,
                $e->getMessage(),
                'Exception did not contain expected text (' . $e->getMessage() . ')'
            );
        }

        $this->assertSame($expectException, $exception);
    }

    public function testFailureToMatch()
    {
        // The example reads the key from the environment itself, under the
        // name a person sets, so the key of the tests is put there while it
        // runs.
        $key = $this->getResourceKey();
        $previous = getenv(ExampleUtils::RESOURCE_KEY_ENV_VAR);
        putenv(ExampleUtils::RESOURCE_KEY_ENV_VAR . '=' . $key);

        ob_start();

        try {
            include __DIR__ . '/../examples/cloud/failureToMatch.php';
        } finally {
            $output = ob_get_clean();
            putenv($previous === false
                ? ExampleUtils::RESOURCE_KEY_ENV_VAR
                : ExampleUtils::RESOURCE_KEY_ENV_VAR . '=' . $previous);
        }

        // The example asks two questions, one about a User-Agent it can
        // match and one about a User-Agent it cannot. Both answers have to
        // appear, otherwise the example stopped part way through.
        $this->assertStringContainsString(
            'represent a mobile device?',
            $output,
            "The failure to match example printed nothing useful:\n" . $output
        );
        $this->assertStringContainsString(
            'xyfga',
            $output,
            'The example did not reach the unmatchable User-Agent'
        );
        $this->assertStringContainsString(
            'cannot be mapped to any known device',
            $output,
            "The example did not explain the failure to match:\n" . $output
        );

        foreach (['Fatal error', 'Warning:', 'Undefined'] as $marker) {
            $this->assertStringNotContainsString(
                $marker,
                $output,
                "The example output contains '{$marker}':\n" . $output
            );
        }
    }

    private function getResourceKey()
    {
        $resourceKey = ResourceKeys::find(Constants::RESOURCE_ENV_VAR);

        if ($resourceKey === null) {
            $this->fail(ResourceKeys::missingMessage(Constants::RESOURCE_ENV_VAR));
        }

        return $resourceKey;
    }
}
