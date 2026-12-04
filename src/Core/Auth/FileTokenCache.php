<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

use Winglet\Client\Core\Exception\AuthException;

/**
 * Stores token data in JSON files: {cacheDir}/{target}.json
 * Uses lock file: {cacheDir}/{target}.lock to prevent simultaneous refresh.
 */
final class FileTokenCache
{
    public function __construct(private readonly string $cacheDir)
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0770, true);
        }
    }

    public function tokenPath(string $target): string
    {
        return rtrim($this->cacheDir, '/') . '/' . $target . '.json';
    }

    public function lockPath(string $target): string
    {
        return rtrim($this->cacheDir, '/') . '/' . $target . '.lock';
    }

    public function read(string $target): ?AccessToken
    {
        $path = $this->tokenPath($target);
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['token'], $data['expires_at'])) {
            return null;
        }

        try {
            $exp = new \DateTimeImmutable((string)$data['expires_at']);
        } catch (\Throwable) {
            return null;
        }

        $type = isset($data['type']) ? (string)$data['type'] : 'Bearer';
        return new AccessToken((string)$data['token'], $exp, $type);
    }

    public function write(string $target, AccessToken $token, array $meta = []): void
    {
        $path = $this->tokenPath($target);

        $data = array_merge($meta, [
            'token' => $token->token,
            'type' => $token->type,
            'expires_at' => $token->expiresAt->format(DATE_ATOM),
            'written_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ]);

        $json = json_encode($data, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new AuthException('Failed to encode token cache JSON');
        }

        $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new AuthException('Failed to write token cache');
        }

        @chmod($tmp, 0660);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new AuthException('Failed to atomically replace token cache');
        }
    }

    /**
     * Execute a callback under an exclusive lock.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function withLock(string $target, callable $fn): mixed
    {
        $lockPath = $this->lockPath($target);
        $fh = @fopen($lockPath, 'c+');
        if ($fh === false) {
            // best-effort: run without lock
            return $fn();
        }

        try {
            if (!flock($fh, LOCK_EX)) {
                return $fn();
            }
            return $fn();
        } finally {
            @flock($fh, LOCK_UN);
            @fclose($fh);
        }
    }
}
