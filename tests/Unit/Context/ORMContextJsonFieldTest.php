<?php

declare(strict_types=1);

namespace BehatOrmContext\Tests\Unit\Context;

use Behat\Gherkin\Node\PyStringNode;
use BehatOrmContext\Context\ORMContext;
use BehatOrmContext\Tests\Fixtures\JsonDocument;
use BehatOrmContext\Tests\Fixtures\Role;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ORMContextJsonFieldTest extends TestCase
{
    /**
     * @dataProvider matchingJsonProvider
     */
    public function testSeesEntityWithStoredJson(mixed $stored, string $expected): void
    {
        $this->createContext($stored)->andISeeEntityInRepositoryWithProperties(
            JsonDocument::class,
            new PyStringNode([sprintf('{"id": 1, "meta": %s}', $expected)], 1),
        );

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function matchingJsonProvider(): iterable
    {
        yield 'empty array' => [[], '[]'];
        yield 'null column' => [null, 'null'];
        yield 'empty string' => ['', '""'];
        yield 'invalid JSON string' => ['not json{', '"not json{"'];
        yield 'true' => [true, 'true'];
        yield 'false' => [false, 'false'];
        yield 'integer' => [42, '42'];
        yield 'nested string' => [['key' => 'true'], '{"key": "true"}'];
        yield 'plain object' => [['type' => 'premium'], '{"type": "premium"}'];
        yield 'url' => [['link' => 'https://example.com/a'], '{"link": "https://example.com/a"}'];
        yield 'accent' => [['name' => 'José'], '{"name": "José"}'];
        yield 'zero fraction' => [['price' => 10.0], '{"price": 10.0}'];
        yield 'nested key order' => [['b' => 1, 'a' => ['d' => 1, 'c' => 2]], '{"a": {"c": 2, "d": 1}, "b": 1}'];
        yield 'json passed as text' => [['type' => 'premium'], '"{\"type\": \"premium\"}"'];
    }

    /**
     * @dataProvider differentJsonProvider
     */
    public function testDoesNotSeeEntityWithDifferentJson(mixed $stored, string $expected): void
    {
        $context = $this->createContext($stored);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Real count is 0, not 1');

        $context->andISeeEntityInRepositoryWithProperties(
            JsonDocument::class,
            new PyStringNode([sprintf('{"id": 1, "meta": %s}', $expected)], 1),
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function differentJsonProvider(): iterable
    {
        yield 'other value' => [['type' => 'premium'], '{"type": "basic"}'];
        yield 'other type' => [['count' => 1], '{"count": "1"}'];
        yield 'subset of the keys' => [['a' => 1, 'b' => 2], '{"a": 1}'];
        yield 'list order' => [['a', 'b'], '["b", "a"]'];
        yield 'null column' => [null, '{"a": 1}'];
    }

    public function testFiltersByIdBeforeCountingJsonMatches(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Real count is 0, not 1');

        $this->createContext([], [1])->andISeeEntityInRepositoryWithProperties(
            JsonDocument::class,
            new PyStringNode(['{"id": 1, "meta": [1]}'], 1),
        );
    }

    public function testCountsAllMatchingRowsWithoutAnIdFilter(): void
    {
        $context = $this->createContext(['a' => 1], ['a' => 2], ['a' => 1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Real count is 2, not 1');

        $context->andISeeEntityInRepositoryWithProperties(
            JsonDocument::class,
            new PyStringNode(['{"meta": {"a": 1}}'], 1),
        );
    }

    public function testSeesEntityWithBackedEnumJsonColumn(): void
    {
        $context = $this->createContextWithEntities(new JsonDocument(1, null, [Role::Admin, Role::User]));

        $context->andISeeEntityInRepositoryWithProperties(
            JsonDocument::class,
            new PyStringNode(['{"id": 1, "roles": ["admin", "user"]}'], 1),
        );

        $this->addToAssertionCount(1);
    }

    private function createContext(mixed ...$documents): ORMContext
    {
        $entities = [];
        foreach ($documents as $index => $stored) {
            $entities[] = new JsonDocument($index + 1, $stored);
        }

        return $this->createContextWithEntities(...$entities);
    }

    private function createContextWithEntities(JsonDocument ...$entities): ORMContext
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Requires pdo_sqlite.');
        }

        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([dirname(__DIR__, 2) . '/Fixtures']));
        $config->setProxyDir(sys_get_temp_dir());
        $config->setProxyNamespace('BehatOrmContext\Tests\Proxies');
        if (PHP_VERSION_ID >= 80400 && method_exists($config, 'enableNativeLazyObjects')) {
            $config->enableNativeLazyObjects(true);
        }

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $manager = new EntityManager($connection, $config);
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(JsonDocument::class)]);
        foreach ($entities as $entity) {
            $manager->persist($entity);
        }
        $manager->flush();
        $manager->clear();

        return new ORMContext($manager);
    }
}
