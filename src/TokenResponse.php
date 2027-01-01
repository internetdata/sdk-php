<?php

declare(strict_types=1);

namespace InternetData;

/**
 * What a completed sign-in or a refresh hands back.
 *
 * `$apikeyId` is set when the person picked one of their API keys and may still
 * read it back. `$token->apikey()`, the key itself, also needs a sign-in rather than a
 * refresh and a key whose secret can be shown again, so `$apikeyId` without
 * `$token->apikey()` is normal.
 */
final class TokenResponse
{
    private readonly \SensitiveParameterValue $accessToken;
    private readonly \SensitiveParameterValue $refreshToken;
    private readonly \SensitiveParameterValue $apikey;

    public function __construct(
        #[\SensitiveParameter]
        string $accessToken,
        /** Always `Bearer`. */
        public readonly string $tokenType,
        /** Seconds until the access token expires. */
        public readonly int $expiresIn,
        /** Spent by the refresh that presents it, so keep the one each refresh returns. */
        #[\SensitiveParameter]
        ?string $refreshToken = null,
        /** The scopes granted, space-delimited. An empty string is present, not absent. */
        public readonly ?string $scope = null,
        public readonly ?string $apikeyId = null,
        #[\SensitiveParameter]
        ?string $apikey = null,
    ) {
        $this->accessToken = new \SensitiveParameterValue($accessToken);
        $this->refreshToken = new \SensitiveParameterValue($refreshToken);
        $this->apikey = new \SensitiveParameterValue($apikey);
    }

    public function accessToken(): string
    {
        return $this->accessToken->getValue();
    }

    public function refreshToken(): ?string
    {
        return $this->refreshToken->getValue();
    }

    public function apikey(): ?string
    {
        return $this->apikey->getValue();
    }

    /**
     * Hide the access token, refresh token and API key in `var_dump` and `print_r`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), [
            'accessToken' => '(hidden)',
            'refreshToken' => $this->refreshToken() === null ? null : '(hidden)',
            'apikey' => $this->apikey() === null ? null : '(hidden)',
        ]);
    }
}
