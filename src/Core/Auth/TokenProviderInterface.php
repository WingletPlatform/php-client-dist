<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

interface TokenProviderInterface
{
    public function getToken(): AccessToken;
}
