<?php

declare(strict_types=1);

namespace InternetData;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use InternetData\Internal\Api\DatabaseV2Api;
use InternetData\Internal\Model\ChecksumsResponse;
use InternetData\Internal\Model\DatabaseFormat as WireFormat;
use InternetData\Internal\Model\DatabaseList;
use InternetData\Internal\Model\DatabaseMetadata as WireDatabaseMetadata;
use InternetData\Internal\Model\DownloadList;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * The database catalog and its downloads, which is the whole of this API.
 *
 * Reached as `$client->database`. Named `DatabaseApi` rather than `Database`
 * because `Database` is already the shape of one database family, and it is
 * what the other InternetData SDKs call this class.
 */
final class DatabaseApi
{
    // One chunk of a transfer, and therefore the ceiling on what a download of
    // any size costs in memory.
    private const CHUNK_BYTES = 1024 * 1024;

    public function __construct(
        private readonly DatabaseV2Api $api,
        private readonly Transport $transport,
        private readonly ?string $userAgent = null,
    ) {
    }

    /**
     * Every database your organization may see, with its license standing.
     *
     * This is the server's answer for this key and is never cached here, so a
     * listing taken with one key says nothing about what another key may see,
     * and a listing taken an hour ago says nothing about a family licensed
     * since.
     *
     * @return list<Database>
     * @throws InternetDataException
     */
    public function list(): array
    {
        return $this->transport->read(
            $this->api->listDatabasesRequest(),
            static fn (ResponseInterface $r): array => array_map(
                Database::fromWire(...),
                self::model($r, DatabaseList::class)->getDatabases(),
            ),
        );
    }

    /**
     * What is inside one database: schema, sample rows, row count and sizes.
     *
     * @param string $id A versioned ID, e.g. `bogon_ip_v1`.
     * @throws InternetDataException
     */
    public function metadata(string $id): DatabaseMetadata
    {
        return $this->transport->read(
            $this->api->databaseMetadataV2Request($id),
            static fn (ResponseInterface $r): DatabaseMetadata
                => DatabaseMetadata::fromWire(self::model($r, WireDatabaseMetadata::class)),
        );
    }

    /**
     * The digests for one published file.
     *
     * @param string $format `csvgz` or `mmdb`.
     * @throws InternetDataException
     */
    public function checksums(string $id, string $format): Checksums
    {
        // The digests are nested one level down, under `checksums`. Unwrapping a
        // generated response type rather than a hand-written shape is what keeps
        // the depth honest; reading a top-level `sha256` returns nothing against
        // a perfectly healthy API.
        return $this->transport->read(
            $this->api->databaseChecksumV2Request($id, self::format($format)),
            static fn (ResponseInterface $r): Checksums
                => Checksums::fromWire(self::model($r, ChecksumsResponse::class)->getChecksums()),
        );
    }

    /**
     * Your organization's recent download attempts, newest first.
     *
     * Refusals are listed too: a denial is what answers "it stopped working",
     * and its absence answers nothing.
     *
     * @param int $limit How many attempts to return. The API clamps this to 200.
     * @return list<Download>
     * @throws InternetDataException
     */
    public function downloads(int $limit = 50): array
    {
        return $this->transport->read(
            $this->api->listDownloadsRequest($limit),
            static fn (ResponseInterface $r): array => array_map(
                Download::fromWire(...),
                self::model($r, DownloadList::class)->getDownloads(),
            ),
        );
    }

    /**
     * The time-limited URL for one database file.
     *
     * The API answers `302` to object storage and the redirect is NOT followed
     * here, so what comes back is a link that authorizes itself and carries no
     * credential of yours. Hand it to whatever should run the transfer. The link
     * only has to be valid when a transfer starts, so one already running isn't
     * cut off when it lapses.
     *
     * `$build` names one build of the database, as a `database.updated`
     * webhook gives it (`20261105.0t53s5`), so the file is the one whose
     * `sha256` the webhook carries. Null or empty, the default, is the build
     * that is live. A build is kept 7 days; past that the call throws
     * `bad_request` with the message `BUILD_GONE`. A name that is not a build's
     * shape throws `InvalidArgumentException` before anything is sent.
     *
     * @param string $format `csvgz` or `mmdb`.
     * @throws InternetDataException
     */
    public function downloadUrl(string $id, string $format, ?string $build = null): string
    {
        return $this->transport->read(
            $this->api->downloadDatabaseV2Request(
                $id,
                self::format($format),
                $build === '' ? null : $build,
            ),
            static function (ResponseInterface $r): string {
                $location = $r->getHeaderLine('Location');
                if ($r->getStatusCode() === 302 && self::isWholeUrl($location)) {
                    return $location;
                }
                throw new InternetDataException(
                    ErrorKind::ServerError,
                    'expected a redirect to object storage',
                    $r->getStatusCode(),
                );
            },
        );
    }

