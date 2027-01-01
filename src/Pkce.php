<?php

declare(strict_types=1);

namespace InternetData;

/**
 * One sign-in's PKCE pair: `$challenge` goes in the authorization URL, and
 * `$pkce->verifier()` to `$client->oauth->exchangeAuthorizationCode()`. Made by
 * `$client->oauth->createPkce()`.
 */
final class Pkce
{
    private readonly \SensitiveParameterValue $verifier;

    public function __construct(
        /** 32 random bytes as 43 characters of unpadded base64url. */
        #[\SensitiveParameter]
        string $verifier,
        /** The verifier's SHA-256, as unpadded base64url. */
        public readonly string $challenge,
        /** `S256`, the only method the server accepts. */
        public readonly string $method = 'S256',
    ) {
        $this->verifier = new \SensitiveParameterValue($verifier);
    }

    public function verifier(): string
    {
        return $this->verifier->getValue();
    }

    /**
     * Hide the verifier in `var_dump` and `print_r`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['verifier' => '(hidden)']);
    }
}
