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

use fiftyone\pipeline\devicedetection\examples\cloud\classes\ExampleUtils;
use fiftyone\pipeline\devicedetection\tests\classes\ExampleRun;
use fiftyone\pipeline\devicedetection\tests\classes\StandInCloud;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the examples that ask for properties only a paid resource key
 * returns against a stand-in for the cloud service in
 * paidPropertiesStandInCloud.php, as a person runs them, each in its own
 * PHP. With a free key, or a paid key set up without some of those
 * properties, each example must show them as needing a paid key and print
 * once the line that says what to do about it, ending with a tagged link
 * to contact us. With a paid key that has them, it must show their values
 * and print no such line. No real key and no network are needed.
 */
class PaidPropertiesStandInTests extends TestCase
{
    // The resource keys the stand-in knows: a free key, a paid key with
    // every paid property, a paid key with only HardwareVendor, a paid key
    // whose one missing property is PlatformName, and a paid key whose one
    // missing property is the free DeviceType.
    private const FREE_KEY = 'free-key';
    private const PAID_KEY = 'paid-key';
    private const PAID_KEY_WITHOUT_SOME = 'paid-key-without-some';
    private const PAID_KEY_WITHOUT_PLATFORMNAME = 'paid-key-without-platformname';
    private const PAID_KEY_WITHOUT_DEVICETYPE = 'paid-key-without-devicetype';

    // The examples, as scripts.
    private const GETTING_STARTED = 'cloud/gettingStartedConsole.php';
    private const FAILURE_TO_MATCH = 'cloud/failureToMatch.php';

    // The content slugs of the links the line gives, being the file that
    // prints it.
    private const GETTING_STARTED_CONTENT = 'examples-cloud-classes-gettingstartedconsole.php';
    private const FAILURE_TO_MATCH_CONTENT = 'examples-cloud-failuretomatch.php';

    // A contact link that follows the 51Degrees convention, with exactly
    // the five parameters in order and a term of at most 60 characters.
    private const CONTACT_LINK = '~https://51degrees\.com/contact-us\?utm_source=code' .
        '&utm_medium=example&utm_campaign=51degrees-php' .
        '&utm_content=[a-z0-9][a-z0-9._-]*&utm_term=[a-z0-9][a-z0-9._-]{0,59}$~';

    /** @var null|StandInCloud */
    private $cloud;

    protected function setUp(): void
    {
        $this->cloud = new StandInCloud(__DIR__ . '/paidPropertiesStandInCloud.php');
    }

    protected function tearDown(): void
    {
        if ($this->cloud !== null) {
            $this->cloud->stop();
        }
        $this->cloud = null;
    }

    public function testGettingStartedConsoleWithAFreeKey()
    {
        $run = $this->runScript(self::GETTING_STARTED, self::FREE_KEY);
        $this->assertNeedsPaidKey(
            $run,
            ['Platform Name', 'Platform Version', 'Browser Name', 'Browser Version', 'Hardware Vendor', 'Hardware Name'],
            $this->paidNote(
                'PlatformName, PlatformVersion, BrowserName, BrowserVersion, ' .
                'HardwareVendor, and HardwareName need',
                'them',
                self::GETTING_STARTED_CONTENT
            )
        );
    }

    public function testGettingStartedConsoleWithAPaidKeyWithoutSome()
    {
        $run = $this->runScript(self::GETTING_STARTED, self::PAID_KEY_WITHOUT_SOME);
        $this->assertStringContainsString("\tHardware Vendor: Samsung\n", $run->output, $run->printed());
        $this->assertNeedsPaidKey(
            $run,
            ['Platform Name', 'Platform Version', 'Browser Name', 'Browser Version', 'Hardware Name'],
            $this->paidNote(
                'PlatformName, PlatformVersion, BrowserName, BrowserVersion, ' .
                'and HardwareName need',
                'them',
                self::GETTING_STARTED_CONTENT
            )
        );
    }

