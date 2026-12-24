<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Lightweight HTTP helper using cURL when available (with Windows native CA support),
 * and falling back automatically to PHP streams when ext-curl is disabled in Apache.
 */
final class HttpClient
{
    /**
     * @param array<int, string> $headers
     * @return array{status:int, body:string, error:string}
     */
    public static function postJson(string $url, string $jsonBody, array $headers = [], int $timeout = 120): array
    {
        $headers = array_merge(['Content-Type: application/json'], $headers);
        return self::request('POST', $url, $jsonBody, $headers, $timeout);
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, body:string, error:string}
     */
    public static function get(string $url, array $headers = [], int $timeout = 10): array
    {
        return self::request('GET', $url, null, $headers, $timeout);
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, body:string, error:string}
     */
    private static function request(string $method, string $url, ?string $body, array $headers, int $timeout): array
    {
        if (function_exists('curl_init') && defined('CURLOPT_POST')) {
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CUSTOMREQUEST  => $method,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST]       = true;
                $opts[CURLOPT_POSTFIELDS] = $body ?? '';
            }
            if (defined('CURLSSLOPT_NATIVE_CA')) {
                $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, $opts);
            $raw  = curl_exec($ch);
            $err  = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($raw === false || $err !== '') {
                return ['status' => 0, 'body' => '', 'error' => $err !== '' ? $err : 'cURL-Fehler'];
            }
            return ['status' => $code, 'body' => (string) $raw, 'error' => ''];
        }

        // Stream fallback when ext-curl is not loaded (e.g. Apache mod_php)
        $httpOpts = [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ];
        if ($body !== null) {
            $httpOpts['content'] = $body;
        }
        $ctx = stream_context_create([
            'http' => $httpOpts,
            'ssl'  => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $errMsg = '';
        set_error_handler(static function (int $severity, string $msg) use (&$errMsg): bool {
            $errMsg = $msg;
            return true;
        });
        $raw = file_get_contents($url, false, $ctx);
        restore_error_handler();

        $code = 0;
        $respHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : [];
        foreach ($respHeaders as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/i', $h, $m)) {
                $code = (int) $m[1];
            }
        }
        if ($raw === false) {
            return ['status' => $code, 'body' => '', 'error' => $errMsg !== '' ? $errMsg : 'HTTP-Verbindung fehlgeschlagen'];
        }
        return ['status' => $code, 'body' => (string) $raw, 'error' => ''];
    }
}
