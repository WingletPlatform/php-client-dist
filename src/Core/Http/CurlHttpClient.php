<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Winglet\Client\Core\Exception\TransportException;
use Winglet\Client\Core\Psr7\Response;
use Winglet\Client\Core\Psr7\Stream;

/**
 * Minimal PSR-18 client using ext-curl.
 *
 * Supports timeouts through constructor defaults.
 * For per-request overrides, use ServiceClient options which will clone the client as needed.
 */
final class CurlHttpClient implements ClientInterface
{
    public function __construct(
        private readonly float $connectTimeoutSeconds = 2.0,
        private readonly float $requestTimeoutSeconds = 3.0,
        private readonly bool $tlsVerify = true,
        private readonly ?string $clientCertPath = null,
        private readonly ?string $clientKeyPath = null,
        private readonly ?string $clientKeyPassphrase = null,
    ) {}

    public function withTimeouts(?float $connect, ?float $request): self
    {
        return new self(
            $connect ?? $this->connectTimeoutSeconds,
            $request ?? $this->requestTimeoutSeconds,
            $this->tlsVerify,
            $this->clientCertPath,
            $this->clientKeyPath,
            $this->clientKeyPassphrase,
        );
    }

    public function withMtls(?string $certPath, ?string $keyPath, ?string $passphrase): self
    {
        return new self(
            $this->connectTimeoutSeconds,
            $this->requestTimeoutSeconds,
            $this->tlsVerify,
            $certPath,
            $keyPath,
            $passphrase,
        );
    }

    public function withTlsVerify(bool $verify): self
    {
        return new self(
            $this->connectTimeoutSeconds,
            $this->requestTimeoutSeconds,
            $verify,
            $this->clientCertPath,
            $this->clientKeyPath,
            $this->clientKeyPassphrase,
        );
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (!function_exists('curl_init')) {
            throw new TransportException('ext-curl is required for CurlHttpClient');
        }

        $ch = curl_init();
        if ($ch === false) {
            throw new TransportException('Unable to init curl');
        }

        $url = (string)$request->getUri();
        $method = strtoupper($request->getMethod());

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            foreach ($values as $v) {
                $headers[] = $name . ': ' . $v;
            }
        }

        $body = (string)$request->getBody();
        $hasBody = ($body !== '');

        $respHeaders = [];
        $respBody = '';

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => function($curl, $headerLine) use (&$respHeaders) {
                $len = strlen($headerLine);
                $headerLine = trim($headerLine);
                if ($headerLine === '' || !str_contains($headerLine, ':')) {
                    return $len;
                }
                [$name, $value] = explode(':', $headerLine, 2);
                $name = trim($name);
                $value = trim($value);
                $respHeaders[$name][] = $value;
                return $len;
            },
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->requestTimeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => $this->tlsVerify ? 1 : 0,
            CURLOPT_SSL_VERIFYHOST => $this->tlsVerify ? 2 : 0,
        ]);

        if ($this->clientCertPath) {
            curl_setopt($ch, CURLOPT_SSLCERT, $this->clientCertPath);
        }
        if ($this->clientKeyPath) {
            curl_setopt($ch, CURLOPT_SSLKEY, $this->clientKeyPath);
        }
        if ($this->clientKeyPassphrase) {
            curl_setopt($ch, CURLOPT_KEYPASSWD, $this->clientKeyPassphrase);
        }

        if ($hasBody && $method !== 'GET' && $method !== 'HEAD') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $respBody = curl_exec($ch);
        if ($respBody === false) {
            $err = curl_error($ch);
            $no = curl_errno($ch);
            curl_close($ch);
            throw new TransportException('HTTP transport error: ' . $err, $no);
        }

        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $response = new Response($code, Stream::fromString((string)$respBody));
        foreach ($respHeaders as $hn => $vals) {
            $response = $response->withHeader($hn, $vals);
        }

        return $response;
    }
}
