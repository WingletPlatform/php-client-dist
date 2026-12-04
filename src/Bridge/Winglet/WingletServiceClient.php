<?php
declare(strict_types=1);

namespace Winglet\Client\Bridge\Winglet;

use Winglet\Client\Core\Exception\ClientException;
use Winglet\Client\Core\Exception\ConfigurationException as CoreConfigurationException;
use Winglet\Client\Core\Exception\HttpException as CoreHttpException;
use Winglet\Client\Core\Exception\TransportException as CoreTransportException;
use Winglet\Client\Core\Http\RequestOptions;
use Winglet\Client\Core\Http\ServiceClient;
use Winglet\Client\Core\Exception\ConfigurationException;
use Winglet\Client\Core\Exception\ClientException as BridgeClientException;

final class WingletServiceClient
{
    public function __construct(private readonly ServiceClient $inner) {}

    public function baseUrl(): string { return $this->inner->baseUrl(); }

    public function request(string $method, string $path, ?string $body = null, ?RequestOptions $options = null): \Psr\Http\Message\ResponseInterface
    {
        try {
            return $this->inner->request($method, $path, $body, $options);
        } catch (CoreConfigurationException $e) {
            throw new ConfigurationException($e->getMessage(), $e->getCode(), $e);
        } catch (CoreHttpException $e) {
            throw new BridgeClientException($this->formatHttp($e), $e->getCode(), $e);
        } catch (CoreTransportException $e) {
            throw new BridgeClientException('Transport error: ' . $e->getMessage(), $e->getCode(), $e);
        } catch (ClientException $e) {
            throw new BridgeClientException($e->getMessage(), $e->getCode(), $e);
        }
    }

    /** @return array<string,mixed> */
    public function getJson(string $path, ?RequestOptions $options = null): array
    {
        try {
            return $this->inner->getJson($path, $options);
        } catch (\Throwable $e) {
            // map through request() logic by rethrowing
            throw $e;
        }
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    public function postJson(string $path, array $payload, ?RequestOptions $options = null): array
    {
        try {
            return $this->inner->postJson($path, $payload, $options);
        } catch (\Throwable $e) {
            throw $e;
        }
    }

    private function formatHttp(CoreHttpException $e): string
    {
        $msg = $e->getMessage() . ' [' . $e->statusCode() . '] ' . $e->method() . ' ' . $e->url();
        if ($e->requestId()) $msg .= ' rid=' . $e->requestId();
        return $msg;
    }
}
