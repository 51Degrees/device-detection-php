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

namespace fiftyone\pipeline\devicedetection\examples\cloud\classes;

use fiftyone\pipeline\cloudrequestengine\CloudRequestEngine;
use fiftyone\pipeline\cloudrequestengine\Constants;

/**
 * Human Confidence gate. See ../humanConfidenceWeb.php for the flow.
 */
class HumanConfidenceWeb
{
    // The environment variable the License Key is read from.
    public const LICENSE_KEY_VARIABLE = '_51DEGREES_LICENSE_KEY';

    // The limit on each request to the cloud unless the timeoutSeconds
    // setting gives one. A short limit, so a slow cloud can't hang the
    // website.
    public const TIMEOUT_SECONDS_DEFAULT = 2.0;

    // How long the server keeps a session's answer before it checks again.
    public const KEEP_SECONDS = 30 * 60;

    // Larger than any sealed value. A larger value is never sent.
    public const MAX_SEALED = 16384;

    // The path the holding page posts the sealed value to.
    public const HUMAN_CHECK_PATH = '/human-check';

    // The parameter the holding page reloads with.
    public const RELOADED_PARAMETER = 'reloaded';

    // The property the Resource Key must include.
    private const PROPERTY = 'humanconfidence';

    /** @var string */
    private $resourceKey = '';

    /** @var string */
    private $licenseKey = '';

    /** @var string The cloud API base, ending in a slash */
    private $api = Constants::BASE_URL_DEFAULT;

    /** @var float */
    private $timeoutSeconds = self::TIMEOUT_SECONDS_DEFAULT;

    /**
     * The settings the environment variables give.
     *
     * @return array<string, null|string>
     */
    public static function getSettingsFromEnv()
    {
        return [
            'resourceKey' => ExampleUtils::getResourceKeyFromEnv(),
            'licenseKey' => EnvironmentVariable::read(self::LICENSE_KEY_VARIABLE),
            'cloudEndPoint' => ExampleUtils::getCloudEndpoint()
        ];
    }

    /**
     * Answers the request PHP is serving.
     *
     * @param array<string, mixed> $settings resourceKey, the Resource Key,
     * required. licenseKey, a License Key valid for Human Confidence, which
     * the server needs to redeem. cloudEndPoint, the API base including the
     * /api/v4/ segment. timeoutSeconds, the limit on each request to the
     * cloud.
     * @param callable $output Writes the answer
     */
    public function run($settings, callable $output)
    {
        $this->resourceKey = (string) ($settings['resourceKey'] ?? '');
        $this->licenseKey = (string) ($settings['licenseKey'] ?? '');
        $endpoint = trim((string) ($settings['cloudEndPoint'] ?? ''));
        if ($endpoint !== '') {
            $this->api = $endpoint;
        }
        $this->api = rtrim($this->api, '/') . '/';
        $timeoutSeconds = (float) ($settings['timeoutSeconds'] ?? 0);
        if ($timeoutSeconds > 0) {
            $this->timeoutSeconds = $timeoutSeconds;
        }

        // The built-in PHP server routes every request to one script, so
        // the example dispatches on the request path itself.
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        if ($path === '/examples-main.min.css') {
            header('Content-Type: text/css');
            $output((string) file_get_contents(__DIR__ . '/../static/examples-main.min.css'));

            return;
        }

        if ($path === '/') {
            $this->page($output);

            return;
        }

        if ($path === self::HUMAN_CHECK_PATH && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->humanCheck();

            return;
        }

        http_response_code(404);
    }

    /**
     * The page the gate protects. An unchecked session gets the holding
     * page. A checked one gets what the server decided for its answer.
     */
    private function page(callable $output)
    {
        // Each visitor gets a page of their own, so no cache may keep it.
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');

        $this->startSession();

        if (!empty($_SESSION['pass'])) {
            // The cloud could not answer the last check, so this one page
            // goes through and the next request checks again.
            unset($_SESSION['pass']);
            $this->show($output, '<p class="c-eg-page__lead">The cloud could not be ' .
                'reached, so the server let this page through and checks again ' .
                'on the next request.</p>');

            return;
        }

        $answer = $this->checked();
        if ($answer === null) {
            $this->unchecked($output);

            return;
        }

        // The server acts on the answer. Change what each answer gets to
        // suit your site.
        if ($answer === 'High') {
            $this->show($output, '<p class="c-eg-page__lead">This is the protected ' .
                'page. The server let this visit in.</p>');
        } elseif ($answer === 'Low') {
            $this->show($output, '<p class="c-eg-page__lead">This page is for people. ' .
                'To use this content in software, ask about a data license.</p>');
        } else {
            $this->show($output, '<p class="c-eg-page__lead">Your CAPTCHA, sign-in, ' .
                'or notice goes here.</p>');
        }
    }

