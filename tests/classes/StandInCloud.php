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

namespace fiftyone\pipeline\devicedetection\tests\classes;

use fiftyone\pipeline\tests\PhpMessage;

/**
 * A stand-in for the cloud service, being a script served with PHP's
 * built-in server on a free port of this machine, so that an example can
 * be run against it with no real resource key and no network.
 */
class StandInCloud
{
    // How long the stand-in has to start listening.
    private const START_SECONDS = 30;

    // How long to wait before trying a stand-in that is not yet listening
    // again.
    private const RETRY_MICROSECONDS = 100000;

    /** @var resource The PHP serving the stand-in */
    private $process;

    /** @var string The address the stand-in listens on */
    private $address;

    /**
     * Serves the script and waits until it listens.
     *
     * @param string $script The stand-in, which answers every request
     */
    public function __construct(string $script)
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('No free port was found.');
        }
        $this->address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [PHP_BINARY, '-S', $this->address, $script],
            [0 => ['pipe', 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            dirname($script)
        );
        if (!is_resource($process)) {
            throw new \RuntimeException("{$script} could not be served.");
        }
        fclose($pipes[0]);
        $this->process = $process;

        $address = $this->address;
        $deadline = microtime(true) + self::START_SECONDS;
        do {
            $connection = PhpMessage::take(function () use ($address) {
                return stream_socket_client('tcp://' . $address, $code, $reason, 1);
            });
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(self::RETRY_MICROSECONDS);
        } while (microtime(true) < $deadline && proc_get_status($process)['running']);

        $this->stop();

        throw new \RuntimeException("{$script} did not start listening on {$this->address}.");
    }

    /**
     * The address of the stand-in as the examples take it, in the
     * _51DEGREES_CLOUD_ENDPOINT environment variable.
     */
    public function endPoint(): string
    {
        return 'http://' . $this->address . '/api/v4/';
    }

    /**
     * Stops the stand-in.
     */
    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }
}
