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

use fiftyone\pipeline\devicedetection\tests\classes\Constants;
use fiftyone\pipeline\devicedetection\tests\classes\HumanConfidenceWebTestCase;
use fiftyone\pipeline\devicedetection\tests\classes\ResourceKeys;

/**
 * The Human Confidence tests of what the staging cloud service serves and
 * the production one does not, being a sealed result for every call that is
 * not a licensed server call, HumanConfidenceSource and the Human Confidence
 * redeem with its status. They call the service
 * CLOUD_STAGING_ENDPOINT names, with the resource key in
 * RESOURCE_KEY_BESPOKE_STAGING, and skip, naming the variable, when either
 * is not set. A test that needs a property the key does not include fails,
 * naming the property and the variable. Only CI sets the two, in
 * .github/workflows/cloud-human-confidence.yml, which runs the Staging
 * suite of phpunit.xml. The Integration suite leaves these tests out.
 */
class HumanConfidenceWebStagingTests extends HumanConfidenceWebTestCase
{
    // Where the cloud service says why HumanConfidenceSource has no value.
    private const SOURCE_NULL_REASON = 'humanconfidencesourcenullreason';

    // A value the cloud service did not seal, for the redeem.
    private const NOT_SEALED = 'not-a-sealed-value';

    protected static function resourceKeyVariable(): string
    {
        return Constants::STAGING_RESOURCE_ENV_VAR;
    }

    protected static function endpointVariable(): string
    {
        return Constants::STAGING_ENDPOINT_ENV_VAR;
    }

    // None, so the tests skip rather than call another cloud service.
    protected static function defaultEndpoint(): ?string
    {
        return null;
    }

    // None, so the example's redeem sends the cloud service no key, which
    // it refuses the same way wherever the tests run.
    protected static function licenseKey(): ?string
    {
        return null;
    }

    /**
     * A passive request with the resource key alone is not a licensed
     * server call, so the cloud service seals HumanConfidence. The source
     * beside it is Passive, because no browser tests have run. This checks the cloud service, with no example, so a failure
     * here is the cloud service's or the key's.
     */
    public function testPassiveCallWithTheResourceKeyGetsASealedResult()
    {
        self::assertIncludesTheProperty(self::$properties);

        $derived = self::passiveAnswer(self::$key);

        $message = (string) json_encode($derived);
        $this->assertTrue(self::isSealed($derived[self::PROPERTY] ?? null), $message);
        $this->assertSame('Passive', $derived[self::SOURCE_PROPERTY] ?? null, $message);
    }

    /**
     * The first step through the example. The example asks the cloud
     * service with the resource key and the headers of the request it was
     * sent, so it gets a sealed result and passes it on, with the source
     * Passive.
     */
    public function testExamplePassiveGivesASealedResult()
    {
        self::assertIncludesTheProperty(self::$properties);

        $answer = self::get('/passive', Constants::UA_HEADER . Constants::CHROME_UA . "\r\n");

        $this->assertSame(200, $answer['status'], self::printed($answer));
        $this->assertNoFault($answer);
        $json = json_decode($answer['body'], true);
        $this->assertIsArray($json, self::printed($answer));
        $this->assertArrayNotHasKey('error', $json, self::printed($answer));
        $this->assertTrue(self::isSealed($json['humanConfidence'] ?? null), self::printed($answer));
        $this->assertSame('Passive', $json['source'] ?? null, self::printed($answer));
    }

    /**
     * The Basic product does not offer HumanConfidenceSource, so a Basic
     * key gets the source as null, with the reason it has no value. An
     * answer that leaves the source out says nothing about the product, so
     * it fails.
     */
    public function testBasicKeyGetsNoSource()
    {
        $key = ResourceKeys::find(Constants::BASIC_RESOURCE_ENV_VAR);
        if ($key === null) {
            $this->markTestSkipped(ResourceKeys::missingMessage(Constants::BASIC_RESOURCE_ENV_VAR));
        }

        $derived = self::passiveAnswer($key);

        $message = (string) json_encode($derived);
        $this->assertArrayHasKey(self::SOURCE_PROPERTY, $derived, $message);
        $this->assertNull($derived[self::SOURCE_PROPERTY], $message);
        $this->assertIsString($derived[self::SOURCE_NULL_REASON] ?? null, $message);
    }

    /**
     * The cloud service's redeem answers a value it did not seal with the
     * status unreadable and HumanConfidence Medium, which it gives whenever
     * the status is not success, and no source.
     */
    public function testRedeemOfAValueThatWasNotSealedIsUnreadable()
    {
        self::assertIncludesTheProperty(self::$properties);

        $answer = self::postToCloud('hc/redeem', [
            'resource' => self::$key,
            'sealedResult' => self::NOT_SEALED
        ]);

        $message = str_replace(
            self::$key,
            '<key>',
            "HTTP status {$answer['status']}.\nBody:\n{$answer['body']}"
        );
        $this->assertSame(200, $answer['status'], $message);
        $json = json_decode($answer['body'], true);
        $this->assertIsArray($json, $message);
        $this->assertSame('unreadable', $json['status'] ?? null, $message);
        $this->assertSame('Medium', $json['humanConfidence'] ?? null, $message);
        $this->assertArrayNotHasKey('humanConfidenceSource', $json, $message);
    }

    /**
     * Whether the value is a sealed result, being text that is not blank and
     * is not one of the levels, or Unknown, in any letter case. Unknown is
     * never a HumanConfidence answer, so it never passes as sealed.
     *
     * @param mixed $value
     */
    private static function isSealed($value): bool
    {
        return is_string($value) &&
            trim($value) !== '' &&
            !in_array(strtolower($value), array_map('strtolower', array_merge(self::LEVELS, ['Unknown'])), true);
    }

    /**
     * The third step through the example, with no license key and a value
     * the cloud service did not seal. The example sends the cloud service
     * no key, so the redeem refuses it, and the example passes the refusal
     * on with its status rather than an error of its own.
     */
    public function testExampleRedeemWithoutALicenseKeyPassesOnTheRefusal()
    {
        self::assertIncludesTheProperty(self::$properties);

        $answer = self::request('/redeem', [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(['humanconfidence' => self::NOT_SEALED])
        ]);

        $this->assertNoFault($answer);
        $this->assertSame(401, $answer['status'], self::printed($answer));
        $json = json_decode($answer['body'], true);
        $this->assertIsArray($json, self::printed($answer));
        $this->assertIsArray($json['errors'] ?? null, self::printed($answer));
        $this->assertNotEmpty($json['errors'], self::printed($answer));
        $this->assertArrayNotHasKey('error', $json, self::printed($answer));
        $this->assertArrayNotHasKey('humanConfidence', $json, self::printed($answer));
    }
}
