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
use fiftyone\pipeline\devicedetection\examples\cloud\classes\HumanConfidenceWeb;
use fiftyone\pipeline\devicedetection\tests\classes\Constants;
use fiftyone\pipeline\tests\PhpMessage;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/**
 * Serves the Human Confidence web example with PHP's built-in server,
 * pointed at a stand-in for the cloud service in
 * humanConfidenceStandInCloud.php, and asks it for what its page asks for.
 * The stand-in redeems a sealed value made for the transaction of the call,
 * so the example is checked with no key and no network.
 *
 * The page gets only the sealed value and never the answer. The server
 * redeems the sealed value at hc/redeem with the License Key in a header
 * and the session's transaction, and decides what the visit gets.
 */
class HumanConfidenceWebStandInTests extends TestCase
{
    // How long a server has to start listening.
    private const START_SECONDS = 30;

    // How long the example has to answer one request.
    private const ANSWER_SECONDS = 30;

    // How long to wait before trying a server that is not yet listening
    // again.
    private const RETRY_MICROSECONDS = 100000;

    // The License Key the stand-in redeems with.
    private const LICENSE = 'standin-license';

    // A License Key the stand-in refuses, naming it in its error.
    private const REFUSED_LICENSE = 'refused-license-WXYZ';

    // What the server shows for each answer.
    private const PROTECTED_PAGE = 'This is the protected page.';
    private const CHALLENGE = 'Your CAPTCHA, sign-in, or notice goes here.';
    private const AUTOMATED = 'This page is for people.';

    // Values a visitor could send to pose as another connection.
    private const FORGED = [
        'ja4' => 't13d1516h2_8daaf6152771_02713d6af862',
        'h2' => '1:65536;2:0;4:6291456;6:262144|15663105|0|m,a,s,p',
        'client-ip' => '203.0.113.7'
    ];

    /** @var null|resource The stand-in for the cloud service */
    private static $cloud;

    /** @var string The address the stand-in listens on */
    private static $cloudAddress = '';

    /** @var null|resource The example, where a test started it */
    private $example;

    /** @var string The address the example listens on */
    private $exampleAddress = '';

    /** @var string The session cookie the example gave */
    private $cookie = '';

    public static function setUpBeforeClass(): void
    {
        self::$cloudAddress = self::freeAddress();
        self::$cloud = self::serve(
            self::$cloudAddress,
            __DIR__ . '/humanConfidenceStandInCloud.php',
            __DIR__,
            getenv()
        );
    }

    public static function tearDownAfterClass(): void
    {
        self::stop(self::$cloud);
        self::$cloud = null;
        if (is_file(self::cloudLog())) {
            unlink(self::cloudLog());
        }
    }

    protected function tearDown(): void
    {
        self::stop($this->example);
        $this->example = null;
        $this->cookie = '';
    }

    /**
     * The first visit of a session gets the holding page, which no cache
     * may keep. It loads the client script with the resource key and a
     * transaction, and names no level.
     */
    public function testTheFirstVisitGetsTheHoldingPage()
    {
        $this->startExample('source-key', self::LICENSE);

        $answer = $this->request('GET', '/');

        $this->assertSame(200, $answer['status']);
        $this->assertSame('no-store', $answer['headers']['cache-control'] ?? null);
        $this->assertDoesNotMatchRegularExpression('/__[A-Z_]+__/', $answer['body']);
        $this->assertStringContainsString(
            'http://' . self::$cloudAddress . '/api/v4/source-key.js?transaction=',
            $answer['body']
        );
        $this->assertStringContainsString(HumanConfidenceWeb::HUMAN_CHECK_PATH, $answer['body']);
        $this->assertDoesNotMatchRegularExpression('/\b(High|Medium|Low)\b/', $answer['body']);
    }

    /**
     * A session keeps its transaction until it is used, and another session
     * gets another one.
     */
    public function testEachSessionHasItsOwnTransaction()
    {
        $this->startExample('source-key', self::LICENSE);

        $first = $this->transaction();
        $again = $this->transaction();
        $this->cookie = '';
        $other = $this->transaction();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertSame($first, $again);
        $this->assertNotSame($first, $other);
    }

    /**
     * The server redeems the sealed value at hc/redeem with the License
     * Key in its header and the session's transaction, sends nothing else,
     * and gives the page no answer. The next visit gets the protected page.
     */
    public function testHighGetsTheProtectedPage()
    {
        $this->startExample('source-key', self::LICENSE);
        $transaction = $this->transaction();
        self::clearCloudLog();

        $answer = $this->humanCheck('sealed-high-' . $transaction);

        $this->assertSame(204, $answer['status']);
        $this->assertSame('', $answer['body']);
        $this->assertSame(['/api/v4/hc/redeem sealedResult,transaction X-51D-License-Key'], self::redeemCalls());
        $this->assertStringContainsString(self::PROTECTED_PAGE, $this->request('GET', '/')['body']);
    }