    public function testGettingStartedConsoleWithAPaidKey()
    {
        $run = $this->runScript(self::GETTING_STARTED, self::PAID_KEY);
        $this->assertStringContainsString("\tHardware Vendor: Samsung\n", $run->output, $run->printed());
        $this->assertStringContainsString("\tHardware Name: Galaxy S9\n", $run->output, $run->printed());
        $this->assertStringContainsString("\tDevice Type: SmartPhone\n", $run->output, $run->printed());
        $this->assertNoPaidKeyLine($run);
    }

    public function testFailureToMatchWithAFreeKey()
    {
        $run = $this->runScript(self::FAILURE_TO_MATCH, self::FREE_KEY);
        $this->assertNeedsPaidKey(
            $run,
            ['Hardware Vendor'],
            $this->paidNote('HardwareVendor needs', 'it', self::FAILURE_TO_MATCH_CONTENT)
        );
    }

    public function testFailureToMatchWithAPaidKey()
    {
        $run = $this->runScript(self::FAILURE_TO_MATCH, self::PAID_KEY);
        $this->assertStringContainsString('Hardware Vendor: Samsung', $run->output, $run->printed());
        $this->assertNoPaidKeyLine($run);
    }

    /**
     * With a key whose one missing property is PlatformName, the example
     * still gives the note, so the note is not tied to a fixed list. The go
     * fix's old hard-coded list did not count PlatformName, so this guards
     * against that mistake creeping back.
     */
    public function testGettingStartedConsoleNotesAPaidPropertyOutsideTheOldList()
    {
        $run = $this->runScript(self::GETTING_STARTED, self::PAID_KEY_WITHOUT_PLATFORMNAME);
        $this->assertNeedsPaidKey(
            $run,
            ['Platform Name'],
            $this->paidNote('PlatformName needs', 'it', self::GETTING_STARTED_CONTENT)
        );
    }

    /**
     * With a key whose one missing property is the free DeviceType, the
     * example gives no note, because a missing free property does not need a
     * paid key. DeviceType guards the fix, because the old hard-coded list
     * counted it as paid, which would have given a note.
     */
    public function testGettingStartedConsoleDoesNotNoteAMissingFreeProperty()
    {
        $run = $this->runScript(self::GETTING_STARTED, self::PAID_KEY_WITHOUT_DEVICETYPE);
        $this->assertNoPaidKeyLine($run);
    }

