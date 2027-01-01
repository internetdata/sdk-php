<?php

declare(strict_types=1);

namespace InternetData;

/**
 * A started device sign-in: show the person `$device->userCode()` and
 * `$device->verificationUri()`, then pass the object to `$client->oauth->pollDeviceToken()`.
 * A program can resume a poll by constructing a new instance from the values it stored.
 */
final class DeviceAuthorization
{
    private readonly \SensitiveParameterValue $deviceCode;
    private readonly \SensitiveParameterValue $userCode;
    private readonly \SensitiveParameterValue $verificationUri;
    private readonly \SensitiveParameterValue $verificationUriComplete;

    public function __construct(
        #[\SensitiveParameter]
        string $deviceCode,
        /** What the person types in at `$verificationUri`. */
        #[\SensitiveParameter]
        string $userCode,
        #[\SensitiveParameter]
        string $verificationUri,
        /** Seconds until the codes stop working. */
        public readonly int $expiresIn,
        /** Seconds to wait between polls. */
        public readonly int $interval,
        /** `$verificationUri` with the code already in it, for a program that can open a browser. */
        #[\SensitiveParameter]
        ?string $verificationUriComplete = null,
    ) {
        $this->deviceCode = new \SensitiveParameterValue($deviceCode);
        $this->userCode = new \SensitiveParameterValue($userCode);
        $this->verificationUri = new \SensitiveParameterValue($verificationUri);
        $this->verificationUriComplete = new \SensitiveParameterValue($verificationUriComplete);
    }

    public function deviceCode(): string
    {
        return $this->deviceCode->getValue();
    }

    public function userCode(): string
    {
        return $this->userCode->getValue();
    }

    public function verificationUri(): string
    {
        return $this->verificationUri->getValue();
    }

    public function verificationUriComplete(): ?string
    {
        return $this->verificationUriComplete->getValue();
    }

    /**
     * Hide the codes and sign-in links in `var_dump` and `print_r`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), [
            'deviceCode' => '(hidden)',
            'userCode' => '(hidden)',
            'verificationUri' => '(hidden)',
            'verificationUriComplete' => $this->verificationUriComplete() === null ? null : '(hidden)',
        ]);
    }
}
