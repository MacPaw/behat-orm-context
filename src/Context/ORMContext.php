<?php

declare(strict_types=1);

namespace BehatOrmContext\Context;

use BackedEnum;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use RuntimeException;

final class ORMContext implements Context
{
    private EntityManagerInterface $manager;

    public function __construct(EntityManagerInterface $manager)
    {
        $this->manager = $manager;
    }

    /**
     * @And I see :count entities :entityClass
     *
     * @param class-string $entityClass
     */
    public function andISeeInRepository(int $count, string $entityClass): void
    {
        $this->seeInRepository($count, $entityClass);
    }

    /**
     * @Then I see :count entities :entityClass
     *
     * @param class-string $entityClass
     */
    public function thenISeeInRepository(int $count, string $entityClass): void
    {
        $this->seeInRepository($count, $entityClass);
    }

    /**
     * @And I see entity :entity with id :id
     *
     * @param class-string $entityClass
     */
    public function andISeeEntityInRepositoryWithId(string $entityClass, string $id): void
    {
        $this->seeInRepository(1, $entityClass, ['id' => $id]);
    }

    /**
     * @Then I see entity :entity with id :id
     *
     * @param class-string $entityClass
     */
    public function thenISeeEntityInRepositoryWithId(string $entityClass, string $id): void
    {
        $this->seeInRepository(1, $entityClass, ['id' => $id]);
    }

    /**
     * @Then I see entity :entity with properties:
     * @And I see entity :entity with properties:
     *
     * @param class-string $entityClass
     */
    public function andISeeEntityInRepositoryWithProperties(string $entityClass, PyStringNode $string): void
    {
        $expectedProperties = json_decode(trim($string->getRaw()), true, 512, JSON_THROW_ON_ERROR);
        $this->seeInRepository(1, $entityClass, $expectedProperties);
    }

    /**
     * @param class-string $entityClass
     * @param array<string, mixed> $params
     *
     * @throws NonUniqueResultException
     * @throws NoResultException
     */
    private function seeInRepository(int $count, string $entityClass, ?array $params = null): void
    {
        $query = $this->manager->createQueryBuilder()
            ->from($entityClass, 'e')
            ->select('count(e)');

        $expectedJson = [];
        if (null !== $params) {
            $metadata = $this->manager->getClassMetadata($entityClass);
            $paramIndex = 0;

            foreach ($params as $columnName => $columnValue) {
                $isEmbeddedPath = str_contains($columnName, '.');
                $paramName = $isEmbeddedPath ? 'p' . $paramIndex++ : $columnName;

                if ($columnValue === null) {
                    $query->andWhere(sprintf('e.%s IS NULL', $columnName));
                } elseif (!$isEmbeddedPath && $this->isJsonField($metadata, $columnName)) {
                    // Databases store and print JSON differently, so it is compared decoded, in PHP
                    $expectedJson[$columnName] = $this->normalizeJsonValue($columnValue);
                } else {
                    $query->andWhere(sprintf('e.%s = :%s', $columnName, $paramName))
                        ->setParameter($paramName, $columnValue);
                }
            }
        }

        $realCount = $expectedJson === []
            ? $query->getQuery()->getSingleScalarResult()
            : $this->countRowsWithJson($query, $expectedJson);

        if ($count !== $realCount) {
            throw new RuntimeException(
                sprintf('Real count is %d, not %d', $realCount, $count),
            );
        }
    }

    /**
     * Check if a field is mapped as JSON type
     *
     * @param ClassMetadata<object> $metadata
     */
    private function isJsonField(ClassMetadata $metadata, string $fieldName): bool
    {
        if (!$metadata->hasField($fieldName)) {
            return false;
        }

        $fieldType = $this->getFieldMappingType($metadata->getFieldMapping($fieldName));

        return \in_array($fieldType, ['json', 'json_array'], true);
    }

    /**
     * ORM 2: array mapping; ORM 3: FieldMapping object.
     */
    private function getFieldMappingType(mixed $fieldMapping): string
    {
        if (\is_array($fieldMapping)) {
            return (string) ($fieldMapping['type'] ?? '');
        }

        if (
            \is_object($fieldMapping)
            && \class_exists(\Doctrine\ORM\Mapping\FieldMapping::class)
            && $fieldMapping instanceof \Doctrine\ORM\Mapping\FieldMapping
        ) {
            return self::normalizeFieldMappingTypeValue($fieldMapping->type);
        }

        throw new RuntimeException('Unsupported field mapping structure.');
    }

    private static function normalizeFieldMappingTypeValue(mixed $type): string
    {
        if (\is_string($type)) {
            return $type;
        }

        if (\is_scalar($type)) {
            return (string) $type;
        }

        throw new RuntimeException('Field mapping type must be scalar or string.');
    }

    /**
     * @param array<string, mixed> $expectedJson
     */
    private function countRowsWithJson(QueryBuilder $query, array $expectedJson): int
    {
        $query->select(...array_map(static fn (string $field): string => 'e.' . $field, array_keys($expectedJson)));

        $count = 0;
        foreach ($query->getQuery()->getArrayResult() as $row) {
            foreach ($expectedJson as $field => $expected) {
                if ($this->normalizeJsonValue($row[$field], false) !== $expected) {
                    continue 2;
                }
            }
            $count++;
        }

        return $count;
    }

    private function normalizeJsonValue(mixed $value, bool $decodeStrings = true): mixed
    {
        if ($decodeStrings && is_string($value)) {
            $value = json_decode($value, true) ?? $value;
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            $value = array_map(fn (mixed $item): mixed => $this->normalizeJsonValue($item, false), $value);
            if (!array_is_list($value)) {
                ksort($value);
            }
        }

        return $value;
    }
}
