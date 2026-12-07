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

use fiftyone\pipeline\cloudrequestengine\Constants as CloudRequestConstants;
use fiftyone\pipeline\core\AspectPropertyValue;
use fiftyone\pipeline\core\Pipeline;

class ExampleUtils
{
    // The environment variable used to get the resource key to use when
    // running examples. This follows the 51Degrees convention that every
    // resource key variable starts with '_51DEGREES_RESOURCE_KEY'.
    public const RESOURCE_KEY_ENV_VAR = '_51DEGREES_RESOURCE_KEY';

    /**
     * The environment variable read for the resource key when
     * RESOURCE_KEY_ENV_VAR is not set or is empty.
     *
     * @deprecated use {@see ExampleUtils::RESOURCE_KEY_ENV_VAR}
     */
    public const LEGACY_RESOURCE_KEY_ENV_VAR = 'resource_key';

    // The query string parameter the web examples accept a resource key on.
    // This is part of the URL rather than the environment, so it keeps its
    // own name.
    public const RESOURCE_KEY_QUERY_PARAM = 'resource_key';

    // The environment variable that can name the cloud service to use.
    public const CLOUD_ENDPOINT_VARIABLE = '_51DEGREES_CLOUD_ENDPOINT';

    /**
     * The environment variable read for the cloud service when
     * CLOUD_ENDPOINT_VARIABLE is not set or is empty.
     *
     * @deprecated use {@see ExampleUtils::CLOUD_ENDPOINT_VARIABLE}
     */
    public const ENDPOINT_ENV_VAR = 'cloud_endpoint';

    // What an example shows in place of a property that only a paid
    // resource key returns, when the key in use does not return it.
    public const NEEDS_PAID_KEY = 'needs a paid Resource Key';

    // The properties a free Cloud V5 Basic resource key returns, in lower
    // case. A missing one of these does not need a paid resource key, so the
    // examples do not flag it. Every other property the examples show needs a
    // paid resource key.
    public const FREE_PROPERTIES = ['ismobile', 'devicetype'];

    // Shown in place of the resource key in anything an example prints or
    // logs. A key is never printed, only whether one is set.
    public const KEY_HIDDEN = '(the resource key that is set)';

    // The Data Key of the engine that gives the hardware profiles.
    private const HARDWARE_DATA_KEY = 'hardware';

    // The Cloud Configurator page holding exactly the properties the TAC
    // and native model examples need.
    private const HARDWARE_LOOKUP_CONFIGURATION = 'configure/QKyYH5XT';

    // The utm_term of the links given when the resource key does not
    // return properties that need a paid one.
    private const PAID_PROPERTIES_TERM = 'paid-properties';

    // The repository every example lists under "Find out more".
    private const FIND_OUT_MORE_REPOSITORIES = [
        'This example' =>
            'https://github.com/51Degrees/51degrees-php/tree/main/device-detection/cloud'
    ];

    // The 51degrees.com pages every example lists under "Find out more",
    // each with the utm_term its link carries.
    private const FIND_OUT_MORE_PAGES = [
        'Device detection' => ['device-detection', 'find-out-more-device-detection'],
        'Resource keys' => [
            'documentation/_services__cloud__resource_keys.html',
            'find-out-more-resource-keys'
        ],
        'Pricing' => ['pricing', 'find-out-more-pricing'],
        'Contact us' => ['contact-us', 'find-out-more-contact']
    ];

    public static function getResourceKeyFromEnv()
    {
        $key = EnvironmentVariable::read(
            self::RESOURCE_KEY_ENV_VAR,
            self::LEGACY_RESOURCE_KEY_ENV_VAR
        );

        return $key === '' ? null : $key;
    }

    public static function getCloudEndpoint()
    {
        $endpoint = EnvironmentVariable::read(
            self::CLOUD_ENDPOINT_VARIABLE,
            self::ENDPOINT_ENV_VAR
        );

        return $endpoint === '' ? null : $endpoint;
    }

    public static function getResourceKeyFromCliArgs($argv)
    {
        if (is_array($argv) && count($argv) > 0) {
            return $argv[0];
        }

        return null;
    }

    public static function getResourceKeyFromQueryParameter()
    {
        return $_GET[self::RESOURCE_KEY_QUERY_PARAM] ?? null;
    }