    /**
     * What an unchecked session gets. Only this path asks the cloud about
     * the Resource Key, so a checked session costs no call to the cloud.
     */
    private function unchecked(callable $output)
    {
        if ($this->includesProperty() === false) {
            $this->show(
                $output,
                '<p class="c-eg-page__lead">The Resource Key does not include ' .
                'Human Confidence. <a href="' . htmlspecialchars(ExampleUtils::getTaggedLink(
                    'contact-us',
                    __FILE__,
                    'human-confidence-not-included'
                )) . '">Contact us</a></p>'
            );

            return;
        }

        // The holding page reloads with this parameter. Where the browser
        // still sends no session cookie, it refuses cookies, and another
        // holding page would only reload again, so it gets a notice.
        if (isset($_GET[self::RELOADED_PARAMETER]) && !isset($_COOKIE[session_name()])) {
            $this->show($output, '<p class="c-eg-page__lead">This page needs cookies ' .
                'to check your browser. Turn them on and ' .
                '<a href="/">try again</a>.</p>');

            return;
        }

        $this->holdingPage($output);
    }

    /**
     * The page an unchecked session gets. It loads the 51Degrees script
     * with the Resource Key and the session's transaction value, posts the
     * sealed value to this server, and reloads.
     */
    private function holdingPage(callable $output)
    {
        if ($this->licenseKey === '') {
            error_log(
                'No ' . self::LICENSE_KEY_VARIABLE . ' set. The server cannot redeem ' .
                'the sealed value without one, so every visitor counts as Medium.'
            );
        }

        // A random value ties the sealed value the page gets to this
        // session.
        if (!isset($_SESSION['transaction']) || !is_string($_SESSION['transaction'])) {
            $_SESSION['transaction'] = bin2hex(random_bytes(32));
        }
        $script = $this->api . rawurlencode($this->resourceKey) . '.js?transaction=' .
            rawurlencode($_SESSION['transaction']);
        $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES;

        // Read per request, so an edit to the page shows on the next load.
        $output(strtr((string) file_get_contents(__DIR__ . '/../static/humanConfidence.html'), [
            '__SCRIPT__' => htmlspecialchars($script),
            '__HUMAN_CHECK__' => (string) json_encode(self::HUMAN_CHECK_PATH, $json),
            '__RELOAD__' => (string) json_encode('/?' . self::RELOADED_PARAMETER . '=1', $json),
            '__FIND_OUT_MORE__' => ExampleUtils::getFindOutMoreHtml(__FILE__)
        ]));
    }

    /**
     * The holding page posts the sealed value here. The server redeems it
     * and keeps the answer in the session. The page gets no answer.
     */
    private function humanCheck()
    {
        $this->startSession();
        $sealed = $_POST['humanconfidence'] ?? '';
        // Take the transaction value out of the session, so it's used once.
        $transaction = $_SESSION['transaction'] ?? '';
        unset($_SESSION['transaction']);
        $answer = $this->redeem(
            is_string($sealed) ? $sealed : '',
            is_string($transaction) ? $transaction : ''
        );
        if ($answer === null) {
            // The cloud could not answer. Let the visitor through for the
            // next page, and check again after that.
            $_SESSION['pass'] = true;
        } else {
            error_log("Human Confidence {$answer} for {$_SERVER['REMOTE_ADDR']}");
            $_SESSION['human'] = [
                'answer' => $answer,
                'until' => time() + self::KEEP_SECONDS,
                'ip' => $_SERVER['REMOTE_ADDR']
            ];
        }
        http_response_code(204);
    }

    /**
     * Starts the session. PHP keeps it on the server, and the cookie holds
     * only its ID. The page sets its own Cache-Control, so PHP adds none.
     */
    private function startSession()
    {
        session_cache_limiter('');
        session_start();
    }