    /**
     * A session that holds an answer gets its page with no call to the
     * cloud.
     */
    public function testACheckedSessionMakesNoCallToTheCloud()
    {
        $this->startExample('source-key', self::LICENSE);
        $this->humanCheck('sealed-high-' . $this->transaction());
        self::clearCloudLog();

        $page = $this->request('GET', '/')['body'];

        $this->assertStringContainsString(self::PROTECTED_PAGE, $page);
        $calls = is_file(self::cloudLog()) ? (string) file_get_contents(self::cloudLog()) : '';
        $this->assertFalse(is_file(self::cloudLog()), $calls);
    }

    /**
     * A browser that comes back from the holding page without the session
     * cookie refuses cookies, so it gets a notice and not another holding
     * page.
     */
    public function testABrowserThatRefusesCookiesGetsANotice()
    {
        $this->startExample('source-key', self::LICENSE);

        $page = $this->request('GET', '/?' . HumanConfidenceWeb::RELOADED_PARAMETER . '=1')['body'];

        $this->assertStringContainsString('This page needs cookies', $page);
        $this->assertStringNotContainsString('.js?transaction=', $page);
    }

    /**
     * Low gets the page about licensing the data.
     */
    public function testLowGetsThePageAboutLicensing()
    {
        $this->startExample('source-key', self::LICENSE);
        $this->humanCheck('sealed-low-' . $this->transaction());

        $page = $this->request('GET', '/')['body'];

        $this->assertStringContainsString(self::AUTOMATED, $page);
        $this->assertStringNotContainsString(self::PROTECTED_PAGE, $page);
    }

    /**
     * A level the visitor posts in place of the sealed value does not
     * redeem, so it counts as Medium and gets the challenge.
     */
    public function testAPostedLevelGetsTheChallenge()
    {
        $this->startExample('source-key', self::LICENSE);
        $this->transaction();

        $this->humanCheck('High');

        $page = $this->request('GET', '/')['body'];
        $this->assertStringContainsString(self::CHALLENGE, $page);
        $this->assertStringNotContainsString(self::PROTECTED_PAGE, $page);
    }

    /**
     * The ja4, h2, and IP address the visitor sends never reach the cloud.
     */
    public function testValuesTheVisitorSendsNeverReachTheCloud()
    {
        $this->startExample('source-key', self::LICENSE);
        $transaction = $this->transaction();
        self::clearCloudLog();

        $this->humanCheck('sealed-high-' . $transaction, self::FORGED, self::FORGED);

        $this->assertSame(['/api/v4/hc/redeem sealedResult,transaction X-51D-License-Key'], self::redeemCalls());
    }

    /**
     * The server takes the transaction out of the session when it redeems.
     * A later post in the session has no transaction, so nothing is sent
     * and the session counts as Medium.
     */
    public function testTheTransactionIsTakenOutOfTheSession()
    {
        $this->startExample('source-key', self::LICENSE);
        $transaction = $this->transaction();
        $this->humanCheck('sealed-low-' . $transaction);
        self::clearCloudLog();

        $this->humanCheck('sealed-high-' . $transaction);

        $this->assertSame([], self::redeemCalls());
        $this->assertStringContainsString(self::CHALLENGE, $this->request('GET', '/')['body']);
    }

    /**
     * A post from a session that never got the holding page has no
     * transaction, so nothing is sent and it counts as Medium.
     */
    public function testWithoutATransactionNothingIsSent()
    {
        $this->startExample('source-key', self::LICENSE);
        self::clearCloudLog();

        $this->humanCheck('sealed-high-');

        $this->assertSame([], self::redeemCalls());
        $this->assertStringContainsString(self::CHALLENGE, $this->request('GET', '/')['body']);
    }

    /**
     * An empty or oversized value is never sent, and counts as Medium.
     */
    public function testAnEmptyOrOversizedValueIsNeverSent()
    {
        $this->startExample('source-key', self::LICENSE);
        foreach (['', str_repeat('a', HumanConfidenceWeb::MAX_SEALED + 1)] as $sealed) {
            $this->cookie = '';
            $this->transaction();
            self::clearCloudLog();

            $this->humanCheck($sealed);

            $this->assertSame([], self::redeemCalls());
            $this->assertStringContainsString(self::CHALLENGE, $this->request('GET', '/')['body']);
        }
    }