    public static function getResourceKeyFromConfig($config)
    {
        $key = null;

        foreach ($config['PipelineOptions']['Elements'] as $element) {
            if (
                $element['BuilderName'] === 'fiftyone\\pipeline\\cloudrequestengine\\CloudRequestEngine' &&
                !empty($element['BuildParameters']['resourceKey']) &&
                strpos($element['BuildParameters']['resourceKey'], '!!') !== 0
            ) {
                $key = $element['BuildParameters']['resourceKey'];
                break;
            }
        }

        return $key;
    }

    public static function setResourceKeyInConfig(&$config, $key)
    {
        foreach ($config['PipelineOptions']['Elements'] as &$element) {
            if ($element['BuilderName'] === 'fiftyone\\pipeline\\cloudrequestengine\\CloudRequestEngine') {
                $element['BuildParameters']['resourceKey'] = $key;
            }
        }
    }

    /**
     * A line break, being a new line from the command line and an HTML line
     * break from a web server, so that an example reads well run either
     * way and a link at the end of a line is followed by nothing.
     *
     * @return string
     */
    public static function lineBreak()
    {
        return php_sapi_name() === 'cli' ? "\n" : "<br/>\n";
    }

    /**
     * Text shown in bold from a web server, and as it is from the command
     * line, where HTML would be printed as it stands.
     *
     * @param string $text
     * @return string
     */
    public static function bold($text)
    {
        return php_sapi_name() === 'cli'
            ? $text
            : '<b>' . htmlspecialchars($text) . '</b>';
    }

    /**
     * The text with the resource key replaced by KEY_HIDDEN. The cloud
     * service's errors carry the address of the request, which holds the
     * key.
     *
     * @param string $text
     * @param null|string $key The resource key in use
     * @return string
     */
    public static function withoutKey($text, $key)
    {
        return empty($key) ? $text : str_replace($key, self::KEY_HIDDEN, $text);
    }

    /**
     * Makes an error that ends the example, such as the cloud service
     * being out of reach, say what went wrong without the resource key.
     * From the command line the message goes to standard error, followed
     * by the "Find out more" section, and the example ends with status 1.
     * From a web server the message goes to the server's log, and the page
     * says only that the example stopped.
     *
     * @param null|string $key The resource key in use
     * @param string $exampleFile The example's file, __FILE__
     */
    public static function hideKeyInErrors($key, $exampleFile)
    {
        set_exception_handler(function ($error) use ($key, $exampleFile) {
            $message = 'The example stopped. ' . get_class($error) . ': ' .
                self::withoutKey($error->getMessage(), $key);
            if (php_sapi_name() === 'cli') {
                fwrite(STDERR, $message . "\n");
                self::printFindOutMore($exampleFile);
                exit(1);
            }
            error_log($message);
            http_response_code(500);
            echo "<p>The example stopped. The server's log says why.</p>\n";
            self::printFindOutMore($exampleFile);
        });
    }

    public static function output($message)
    {
        if (php_sapi_name() == 'cli') {
            echo $message . "\n";
        } else {
            echo "<pre>{$message}\n</pre>";
        }
    }

    /**
     * Format a property value for display.
     *
     * A property can be unavailable for three reasons, and each one reads
     * differently so the person running the example can tell them apart.
     * The property may have a value, it may have no value with the cloud
     * service giving a reason (most often that the resource key is not
     * entitled to it), or it may not be in the results at all.
     *
     * @param mixed $device An AspectDataDictionary or an array of values
     * @param string $name The property name
     * @return string
     */
    public static function getHumanReadable($device, $name)
    {
        $value = self::getPropertyValue($device, $name);

        if ($value === null) {
            return "Unknown (the property '" . $name . "' is not in the " .
                'results, so the current resource key does not include it)';
        }

        if ($value->hasValue) {
            if (is_array($value->value)) {
                return implode(', ', $value->value);
            }

            return $value->value;
        }

        $reason = $value->noValueMessage;

        if (empty($reason)) {
            $reason = "the cloud service returned no value for '" . $name .
                "' and gave no reason";
        }

        return 'Unknown (' . $reason . ')';
    }

    public static function containsAcceptCh()
    {
        foreach (headers_list() as $header) {
            $parts = explode(': ', $header);
            if (strtolower($parts[0]) === 'accept-ch') {
                return true;
            }
        }

        return false;
    }