    /**
     * The session's answer, if it's still fresh. Otherwise null, and the
     * session counts as unchecked.
     *
     * @return null|string
     */
    private function checked()
    {
        $human = $_SESSION['human'] ?? null;
        // An answer counts only for the IP address it was given for.
        if (!is_array($human) || ($human['until'] ?? 0) < time() ||
            ($human['ip'] ?? null) !== $_SERVER['REMOTE_ADDR']) {
            return null;
        }

        return is_string($human['answer'] ?? null) ? $human['answer'] : null;
    }

    /**
     * Redeems a sealed value with the cloud, for the session's transaction
     * value. Returns High, Medium, or Low, or null if the cloud can't be
     * reached or doesn't answer in time.
     *
     * @param string $sealed
     * @param string $transaction
     * @return null|string
     */
    private function redeem($sealed, $transaction)
    {
        // An empty or oversized value is never sent, and counts as Medium.
        // So is a value from a session with no transaction, which can't be
        // tied to it.
        if ($sealed === '' || strlen($sealed) > self::MAX_SEALED || $transaction === '') {
            return 'Medium';
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            // The License Key goes in a header, never the URL or the page.
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n" .
                'X-51D-License-Key: ' . $this->licenseKey,
            // The cloud redeems the value only for the transaction it was
            // made for.
            'content' => http_build_query([
                'sealedResult' => $sealed,
                'transaction' => $transaction
            ]),
            'timeout' => $this->timeoutSeconds,
            // Read an error answer instead of failing.
            'ignore_errors' => true
        ]]);
        // Keep the warning a failed call raises, to log it below.
        $warning = null;
        set_error_handler(
            static function (int $level, string $text) use (&$warning): bool {
                $warning = $text;
                return true;
            },
            E_WARNING
        );
        try {
            $body = file_get_contents($this->api . 'hc/redeem', false, $context);
        } finally {
            restore_error_handler();
        }
        if ($body === false) {
            error_log('The cloud could not be reached: ' .
                $this->withoutLicenseKey($warning ?? 'no answer'));

            return null;
        }
        // An error status, an answer that isn't JSON, or any status other
        // than success counts as Medium.
        $statusLine = isset($http_response_header) ? (string) ($http_response_header[0] ?? '') : '';
        $json = json_decode($body, true);
        if (
            preg_match('{^HTTP/\S+ 2\d\d}', $statusLine) !== 1 ||
            !is_array($json) ||
            ($json['status'] ?? null) !== 'success'
        ) {
            return 'Medium';
        }

        return in_array($json['humanConfidence'] ?? null, ['High', 'Medium', 'Low'], true)
            ? $json['humanConfidence'] : 'Medium';
    }

    /**
     * A page of the example with the content given.
     *
     * @param string $content
     */
    private function show(callable $output, $content)
    {
        $output(
            "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n" .
            "<title>Human Confidence example</title>\n" .
            "<link rel=\"stylesheet\" href=\"examples-main.min.css\">\n</head>\n<body>\n" .
            "<div class=\"c-eg-page\">\n" .
            "<h2 class=\"c-eg-page__title\">Human Confidence example</h2>\n" .
            $content . "\n" .
            ExampleUtils::getFindOutMoreHtml(__FILE__) .
            "</div>\n</body>\n</html>\n"
        );
    }

    /**
     * Whether the Resource Key includes the property, from the list of
     * properties the Cloud Request Engine got for it. Null where the
     * engine didn't get the list, and the gate then runs as usual.
     *
     * @return null|bool
     */
    private function includesProperty()
    {
        $settings = [
            'resourceKey' => $this->resourceKey,
            'cloudEndPoint' => $this->api,
            'timeoutSeconds' => $this->timeoutSeconds
        ];
        if ($this->licenseKey !== '') {
            $settings['licenseKey'] = $this->licenseKey;
        }
        try {
            $engine = new CloudRequestEngine($settings);
        } catch (\Exception $e) {
            error_log('The Cloud Request Engine could not be made: ' .
                $this->withoutLicenseKey($e->getMessage()));

            return null;
        }
        if (!$engine->propertiesLoaded()) {
            return null;
        }

        return isset($engine->flowElementProperties['derived'][self::PROPERTY]);
    }

    /**
     * The text with the License Key replaced, for a log entry.
     *
     * @param string $text
     * @return string
     */
    private function withoutLicenseKey($text)
    {
        return $this->licenseKey === ''
            ? $text
            : str_replace($this->licenseKey, '(hidden)', $text);
    }
}