    /**
     * Without a License Key the cloud does not redeem, so the visitor
     * counts as Medium.
     */
    public function testWithoutALicenseKeyTheVisitorCountsAsMedium()
    {
        $this->startExample('source-key', null);

        $this->humanCheck('sealed-high-' . $this->transaction());

        $this->assertStringContainsString(self::CHALLENGE, $this->request('GET', '/')['body']);
    }

    /**
     * Where the cloud can't be reached, the visitor counts as Medium with
     * no source and gets the challenge, never the protected page.
     */
    public function testWhereTheCloudCannotBeReachedTheVisitorCountsAsMedium()
    {
        $this->startExample('source-key', self::LICENSE, 'http://' . self::freeAddress() . '/api/v4/');
        $this->transaction();

        $this->humanCheck('sealed-high-x');

        $page = $this->request('GET', '/')['body'];
        $this->assertStringContainsString(self::CHALLENGE, $page);
        $this->assertStringNotContainsString(self::PROTECTED_PAGE, $page);
        $this->assertStringContainsString(self::CHALLENGE, $this->request('GET', '/')['body']);
    }

    /**
     * With a License Key the cloud service refuses and names in its error,
     * no page gets any part of the key.
     */
    public function testThePageGetsNoPartOfARefusedLicenseKey()
    {
        $this->startExample('source-key', self::REFUSED_LICENSE);
        $bodies = [$this->request('GET', '/')['body']];
        $bodies[] = $this->humanCheck('sealed-high-' . $this->transaction())['body'];
        $bodies[] = $this->request('GET', '/')['body'];

        foreach ($bodies as $body) {
            $this->assertStringNotContainsString('WXYZ', $body);
            $this->assertStringNotContainsString('refused-license', $body);
        }
        $this->assertStringContainsString(self::CHALLENGE, $bodies[2]);
    }

    /**
     * The example's source never puts a level in the page, so the page
     * script reads no answer.
     */
    public function testThePageScriptReadsNoAnswer()
    {
        $page = (string) file_get_contents(__DIR__ . '/../examples/cloud/static/humanConfidence.html');

        $this->assertDoesNotMatchRegularExpression('/\b(High|Medium|Low)\b/', $page);
        $this->assertStringContainsString('location.replace(', $page);
    }

    /**
     * A key without the HumanConfidence property cannot show a level, so
     * the live tests that need one fail, naming the variable, rather than
     * skip.
     */
    public function testLiveTestsFailForAKeyWithoutTheProperty()
    {
        $message = self::failure(function () {
            HumanConfidenceWebTests::assertIncludesTheProperty(['humanconfidencesource' => true]);
        });

        $this->assertStringContainsString(Constants::RESOURCE_ENV_VAR, $message);
        $this->assertStringContainsString('HumanConfidence property', $message);
    }

    /**
     * Where the cloud service did not list the key's properties, the live
     * tests fail, naming the variable, as nothing shows the key includes
     * the property.
     */
    public function testLiveTestsFailWhereThePropertiesWereNotListed()
    {
        $message = self::failure(function () {
            HumanConfidenceWebTests::assertIncludesTheProperty(null);
        });

        $this->assertStringContainsString(Constants::RESOURCE_ENV_VAR, $message);
    }

    /**
     * The staging tests fail the same way, naming their own variable.
     */
    public function testStagingTestsFailForAKeyWithoutTheProperty()
    {
        $message = self::failure(function () {
            HumanConfidenceWebStagingTests::assertIncludesTheProperty(['humanconfidencesource' => true]);
        });

        $this->assertStringContainsString(Constants::STAGING_RESOURCE_ENV_VAR, $message);
        $this->assertStringContainsString('HumanConfidence property', $message);
    }

    /**
     * The message of the assertion the function fails.
     */
    private static function failure(callable $assertion): string
    {
        try {
            $assertion();
        } catch (AssertionFailedError $failure) {
            return $failure->getMessage();
        }
        self::fail('The assertion passed.');
    }

    /**
     * The transaction in the address of the client script the holding page
     * loads, for the session of the cookie kept.
     */
    private function transaction(): string
    {
        $body = $this->request('GET', '/')['body'];
        $this->assertSame(1, preg_match('/\.js\?transaction=([^"&]+)"/', $body, $match), $body);

        return rawurldecode($match[1]);
    }

    /**
     * The example's answer to the holding page posting the sealed value,
     * with any other form fields and query parameters given.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $query
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function humanCheck(string $sealed, array $fields = [], array $query = []): array
    {
        return $this->request(
            'POST',
            HumanConfidenceWeb::HUMAN_CHECK_PATH . ($query === [] ? '' : '?' . http_build_query($query)),
            ['humanconfidence' => $sealed] + $fields
        );
    }

    /**
     * Empties the record of the stand-in's requests.
     */
    private static function clearCloudLog(): void
    {
        if (is_file(self::cloudLog())) {
            unlink(self::cloudLog());
        }
    }

