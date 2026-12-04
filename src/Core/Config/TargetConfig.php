<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Config;

use Winglet\Client\Core\Exception\ConfigurationException;

/**
 * Immutable configuration for one target (shortname).
 *
 * @psalm-type TargetConfigArray = array{
 *   base_url: string,
 *   headers?: array<string,string>,
 *   timeouts?: array{connect?: float, request?: float},
 *   retry?: array{attempts?: int, backoff_seconds?: float},
 *   auth?: array{
 *     mode?: string,  // none|static_bearer|identity_session|service_token|api_key|forward_inbound_bearer|local|mtls|composite
 *     forward_inbound_bearer?: bool,
 *     static_bearer?: string,
 *     api_key?: array{header?: string, value?: string},
 *     mtls?: array{cert_path?: string, key_path?: string, passphrase?: string},
 *     // service_token options may be nested under service_token or provided flatly in auth.
 *     token_url?: string,
 *     client_id?: string,
 *     client_secret?: string,
 *     service_token?: array{
 *       token_url?: string,
 *       client_id?: string,
 *       client_secret?: string,
 *       headers?: array<string,string>,
 *     },
 *     identity_session?: array{
 *       identity_base_url?: string,
 *       session_path?: string,
 *       auto_create_session?: bool,
 *       // optional extra headers for identity call, e.g. api key
 *       headers?: array<string,string>
 *     },
 *     composite?: array<int, array{mode: string, options?: array<string,mixed>}>
 *   }
 * }
 */
final class TargetConfig
{
    /** @param array<string,mixed> $data */
    private function __construct(private array $data) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        if (!isset($data['base_url']) || !is_string($data['base_url']) || trim($data['base_url']) === '') {
            throw new ConfigurationException('Target config must include non-empty base_url');
        }

        // normalize base_url (no trailing slash)
        $data['base_url'] = rtrim($data['base_url'], '/');

        return new self($data);
    }

    public static function build(string $baseUrl): TargetConfigBuilder
    {
        return new TargetConfigBuilder($baseUrl);
    }

    public function baseUrl(): string { return $this->data['base_url']; }

    /** @return array<string,string> */
    public function headers(): array
    {
        $h = $this->data['headers'] ?? [];
        return is_array($h) ? array_map('strval', $h) : [];
    }

    public function connectTimeoutSeconds(): float
    {
        $t = $this->data['timeouts']['connect'] ?? 2.0;
        return is_numeric($t) ? (float)$t : 2.0;
    }

    public function requestTimeoutSeconds(): float
    {
        $t = $this->data['timeouts']['request'] ?? 3.0;
        return is_numeric($t) ? (float)$t : 3.0;
    }

    public function retryAttempts(): int
    {
        $a = $this->data['retry']['attempts'] ?? 3;
        $a = is_numeric($a) ? (int)$a : 3;
        return max(0, $a);
    }

    public function retryBackoffSeconds(): float
    {
        $b = $this->data['retry']['backoff_seconds'] ?? 3.0;
        $b = is_numeric($b) ? (float)$b : 3.0;
        return max(0.0, $b);
    }

    /** @return array<string,mixed> */
    public function auth(): array
    {
        $a = $this->data['auth'] ?? [];
        return is_array($a) ? $a : [];
    }

    /** @return array<string,mixed> */
    public function all(): array { return $this->data; }
}