    /**
     * A key is never printed. When the cloud service cannot be reached,
     * its error holds the address of the request, which holds the key, so
     * the example says it stopped with the key left out, and ends with
     * Find out more.
     *
     * @dataProvider consoleExamples
     */
    #[DataProvider('consoleExamples')]
    public function testAnUnreachableCloudDoesNotPrintTheKey(string $script)
    {
        $key = 'key-that-must-not-be-printed';
        $run = ExampleRun::run(
            __DIR__ . "/../examples/{$script}",
            ['-d', 'display_errors=stderr'],
            ExampleRun::RESOURCE_KEY_VARIABLES,
            [
                ExampleUtils::RESOURCE_KEY_ENV_VAR => $key,
                ExampleUtils::CLOUD_ENDPOINT_VARIABLE => 'http://' . self::closedAddress() . '/api/v4/',
            ]
        );
        $this->assertSame(1, $run->status, $run->printed());
        $this->assertStringContainsString('The example stopped. ', $run->errors, $run->printed());
        $this->assertStringContainsString(ExampleUtils::KEY_HIDDEN, $run->errors, $run->printed());
        $this->assertStringNotContainsString($key, $run->output . $run->errors, $run->printed());
        $run->assertEndsWithFindOutMore();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function consoleExamples(): array
    {
        return [
            'gettingStartedConsole' => [self::GETTING_STARTED],
            'failureToMatch' => [self::FAILURE_TO_MATCH],
            'metadataConsole' => ['cloud/metadataConsole.php'],
            'nativeModelLookupConsole' => ['cloud/nativeModelLookupConsole.php'],
            'tacLookupConsole' => ['cloud/tacLookupConsole.php'],
        ];
    }

    /**
     * The line names one property as needing a paid key, and two or more
     * as needing one, with "it" or "them" to match.
     */
    public function testThePaidPropertiesMessageNamesTheMissingProperties()
    {
        $file = __DIR__ . '/../examples/cloud/gettingStartedConsole.php';
        $this->assertStringStartsWith(
            "HardwareVendor needs a paid Resource Key. A Resource Key's",
            ExampleUtils::getPaidPropertiesMessage(['HardwareVendor'], $file)
        );
        $this->assertStringStartsWith(
            "HardwareName and HardwareVendor need a paid Resource Key. A Resource Key's",
            ExampleUtils::getPaidPropertiesMessage(['HardwareName', 'HardwareVendor'], $file)
        );
        $this->assertMatchesRegularExpression(
            self::CONTACT_LINK,
            ExampleUtils::getPaidPropertiesMessage(['HardwareVendor', 'HardwareName'], $file)
        );
    }

    /**
     * Runs the example with the key and the stand-in as its cloud service,
     * and checks it ended successfully with the Find out more section.
     */
    private function runScript(string $script, string $key): ExampleRun
    {
        $run = ExampleRun::run(
            __DIR__ . "/../examples/{$script}",
            ['-d', 'display_errors=stderr'],
            [],
            [
                ExampleUtils::RESOURCE_KEY_ENV_VAR => $key,
                ExampleUtils::CLOUD_ENDPOINT_VARIABLE => $this->cloud->endPoint()
            ]
        );
        $this->assertSame(0, $run->status, $run->printed());
        $run->assertEndsWithFindOutMore();
        foreach (['</br>', '<br', '<b>'] as $html) {
            $this->assertStringNotContainsString($html, $run->output, $run->printed());
        }

        return $run;
    }

    /**
     * Checks each property is shown as needing a paid key, and that the
     * output holds the expected line once, on its own and before Find out
     * more, ending with a contact link that follows the convention.
     *
     * @param string[] $labels The properties as the example labels them
     */
    private function assertNeedsPaidKey(ExampleRun $run, array $labels, string $line): void
    {
        foreach ($labels as $label) {
            $this->assertStringContainsString(
                "{$label}: " . ExampleUtils::NEEDS_PAID_KEY,
                $run->output,
                $run->printed()
            );
        }
        $lines = explode("\n", $run->output);
        $said = array_keys(array_filter($lines, function ($printed) {
            return strpos($printed, "a paid Resource Key. A Resource Key's") !== false;
        }));
        $this->assertCount(1, $said, $run->printed());
        $this->assertSame($line, $lines[$said[0]], $run->printed());
        $this->assertMatchesRegularExpression(self::CONTACT_LINK, $lines[$said[0]], $run->printed());
        $this->assertLessThan(
            strrpos($run->output, ExampleRun::HEADING),
            strpos($run->output, $line),
            $run->printed()
        );
    }

    /**
     * Checks the example printed no line about a paid key.
     */
    private function assertNoPaidKeyLine(ExampleRun $run): void
    {
        $this->assertStringNotContainsString(ExampleUtils::NEEDS_PAID_KEY, $run->output, $run->printed());
        $this->assertStringNotContainsString('a paid Resource Key', $run->output, $run->printed());
        $this->assertStringNotContainsString('utm_term=paid-properties', $run->output, $run->printed());
    }

    /**
     * An address on this machine with a port nothing listens on.
     */
    private static function closedAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('No free port was found.');
        }
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }

    /**
     * The note the example prints, naming the properties that need a paid
     * key, with "needs"/"need" and "it"/"them" already chosen in $names and
     * $them, given by the file named. The note says a Resource Key's
     * properties cannot be changed, so a new one must be created, and ends
     * with the link to contact us about a paid Resource Key.
     */
    private function paidNote(string $names, string $them, string $content): string
    {
        return $names . " a paid Resource Key. A Resource Key's properties " .
            'are chosen when it is created and cannot be changed, so create ' .
            "a new Resource Key that includes {$them} at " .
            $this->link('configure', $content) .
            '. A paid Resource Key needs a paid License Key. If you do not ' .
            'have one, contact us at ' . $this->link('contact-us', $content);
    }

    /**
     * The link the line gives to a page, tagged with the file that prints
     * it.
     */
    private function link(string $page, string $content): string
    {
        return "https://51degrees.com/{$page}?utm_source=code&utm_medium=example" .
            "&utm_campaign=51degrees-php&utm_content={$content}&utm_term=paid-properties";
    }
}