    /**
     * The requests to hc/redeem the stand-in answered since its record was
     * emptied, each as its path, its field names, and the license header
     * where it was sent.
     *
     * @return array<int, string>
     */
    private static function redeemCalls(): array
    {
        $calls = array_filter(explode("\n", is_file(self::cloudLog())
            ? (string) file_get_contents(self::cloudLog())
            : ''));

        return array_values(array_filter($calls, static function ($call) {
            return strpos($call, '/api/v4/hc/redeem ') === 0;
        }));
    }

    /**
     * Serves the example with the resource key and License Key given and
     * the stand-in as its cloud service, or the endpoint given.
     */
    private function startExample(string $key, ?string $license, ?string $endpoint = null): void
    {
        $environment = getenv();
        $environment[ExampleUtils::RESOURCE_KEY_ENV_VAR] = $key;
        $environment[ExampleUtils::CLOUD_ENDPOINT_VARIABLE] =
            $endpoint ?? 'http://' . self::$cloudAddress . '/api/v4/';
        unset($environment[HumanConfidenceWeb::LICENSE_KEY_VARIABLE]);
        if ($license !== null) {
            $environment[HumanConfidenceWeb::LICENSE_KEY_VARIABLE] = $license;
        }
        $this->exampleAddress = self::freeAddress();
        $this->example = self::serve(
            $this->exampleAddress,
            __DIR__ . '/humanConfidenceWebRouter.php',
            __DIR__ . '/../examples',
            $environment
        );
    }

    /**
     * The example's answer to a request, sent with the session cookie kept,
     * which the answer may set.
     *
     * @param null|array<string, string> $fields Form fields to post
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $method, string $path, ?array $fields = null): array
    {
        $http = [
            'method' => $method,
            'header' => Constants::UA_HEADER . Constants::CHROME_UA . "\r\n",
            'ignore_errors' => true,
            'timeout' => self::ANSWER_SECONDS
        ];
        if ($this->cookie !== '') {
            $http['header'] .= "Cookie: {$this->cookie}\r\n";
        }
        if ($fields !== null) {
            $http['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $http['content'] = http_build_query($fields);
        }
        $context = stream_context_create(['http' => $http]);
        $url = 'http://' . $this->exampleAddress . $path;
        $lines = [];
        $body = PhpMessage::take(function () use (&$url, &$context, &$lines) {
            $body = file_get_contents($url, false, $context);
            $lines = $http_response_header ?? [];

            return $body;
        });
        self::assertNotFalse($body, "The example did not answer {$path}.");

        $status = 0;
        $headers = [];
        foreach ($lines as $line) {
            if (preg_match('{^HTTP/\S+ (\d{3})}', $line, $match) === 1) {
                $status = (int) $match[1];
            } elseif (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
                if (strcasecmp(trim($name), 'Set-Cookie') === 0) {
                    $this->cookie = trim(explode(';', $value, 2)[0]);
                }
            }
        }

        return ['status' => $status, 'headers' => $headers, 'body' => (string) $body];
    }

    /**
     * The file the stand-in adds each request it answers to.
     */
    private static function cloudLog(): string
    {
        $port = (int) substr(self::$cloudAddress, (int) strrpos(self::$cloudAddress, ':') + 1);

        return sys_get_temp_dir() . '/hc-stand-in-' . $port . '.log';
    }

    /**
     * An address on this machine with a port nothing listens on.
     */
    private static function freeAddress(): string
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
     * Serves a script with PHP's built-in server and waits until it
     * listens.
     *
     * @param array<string, string> $environment
     * @return resource
     */
    private static function serve(string $address, string $script, string $folder, array $environment)
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [PHP_BINARY, '-S', $address, $script],
            [0 => ['pipe', 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            $folder,
            $environment
        );
        if (!is_resource($process)) {
            throw new \RuntimeException("{$script} could not be served.");
        }
        fclose($pipes[0]);

        $deadline = microtime(true) + self::START_SECONDS;
        do {
            $connection = PhpMessage::take(function () use (&$address, &$code, &$reason) {
                return stream_socket_client('tcp://' . $address, $code, $reason, 1);
            });
            if ($connection !== false) {
                fclose($connection);

                return $process;
            }
            usleep(self::RETRY_MICROSECONDS);
        } while (microtime(true) < $deadline && proc_get_status($process)['running']);

        self::stop($process);

        throw new \RuntimeException("{$script} did not start listening on {$address}.");
    }

    /**
     * Stops a server started by serve.
     *
     * @param null|resource $process
     */
    private static function stop($process): void
    {
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
}
