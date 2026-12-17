<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace tiny_cursive;

use advanced_testcase;
use curl;
use moodle_exception;
use ReflectionMethod;

/**
 * Unit tests for the post-upgrade install notification: the endpoint URL derived from
 * the API URL setting, and which responses the ad hoc task retries.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\constants::base_url
 * @covers      \tiny_cursive\helper::perform_data_sent
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class install_notification_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Data provider: API URL setting => expected install endpoint.
     *
     * @return array<string, array{string, string}>
     */
    public static function api_url_provider(): array {
        $end = constants::API_END;
        return [
            'empty setting falls back to the production constant' => [
                '', constants::BASE_URL . $end,
            ],
            'versioned base (the documented value) loses its /v3' => [
                'https://api.example.com/api/v3', 'https://api.example.com/api' . $end,
            ],
            'versioned base with a trailing slash' => [
                'https://api.example.com/api/v3/', 'https://api.example.com/api' . $end,
            ],
            'unversioned base is unchanged' => [
                'https://api.example.com/api', 'https://api.example.com/api' . $end,
            ],
            'bare origin gains /api' => [
                'https://dev-api.example.com', 'https://dev-api.example.com/api' . $end,
            ],
            'port is kept' => [
                'http://localhost:8080/api/v3', 'http://localhost:8080/api' . $end,
            ],
            'value that is not a URL falls back to the production constant' => [
                'not a url', constants::BASE_URL . $end,
            ],
        ];
    }

    /**
     * The install endpoint is the unversioned /api of the configured host.
     *
     * @dataProvider api_url_provider
     * @param string $setting The tiny_cursive/python_server value
     * @param string $expected The install endpoint that should be called
     */
    public function test_install_endpoint_derived_from_api_url(string $setting, string $expected): void {
        set_config('python_server', $setting, 'tiny_cursive');

        $this->assertSame($expected, constants::base_url() . constants::API_END);
    }

    /**
     * A 2xx response with a message completes without an exception.
     */
    public function test_perform_data_sent_accepts_a_created_response(): void {
        set_config('python_server', 'https://api.example.com/api/v3', 'tiny_cursive');
        curl::mock_response(json_encode(['message' => 'Installation recorded']));

        helper::perform_data_sent((object) ['domain' => 'https://moodle.example.com/']);

        $this->expectOutputRegex('/Installation recorded/');
    }

    /**
     * Build a curl double that reports a given HTTP status and body.
     *
     * @param int $httpcode
     * @param int $errno
     * @return curl
     */
    private function curl_with_status(int $httpcode, int $errno = 0): curl {
        return new class ($httpcode, $errno) extends curl {
            /** @var int The HTTP status to report */
            private int $code;

            /**
             * Record the status and errno to report; errno and error are curl's own public properties.
             *
             * @param int $code
             * @param int $errno
             */
            public function __construct(int $code, int $errno) {
                parent::__construct();
                $this->code = $code;
                $this->errno = $errno;
                $this->error = $errno ? 'simulated network failure' : '';
            }

            /**
             * Simulated curl errno.
             *
             * @return int
             */
            public function get_errno() {
                return $this->errno;
            }

            /**
             * Simulated transfer info.
             *
             * @return array
             */
            public function get_info() {
                return ['http_code' => $this->code];
            }
        };
    }

    /**
     * Call the private response checker.
     *
     * @param curl $curl
     * @param string $response
     * @return array|null
     */
    private function check(curl $curl, string $response) {
        $method = new ReflectionMethod(helper::class, 'check_request_response');
        $method->setAccessible(true);
        return $method->invoke(null, $curl, $response);
    }

    /**
     * A 4xx is a permanent failure: logged, null returned, no exception, so the task is not retried.
     */
    public function test_client_error_is_not_retried(): void {
        $result = $this->check(
            $this->curl_with_status(404),
            json_encode(['message' => 'The route api/v3/moodle/integration/installs could not be found.'])
        );

        $this->assertNull($result);
        $this->expectOutputRegex('/rejected \(404\), not retrying/');
    }

    /**
     * Assert that the checker throws the given tiny_cursive error code for a response.
     *
     * @param string $errorcode
     * @param curl $curl
     * @param string $response
     */
    private function assert_retried(string $errorcode, curl $curl, string $response): void {
        try {
            $this->check($curl, $response);
        } catch (moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            return;
        }
        $this->fail('Expected a moodle_exception so the ad hoc task is retried.');
    }

    /**
     * A 5xx is transient and still throws so the ad hoc task is retried.
     */
    public function test_server_error_is_retried(): void {
        $this->assert_retried('httperror', $this->curl_with_status(503), 'Service Unavailable');
        $this->expectOutputRegex('/HTTP request failed\. Code: 503/');
    }

    /**
     * A network-level failure still throws so the ad hoc task is retried.
     */
    public function test_curl_error_is_retried(): void {
        $this->assert_retried('curlerror', $this->curl_with_status(0, 7), '');
        $this->expectOutputRegex('/curl error \(7\)/');
    }

    /**
     * A 2xx with a body that is not JSON still throws (the transient-failure path).
     */
    public function test_invalid_json_is_retried(): void {
        $this->assert_retried('invalidjson', $this->curl_with_status(200), '<html>not json</html>');
        $this->expectOutputRegex('/invalid JSON response/');
    }
}
