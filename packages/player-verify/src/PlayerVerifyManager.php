<?php

declare(strict_types=1);

namespace PlayerVerify;

use PlayerVerify\Contracts\CacheStore;
use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Contracts\PlayerIdVerifier;

/**
 * Runs the configured providers in order and returns one answer.
 *
 * Rules that matter in production:
 *   - a positive answer from any provider wins immediately;
 *   - "not found" is only reported when a provider that actually knows the
 *     answer (trustsNegative) said so;
 *   - a rate limit, a captcha or a dead upstream never becomes "account does
 *     not exist" - it becomes UNVERIFIED and the shop asks the buyer to check;
 *   - no provider exception can escape: the checkout page never breaks because
 *     a third party died.
 */
final class PlayerVerifyManager implements PlayerIdVerifier
{
    private const ALIASES = [
        'ff' => 'freefire',
        'freefire' => 'freefire',
        'garena' => 'freefire',
        'ffmax' => 'freefire',
        'freefiremax' => 'freefire',
        'pubg' => 'pubgmobile',
        'pubgm' => 'pubgmobile',
        'pubgmobile' => 'pubgmobile',
        'pubgid' => 'pubgmobile',
    ];

    /** @param GameProvider[] $providers */
    public function __construct(
        private readonly array $providers,
        private readonly CacheStore $cache,
        private readonly int $positiveTtl = 600,
        private readonly int $negativeTtl = 300,
        private readonly string $cachePrefix = 'player_verify',
        private readonly int $unverifiedTtl = 60,
    ) {
    }

    public function verify(string $game, string $playerId): array
    {
        $game = $this->normalizeGame($game);
        $playerId = trim($playerId);

        if ($game === null) {
            return $this->answer(false, null, null, null, 'INVALID_INPUT', 'Unknown game.', false, []);
        }

        if (!ctype_digit($playerId) || strlen($playerId) < 6 || strlen($playerId) > 15) {
            return $this->answer(false, null, null, null, 'INVALID_INPUT', 'Player ID must be 6 to 15 digits.', false, []);
        }

        $cacheKey = $this->cachePrefix . ':' . $game . ':' . $playerId;
        $cached = $this->cache->get($cacheKey);

        if (is_array($cached) && isset($cached['found'])) {
            $cached['cached'] = true;

            return $cached;
        }

        $attempts = [];
        $negativeVerdict = null;

        foreach ($this->providers as $provider) {
            if (!in_array($game, $provider->games(), true)) {
                continue;
            }

            try {
                $result = $provider->lookup($game, $playerId);
            } catch (\Throwable $e) {
                $result = [
                    'code' => 'PROVIDER_ERROR',
                    'nickname' => null,
                    'region' => null,
                    'message' => $provider->name() . ': ' . $e->getMessage(),
                    'meta' => [],
                ];
            }

            $attempts[] = [
                'provider' => $provider->name(),
                'code' => $result['code'],
                'message' => $result['message'],
                'meta' => $result['meta'] ?? [],
            ];

            if ($result['code'] === 'SUCCESS') {
                $answer = $this->answer(
                    true,
                    $result['nickname'],
                    $result['region'],
                    $provider->name(),
                    'SUCCESS',
                    'Game account found.',
                    false,
                    $attempts
                );
                $this->cache->put($cacheKey, $answer, $this->positiveTtl);

                return $answer;
            }

            if ($result['code'] === 'NOT_FOUND' && $provider->trustsNegative() && $negativeVerdict === null) {
                $negativeVerdict = $result['message'];
            }
        }

        if ($negativeVerdict !== null) {
            $answer = $this->answer(false, null, null, null, 'NOT_FOUND', $negativeVerdict, false, $attempts);
            $this->cache->put($cacheKey, $answer, $this->negativeTtl);

            return $answer;
        }

        // Nothing usable: not the customer's fault, so never say "not found".
        $answer = $this->answer(
            false,
            null,
            null,
            null,
            'UNVERIFIED',
            'We could not confirm this ID right now. Please double-check the ID, or continue and our team will verify it before delivery.',
            false,
            $attempts
        );

        // Short cache so a customer tapping "check" five times does not hammer
        // an upstream that is already struggling.
        $this->cache->put($cacheKey, $answer, $this->unverifiedTtl);

        return $answer;
    }

    private function normalizeGame(string $game): ?string
    {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $game) ?? '');

        return self::ALIASES[$key] ?? null;
    }

    private function answer(
        bool $found,
        ?string $nickname,
        ?string $region,
        ?string $provider,
        string $code,
        string $message,
        bool $cached,
        array $attempts
    ): array {
        return [
            'found' => $found,
            'nickname' => $nickname,
            'region' => $region,
            'provider' => $provider,
            'code' => $code,
            'message' => $message,
            'cached' => $cached,
            'attempts' => $attempts,
        ];
    }
}
