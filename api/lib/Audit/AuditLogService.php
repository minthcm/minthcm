<?php

namespace MintHCM\Lib\Audit;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

/**
 * Reads change log entries from the `{table}_audit` table of a module.
 * All values are bound as parameters; the table name comes from the bean
 * and is additionally validated.
 */
class AuditLogService
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param array<int, string> $fieldNameOrder Field names in the order of their displayed labels; when given,
     *                                           sorting by `field_name` follows it instead of the technical name
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public function fetch(string $auditTable, string $parentId, AuditQuery $query, array $fieldNameOrder = []): array
    {
        if (preg_match('/^[a-z0-9_]+_audit$/i', $auditTable) !== 1) {
            throw new InvalidArgumentException('Invalid audit table name');
        }

        $connection = $this->entityManager->getConnection();

        $builder = $connection->createQueryBuilder()
            ->select('a.*', 'u.user_name AS created_by_name')
            ->from($auditTable, 'a')
            ->leftJoin('a', 'users', 'u', 'u.id = a.created_by')
            ->where('a.parent_id = :parent_id')
            ->setParameter('parent_id', $parentId);

        if ($query->sortBy === 'field_name' && $fieldNameOrder !== []) {
            $placeholders = [];
            foreach (array_values($fieldNameOrder) as $i => $name) {
                $placeholders[] = ':field_' . $i;
                $builder->setParameter('field_' . $i, $name);
            }
            // FIELD() = position in the label order; names missing from it (0) come first.
            $builder->orderBy('FIELD(a.field_name, ' . implode(', ', $placeholders) . ')', $query->sortOrder);
        } else {
            $builder->orderBy($query->getSortColumn(), $query->sortOrder);
        }

        $rows = $builder
            ->addOrderBy('a.id', $query->sortOrder)
            ->setFirstResult($query->getOffset())
            ->setMaxResults($query->paginateBy)
            ->executeQuery()
            ->fetchAllAssociative();

        $total = (int) $connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from($auditTable, 'a')
            ->where('a.parent_id = :parent_id')
            ->setParameter('parent_id', $parentId)
            ->executeQuery()
            ->fetchOne();

        return ['rows' => $rows, 'total' => $total];
    }
}