    /**
     * Prints the message saying how to give the example a resource key, as
     * text from the command line and as a paragraph from a web server, then
     * the "Find out more" section, and ends the example successfully. Having
     * no key is how a person running the example from a fresh clone starts,
     * so it is not an error.
     *
     * @param string $message
     * @param string $exampleFile The example's file, __FILE__
     */
    public static function endWithoutResourceKey($message, $exampleFile)
    {
        echo php_sapi_name() === 'cli'
            ? $message . PHP_EOL
            : '<p>' . nl2br(htmlspecialchars($message)) . "</p>\n";

        self::printFindOutMore($exampleFile);

        exit(0);
    }

    /**
     * A link to a page on 51degrees.com, tagged as printed by an example so
     * that a visit can be traced to the example that prompted it.
     *
     * @param string $page The page's path, such as contact-us
     * @param string $exampleFile The example's file, __FILE__
     * @param string $term Where in the example the link is
     * @return string
     */
    public static function getTaggedLink($page, $exampleFile, $term)
    {
        return 'https://51degrees.com/' .
            "{$page}?utm_source=code&utm_medium=example" .
            '&utm_campaign=51degrees-php&utm_content=' .
            self::getContentSlug($exampleFile) . "&utm_term={$term}";
    }

    /**
     * The "Find out more" section every example ends with, as text, giving
     * the person running it the links to follow up.
     *
     * @param string $exampleFile The example's file, __FILE__
     * @return string
     */
    public static function getFindOutMore($exampleFile)
    {
        $lines = ['', 'Find out more', '-------------'];
        foreach (self::FIND_OUT_MORE_REPOSITORIES as $label => $url) {
            $lines[] = "{$label}: {$url}";
        }
        foreach (self::FIND_OUT_MORE_PAGES as $label => [$page, $term]) {
            $lines[] = "{$label}: " .
                self::getTaggedLink($page, $exampleFile, $term);
        }

        return implode("\n", $lines);
    }

    /**
     * The "Find out more" section for the end of a web page.
     *
     * @param string $exampleFile The page's file, __FILE__
     * @return string
     */
    public static function getFindOutMoreHtml($exampleFile)
    {
        $items = '';
        foreach (self::FIND_OUT_MORE_REPOSITORIES as $label => $url) {
            $url = htmlspecialchars($url);
            $items .= "        <li>{$label}: <a href=\"{$url}\">{$url}</a></li>\n";
        }
        foreach (self::FIND_OUT_MORE_PAGES as $label => [$page, $term]) {
            $url = htmlspecialchars(
                self::getTaggedLink($page, $exampleFile, $term)
            );
            $items .= "        <li><a href=\"{$url}\">{$label}</a></li>\n";
        }

        return "<div id=\"find-out-more\">\n" .
            "    <h3 class=\"c-eg-page__heading\">Find out more</h3>\n" .
            "    <ul>\n{$items}    </ul>\n</div>\n";
    }

    /**
     * Writes the "Find out more" section, as text from the command line and
     * as HTML from a web server.
     *
     * @param string $exampleFile The example's file, __FILE__
     */
    public static function printFindOutMore($exampleFile)
    {
        echo php_sapi_name() === 'cli'
            ? self::getFindOutMore($exampleFile) . "\n"
            : self::getFindOutMoreHtml($exampleFile);
    }

    /**
     * Whether the resource key lacks the hardware lookup that the TAC and
     * native model examples need. The hardware engine's properties are the
     * ones the cloud service lists for the key, and the key carries the
     * lookup when they include Profiles. When the list could not be read
     * while the pipeline was built, the Cloud Request Engine is asked for
     * it again, so the answer always comes from the list itself.
     *
     * @param \fiftyone\pipeline\core\Pipeline $pipeline
     * @return bool
     * @throws \Exception the cloud service's error when the list still
     *   cannot be read
     */
    public static function lacksHardwareLookup($pipeline)
    {
        $hardware = $pipeline->getElement(self::HARDWARE_DATA_KEY);
        $properties = $hardware->getProperties();

        if (!$hardware->propertyMetadataLoaded) {
            $products = $pipeline
                ->getElement(CloudRequestConstants::DATA_KEY)
                ->getEngineProperties();
            $properties = $products[self::HARDWARE_DATA_KEY] ?? [];
        }

        return !array_key_exists(
            'profiles',
            array_change_key_case($properties)
        );
    }

