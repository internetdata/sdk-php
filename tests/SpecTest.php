<?php

declare(strict_types=1);

namespace InternetData\Tests;

use InternetData\OauthApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The lists kept by hand, held to the pinned spec, so a schema or a required member a re-pin adds
 * fails here rather than reaching only `raw`.
 */
final class SpecTest extends TestCase
{
    /** Schemas with no class of their own: the batch's envelope is unwrapped, and an entry's error is thrown. */
    private const NO_CLASS = ['BatchLookupError', 'BatchLookupResponse'];

    /** OAuth's answers are read by `OauthApi` against a table of their members, not by a generated model. */
    private const OAUTH_TABLES = [
        'ClientRegistration' => 'CLIENT_REGISTRATION',
        'DeviceAuthorization' => 'DEVICE_AUTHORIZATION',
        'OauthMetadata' => 'METADATA',
        'TokenResponse' => 'TOKEN_RESPONSE',
    ];

    public function testEveryObjectAnAnswerReachesHasARowInWireModels(): void
    {
        $spec = self::spec();
        // The pin still describes older clients. The generator omits only these retired fields.
        foreach ([
            'LookupResponse' => 'hosted_domains',
            'AsnLookupResponse' => 'hosted_domains',
            'DomainLookupResponse' => 'cohosted_domains',
        ] as $model => $alias) {
            $wire = 'InternetData\\Internal\\Model\\' . $model;
            foreach ([$alias, 'cap_reached'] as $member) {
                self::assertArrayNotHasKey($member, $wire::openAPITypes(), $model);
                $schema = $spec['components']['schemas'][$model];
                if (isset($schema['properties'][$member])) {
                    self::assertTrue($schema['properties'][$member]['deprecated']);
                    self::assertNotContains($member, $schema['required'] ?? []);
                    unset($spec['components']['schemas'][$model]['properties'][$member]);
                }
            }
        }
        $rows = array_map(
            static fn (array $row): string => substr($row[0], (int) strrpos($row[0], '\\') + 1),
            array_values(iterator_to_array(ClientTest::wireModels())),
        );

        $reached = self::reached($spec, ['Database v2', 'Lookup', 'Entitlement']);

        self::assertContains('LookupResponse', $reached, 'the walk found no answer at all');
        self::assertSame([], array_values(array_diff($reached, $rows, self::NO_CLASS)), 'add it to wireModels()');
    }

    public function testEveryOauthAnswerCarriesTheMembersTheSpecRequires(): void
    {
        $spec = self::spec();
        $reached = self::reached($spec, ['Authorization']);
        sort($reached);
        self::assertSame(array_keys(self::OAUTH_TABLES), $reached, 'an answer with no table');

        foreach (self::OAUTH_TABLES as $name => $constant) {
            $schema = $spec['components']['schemas'][$name];
            /** @var array<string, array{string, bool}> $table */
            $table = (new \ReflectionClassConstant(OauthApi::class, $constant))->getValue();

            $members = array_keys($schema['properties']);
            $read = array_keys($table);
            sort($members);
            sort($read);
            self::assertSame($members, $read, "{$name}: {$constant} reads other members");
            $required = $schema['required'] ?? [];
            $held = array_keys(array_filter($table, static fn (array $rule): bool => $rule[1]));
            sort($required);
            sort($held);
            self::assertSame($required, $held, "{$name}: {$constant} requires other members");
        }
    }

    /** @return array<string, mixed> */
    private static function spec(): array
    {
        return Yaml::parseFile(__DIR__ . '/../spec/openapi.yaml');
    }

    /**
     * Every schema with members that a 2xx answer of an operation under `$tags` reaches.
     *
     * @param array<string, mixed> $spec
     * @param list<string> $tags
     * @return list<string>
     */
    private static function reached(array $spec, array $tags): array
    {
        $seen = [];
        $walk = static function (mixed $node) use (&$walk, &$seen, $spec): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if ($key !== '$ref') {
                    $walk($value);
                    continue;
                }
                [, , $kind, $name] = explode('/', (string) $value);
                if (!isset($seen["{$kind}/{$name}"])) {
                    $seen["{$kind}/{$name}"] = true;
                    $walk($spec['components'][$kind][$name]);
                }
            }
        };
        foreach ($spec['paths'] as $item) {
            foreach ($item as $operation) {
                if (!is_array($operation) || array_intersect($operation['tags'] ?? [], $tags) === []) {
                    continue;
                }
                foreach ($operation['responses'] as $status => $response) {
                    if (str_starts_with((string) $status, '2')) {
                        $walk($response);
                    }
                }
            }
        }
        $names = [];
        foreach (array_keys($seen) as $at) {
            [$kind, $name] = explode('/', $at);
            if ($kind === 'schemas' && isset($spec['components']['schemas'][$name]['properties'])) {
                $names[] = $name;
            }
        }
        return $names;
    }
}
