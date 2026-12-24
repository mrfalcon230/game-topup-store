<?php

namespace App\Auth;

use App\Models\ApiKey;
use App\Support\ApiKeyContext;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;

/**
 * Authenticates a request from its API key instead of a session, so resellers
 * can call the catalog without a browser and without a user password.
 */
class ApiKeyGuard implements Guard
{
    use GuardHelpers;

    private ?ApiKey $resolvedKey = null;

    public function __construct(
        private readonly Request $request,
        UserProvider $userProvider,
        private readonly ApiKeyContext $context,
    ) {
        $this->provider = $userProvider;
    }

    public function user(): ?Authenticatable
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $key = $this->key();

        return $this->user = $key?->user;
    }

    public function key(): ?ApiKey
    {
        if ($this->resolvedKey !== null) {
            return $this->resolvedKey;
        }

        $plain = $this->request->header('X-Api-Key') ?: $this->request->bearerToken();

        if (! is_string($plain) || $plain === '') {
            return null;
        }

        $key = ApiKey::findByPlain($plain);

        if ($key === null) {
            return null;
        }

        $key->touchUsage($this->request->ip());
        $this->context->set($key);

        return $this->resolvedKey = $key;
    }

    public function validate(array $credentials = []): bool
    {
        return $this->provider->retrieveById($credentials['id'] ?? null) !== null;
    }

    public function setUser(Authenticatable $user): static
    {
        $this->user = $user;

        return $this;
    }
}
