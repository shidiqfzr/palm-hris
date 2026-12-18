<?php

namespace App\Models\Traits;

use App\Support\SearchTerms;
use Illuminate\Database\Eloquent\Builder;

trait Searchable
{
    /**
     * Scope a query to search across specified columns with SQL LIKE character escaping.
     */
    public function scopeSearch(Builder $query, ?string $term, array $customColumns = []): Builder
    {
        $tokens = SearchTerms::tokens($term);

        if ($tokens === []) {
            return $query;
        }

        $columns = ! empty($customColumns) ? $customColumns : ($this->searchable ?? []);

        if (empty($columns)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($columns, $tokens) {
            foreach ($columns as $column) {
                $q->orWhere(function (Builder $colQuery) use ($column, $tokens) {
                    foreach ($tokens as $token) {
                        // Escape SQL LIKE wildcard special characters to prevent LIKE injection
                        $escapedToken = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $token);
                        $colQuery->where($column, 'like', '%'.$escapedToken.'%');
                    }
                });
            }
        });
    }
}
