<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Config;

final class TargetConfigBuilder
{
    /** @var array<string,mixed> */
    private array $data;

    public function __construct(string $baseUrl)
    {
        $this->data = ['base_url' => $baseUrl];
    }

    public function header(string $name, string $value): self
    {
        $this->data['headers'] ??= [];
        $this->data['headers'][$name] = $value;
        return $this;
    }

    public function timeouts(float $connectSeconds = 2.0, float $requestSeconds = 3.0): self
    {
        $this->data['timeouts'] = ['connect' => $connectSeconds, 'request' => $requestSeconds];
        return $this;
    }

    public function retry(int $attempts = 3, float $backoffSeconds = 3.0): self
    {
        $this->data['retry'] = ['attempts' => $attempts, 'backoff_seconds' => $backoffSeconds];
        return $this;
    }

    public function authNone(): self
    {
        $this->data['auth'] = ['mode' => 'none'];
        return $this;
    }

    public function authStaticBearer(string $token): self
    {
        $this->data['auth'] = ['mode' => 'static_bearer', 'static_bearer' => $token];
        return $this;
    }

    public function authApiKey(string $value, string $header = 'X-API-Key'): self
    {
        $this->data['auth'] = ['mode' => 'api_key', 'api_key' => ['header' => $header, 'value' => $value]];
        return $this;
    }


    /** @param array<string,string> $headers */
    public function authServiceToken(
        string $tokenUrl,
        string $clientId,
        string $clientSecret,
        array $headers = [],
    ): self
    {
        $this->data['auth'] = [
            'mode' => 'service_token',
            'service_token' => [
                'token_url' => $tokenUrl,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'headers' => $headers,
            ],
        ];
        return $this;
    }

    public function forwardInboundBearer(bool $forward = true): self
    {
        $this->data['auth'] ??= [];
        $this->data['auth']['forward_inbound_bearer'] = $forward;
        return $this;
    }

    public function build(): TargetConfig
    {
        return TargetConfig::fromArray($this->data);
    }
}
