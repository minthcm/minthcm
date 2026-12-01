<?php

namespace MintHCM\Lib\Audit;

/**
 * Normalized paging/sorting parameters of the audit (change log) endpoint.
 * Anything outside the whitelist falls back to the defaults, so the values
 * are always safe to use in the query.
 */
class AuditQuery
{
    public const DEFAULT_PAGINATE_BY = 10;
    public const MAX_PAGINATE_BY = 100;
    public const DEFAULT_SORT_BY = 'date_created';
    public const DEFAULT_SORT_ORDER = 'desc';

    /** Public sort key => SQL column (alias `a` = audit table, `u` = users). */
    public const SORTABLE_COLUMNS = [
        'date_created' => 'a.date_created',
        'field_name' => 'a.field_name',
        'created_by' => 'u.user_name',
    ];

    public function __construct(
        public readonly int $page,
        public readonly int $paginateBy,
        public readonly string $sortBy,
        public readonly string $sortOrder
    ) {
    }

    /**
     * @param array<string, mixed> $params Raw query params (page is 1-based).
     */
    public static function fromParams(array $params, int $defaultPaginateBy = self::DEFAULT_PAGINATE_BY): self
    {
        $page = self::toPositiveInt($params['page'] ?? null) ?? 1;

        $paginateBy = self::toPositiveInt($params['paginate_by'] ?? null);
        if ($paginateBy === null) {
            $paginateBy = $defaultPaginateBy > 0 ? $defaultPaginateBy : self::DEFAULT_PAGINATE_BY;
        }
        $paginateBy = min($paginateBy, self::MAX_PAGINATE_BY);

        $sortBy = $params['sort_by'] ?? null;
        if (!is_string($sortBy) || !isset(self::SORTABLE_COLUMNS[$sortBy])) {
            $sortBy = self::DEFAULT_SORT_BY;
        }

        $sortOrder = is_string($params['sort_order'] ?? null) ? strtolower($params['sort_order']) : '';
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = self::DEFAULT_SORT_ORDER;
        }

        return new self($page, $paginateBy, $sortBy, $sortOrder);
    }

    public function getOffset(): int
    {
        return ($this->page - 1) * $this->paginateBy;
    }

    public function getSortColumn(): string
    {
        return self::SORTABLE_COLUMNS[$this->sortBy];
    }

    private static function toPositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $int = (int) $value;
            return $int > 0 ? $int : null;
        }
        return null;
    }
}