    /**
     * The line the TAC and native model examples print in place of their
     * lookups when the resource key lacks the hardware lookup, with links
     * to create a key that has it and to contact us about it.
     *
     * @param string $exampleFile The example's file, __FILE__
     * @return string
     */
    public static function getNoHardwareLookupMessage($exampleFile)
    {
        return 'The resource key does not include HardwarePlatform.Profiles, ' .
            'the hardware lookup this example needs, so no devices are ' .
            'listed. Create a resource key that includes it at ' .
            self::getTaggedLink(
                self::HARDWARE_LOOKUP_CONFIGURATION,
                $exampleFile,
                'no-hardware-lookup'
            ) .
            ', or contact us about it at ' .
            self::getTaggedLink(
                'contact-us',
                $exampleFile,
                'no-hardware-lookup'
            ) .
            '.';
    }

    /**
     * The properties among those named that need a paid resource key and
     * that the key in use does not return. The device engine's properties
     * are the ones the cloud service lists for the key. The FREE_PROPERTIES
     * are held back, so a missing free property is not treated as needing a
     * paid key.
     *
     * @param Pipeline $pipeline
     * @param string[] $names The property names, in any case
     * @return string[] The names the key does not return, as given
     */
    public static function getMissingProperties($pipeline, $names)
    {
        $properties = array_change_key_case(
            $pipeline->getElement('device')->getProperties()
        );

        return array_values(array_filter($names, function ($name) use ($properties) {
            return !in_array(strtolower($name), self::FREE_PROPERTIES, true)
                && !array_key_exists(strtolower($name), $properties);
        }));
    }

    /**
     * Format a property that only a paid resource key returns for display,
     * or say that it needs one when the key in use does not return it. The
     * value is only read when the key returns the property.
     *
     * @param Pipeline $pipeline
     * @param mixed $device The device results
     * @param string $name The property name
     * @return string
     */
    public static function getPaidValue($pipeline, $device, $name)
    {
        if (self::getMissingProperties($pipeline, [$name]) !== []) {
            return self::NEEDS_PAID_KEY;
        }

        return self::getHumanReadable($device, $name);
    }

    /**
     * The message an example prints once when the resource key does not
     * return properties that need a paid one. A resource key's properties
     * are chosen when it is created and cannot be changed, so the message
     * says to create a new one that includes them, and gives the link to
     * contact us about a paid resource key, which needs a paid licence key.
     *
     * @param string[] $missing The properties the key does not return
     * @param string $exampleFile The example's file, __FILE__
     * @return string
     */
    public static function getPaidPropertiesMessage($missing, $exampleFile)
    {
        $last = array_pop($missing);
        if ($missing === []) {
            $names = "{$last} needs";
            $them = 'it';
        } else {
            $names = implode(', ', $missing) .
                (count($missing) > 1 ? ',' : '') . " and {$last} need";
            $them = 'them';
        }

        return "{$names} a paid Resource Key. A Resource Key's properties " .
            'are chosen when it is created and cannot be changed, so create ' .
            "a new Resource Key that includes {$them} at " .
            self::getTaggedLink(
                'configure',
                $exampleFile,
                self::PAID_PROPERTIES_TERM
            ) .
            '. A paid Resource Key needs a paid License Key. If you do not ' .
            'have one, contact us at ' .
            self::getTaggedLink(
                'contact-us',
                $exampleFile,
                self::PAID_PROPERTIES_TERM
            );
    }

    /**
     * Read a single AspectPropertyValue out of an element data instance or
     * an array of values, returning null when it is not present rather than
     * raising a warning.
     *
     * @param mixed $device An AspectDataDictionary or an array of values
     * @param string $name The property name
     * @return null|AspectPropertyValue
     */
    private static function getPropertyValue($device, $name)
    {
        $value = null;

        if (is_array($device)) {
            $value = $device[$name] ?? null;
        } elseif (is_object($device)) {
            try {
                $value = $device->{$name};
            } catch (\Exception $e) {
                return null;
            }
        }

        return $value instanceof AspectPropertyValue ? $value : null;
    }

    /**
     * The example's path from the package's folder, in lower case with a
     * hyphen for each folder separator, such as
     * examples-cloud-gettingstartedconsole.php.
     *
     * @param string $exampleFile The example's file
     * @return string
     */
    private static function getContentSlug($exampleFile)
    {
        $path = str_replace('\\', '/', $exampleFile);
        $at = strrpos($path, '/examples/');
        $path = $at === false ? basename($path) : substr($path, $at + 1);

        return strtolower(str_replace('/', '-', $path));
    }
}