    /**
     * Download one database file, streaming it to `$destination`.
     *
     * `$destination` is either a path to write or a stream resource you opened
     * yourself. A path is written through a neighboring `.part` file and renamed
     * on completion, so a transfer that dies half way leaves no truncated file
     * that reads as a whole database; a stream you pass is written as-is and
     * stays yours to close. Nothing larger than one chunk is ever held in
     * memory, whatever the database weighs.
     *
     * Returns the number of bytes written.
     *
     * @param string $format `csvgz` or `mmdb`.
     * @param string|resource $destination
     * @param ?string $build One build of the database, as `downloadUrl` takes it.
     * @throws InternetDataException
     */
    public function download(string $id, string $format, mixed $destination, ?string $build = null): int
    {
        // Checked before the request, so a bad destination costs no quota.
        if (!is_string($destination) && !is_resource($destination)) {
            throw new InvalidArgumentException('destination must be a path or a stream resource');
        }
        $response = $this->fetchFile($id, $format, $build);
        if (!is_string($destination)) {
            return self::drain($response, $destination);
        }

        $partial = $destination . '.part';
        $handle = Utils::tryFopen($partial, 'wb');
        try {
            $written = self::drain($response, $handle);
        } catch (Throwable $e) {
            fclose($handle);
            unlink($partial);
            throw $e;
        }
        fclose($handle);
        if (!rename($partial, $destination)) {
            unlink($partial);
            throw new RuntimeException(sprintf('could not move the database into place at %s', $destination));
        }
        return $written;
    }

    /**
     * Download one database file and hand back its bytes.
     *
     * **This holds the entire file in memory**, and the catalog spans seven
     * orders of magnitude: `bogon_asn_v1` is 264 bytes while the largest
     * published database is over 5 GiB, which PHP's `memory_limit` turns into a
     * fatal error rather than mere pressure. Reach for this at the small end,
     * where the bytes go straight into a parser; use `download` for anything you
     * have not checked against `metadata`'s `size`.
     *
     * @param string $format `csvgz` or `mmdb`.
     * @param ?string $build One build of the database, as `downloadUrl` takes it.
     * @throws InternetDataException
     */
    public function downloadBytes(string $id, string $format, ?string $build = null): string
    {
        $response = $this->fetchFile($id, $format, $build);
        $body = $response->getBody();
        $bytes = '';
        while (($chunk = self::readChunk($response, $body, strlen($bytes))) !== '') {
            $bytes .= $chunk;
        }
        self::assertWholeTransfer($response, strlen($bytes));
        return $bytes;
    }

    // A link a transfer can start from: `/dl/x`, `//host/x` and `x` are not. Read with parse_url,
    // since Guzzle's Uri gives an http URL with no host the host `localhost`.
    private static function isWholeUrl(#[\SensitiveParameter] string $link): bool
    {
        $parts = parse_url($link);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== '';
    }

    // Refused here with nothing sent: the generated enum raised a `ValueError` naming itself.
    private static function format(string $format): WireFormat
    {
        return WireFormat::tryFrom($format) ?? throw new InternetDataException(
            ErrorKind::BadRequest,
            'unknown database format: use ' . implode(' or ', array_column(WireFormat::cases(), 'value')),
        );
    }

    // Follows the 302 as a SECOND, unauthenticated request: the presigned URL
    // carries its own authorization, so forwarding the API key would hand a
    // credential to a host that has no business holding it.
    private function fetchFile(string $id, string $format, ?string $build): ResponseInterface
    {
        $url = $this->downloadUrl($id, $format, $build);
        try {
            return $this->transport->sendStreaming(
                new Request('GET', $url, $this->userAgent === null ? [] : ['User-Agent' => $this->userAgent]),
                'object storage refused the download link',
            );
        } catch (Throwable $e) {
            throw Errors::withoutLink($e);
        }
    }

    /** @param resource $handle */
    private static function drain(#[\SensitiveParameter] ResponseInterface $response, $handle): int
    {
        $body = $response->getBody();
        $written = 0;
        while (true) {
            $chunk = self::readChunk($response, $body, $written);
            if ($chunk === '') {
                break;
            }
            while ($chunk !== '') {
                // A failure writing is the caller's to read: a full disk and a
                // reset socket are different problems, and only one is ours.
                $n = fwrite($handle, $chunk);
                if ($n === false || $n === 0) {
                    throw new RuntimeException('could not write the database to the destination');
                }
                $written += $n;
                $chunk = substr($chunk, $n);
            }
        }
        self::assertWholeTransfer($response, $written);
        return $written;
    }

    // Guzzle from 8.2.1 raises a short body itself, as a plain RuntimeException
    // from read(), where earlier releases end it as an EOF for
    // assertWholeTransfer to catch. Either way it is the same retryable failure.
    private static function readChunk(
        #[\SensitiveParameter] ResponseInterface $response,
        #[\SensitiveParameter] StreamInterface $body,
        int $written,
    ): string {
        try {
            return $body->read(self::CHUNK_BYTES);
        } catch (RuntimeException) {
            // Without the cause: its trace holds the stream, and the stream the link.
            throw new InternetDataException(
                ErrorKind::Network,
                sprintf('the transfer ended after %d of %s bytes', $written, $response->getHeaderLine('Content-Length')),
                $response->getStatusCode(),
            );
        }
    }

    // A transfer that dies mid-body reaches PHP as a plain EOF, so a short read
    // is silent unless what arrived is checked against what was promised. Node's
    // fetch raises this for itself; here it has to be asserted.
    private static function assertWholeTransfer(
        #[\SensitiveParameter] ResponseInterface $response,
        int $written,
    ): void
    {
        $declared = $response->getHeaderLine('Content-Length');
        if ($declared !== '' && (int) $declared !== $written) {
            throw new InternetDataException(
                ErrorKind::Network,
                sprintf('the transfer ended after %d of %s bytes', $written, $declared),
                $response->getStatusCode(),
            );
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function model(ResponseInterface $response, string $class): object
    {
        return Transport::toModel(
            (string) $response->getBody(),
            $class,
            $response->getStatusCode(),
        );
    }
}
