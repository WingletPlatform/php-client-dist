<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr7;

use Psr\Http\Message\UriInterface;

final class Uri implements UriInterface
{
    private string $scheme = '';
    private string $userInfo = '';
    private string $host = '';
    private ?int $port = null;
    private string $path = '';
    private string $query = '';
    private string $fragment = '';

    public function __construct(string $uri = '')
    {
        if ($uri !== '') {
            $parts = parse_url($uri);
            if (is_array($parts)) {
                $this->scheme = $parts['scheme'] ?? '';
                $user = $parts['user'] ?? '';
                $pass = $parts['pass'] ?? '';
                $this->userInfo = $user . ($pass !== '' ? ':' . $pass : '');
                $this->host = $parts['host'] ?? '';
                $this->port = isset($parts['port']) ? (int)$parts['port'] : null;
                $this->path = $parts['path'] ?? '';
                $this->query = $parts['query'] ?? '';
                $this->fragment = $parts['fragment'] ?? '';
            }
        }
    }

    public function __toString(): string
    {
        $uri = '';
        if ($this->scheme !== '') $uri .= $this->scheme . ':';
        if ($this->host !== '') {
            $uri .= '//';
            if ($this->userInfo !== '') $uri .= $this->userInfo . '@';
            $uri .= $this->host;
            if ($this->port !== null) $uri .= ':' . $this->port;
        }
        $uri .= $this->path;
        if ($this->query !== '') $uri .= '?' . $this->query;
        if ($this->fragment !== '') $uri .= '#' . $this->fragment;
        return $uri;
    }

    public function getScheme(): string { return $this->scheme; }
    public function getAuthority(): string
    {
        if ($this->host === '') return '';
        $auth = '';
        if ($this->userInfo !== '') $auth .= $this->userInfo . '@';
        $auth .= $this->host;
        if ($this->port !== null) $auth .= ':' . $this->port;
        return $auth;
    }
    public function getUserInfo(): string { return $this->userInfo; }
    public function getHost(): string { return $this->host; }
    public function getPort(): ?int { return $this->port; }
    public function getPath(): string { return $this->path; }
    public function getQuery(): string { return $this->query; }
    public function getFragment(): string { return $this->fragment; }

    public function withScheme(string $scheme): UriInterface { $c = clone $this; $c->scheme = $scheme; return $c; }
    public function withUserInfo(string $user, ?string $password = null): UriInterface
    {
        $c = clone $this;
        $c->userInfo = $user . (($password !== null && $password !== '') ? ':' . $password : '');
        return $c;
    }
    public function withHost(string $host): UriInterface { $c = clone $this; $c->host = $host; return $c; }
    public function withPort(?int $port): UriInterface { $c = clone $this; $c->port = $port; return $c; }
    public function withPath(string $path): UriInterface { $c = clone $this; $c->path = $path; return $c; }
    public function withQuery(string $query): UriInterface { $c = clone $this; $c->query = ltrim($query, '?'); return $c; }
    public function withFragment(string $fragment): UriInterface { $c = clone $this; $c->fragment = ltrim($fragment, '#'); return $c; }
}
