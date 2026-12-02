<?php

namespace App\Repositories;

use App\Models\Research;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use App\Support\BrowserData;

class ResearchRepository
{
    /**
     * Base query with common eager loads.
     */
    public function queryWithRelations(): Builder
    {
        return Research::with([
            'program:id,name',
            'adviser:id,first_name,middle_name,last_name',
            'researchers:id,research_id,first_name,middle_name,last_name,user_id,email',
            'keywords:id,keyword_name',
        ]);
    }

    /**
     * Normalize browse filters from request.
     */
    public function normalizeFilters(Request $request): array
    {
        $years = collect((array) $request->input('years', []))
            ->map(fn($v) => (int) $v)
            ->filter()
            ->values()
            ->all();

        $programs = collect((array) $request->input('programs', []))
            ->map(fn($v) => (int) $v)
            ->filter()
            ->values()
            ->all();

        $advisers = collect((array) $request->input('advisers', []))
            ->map(fn($v) => (int) $v)
            ->filter()
            ->values()
            ->all();

        return [
            'search' => (string) $request->input('search', ''),
            'years' => $years,
            'programs' => $programs,
            'advisers' => $advisers,
            'archived' => $request->boolean('archived', false),
            'panelist' => $request->input('panelist'),
            'year' => $request->input('year'),
            'program' => $request->input('program'),
            'adviser' => $request->input('adviser'),
        ];
    }

    /**
     * Build year filter options from the actual research data range.
     *
     * This returns every year from the earliest completed year through the latest
     * completed year that exists in the researches table, with zero counts for
     * years that currently have no matching records.
     */
    public function yearOptions(bool $activeOnly = true): Collection
    {
        $query = Research::query()->whereNotNull('completed_year');

        if ($activeOnly) {
            $query->whereNull('archived_at');
        }

        $years = $query
            ->select('completed_year')
            ->distinct()
            ->pluck('completed_year')
            ->map(fn($year) => (int) $year)
            ->sort()
            ->values();

        if ($years->isEmpty()) {
            return collect();
        }

        $minYear = $years->first();
        $maxYear = $years->last();
        $yearCounts = $query
            ->clone()
            ->selectRaw('completed_year, COUNT(*) as count')
            ->groupBy('completed_year')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->completed_year => (int) $row->count]);

        return collect(range($minYear, $maxYear))
            ->map(fn ($year) => [
                'year' => $year,
                'count' => $yearCounts[$year] ?? 0,
            ]);
    }

    /**
     * Years facet for filters.
     */
    public function facetYears(): Collection
    {
        return $this->yearOptions(true);
    }

    /**
     * Apply filters to a query builder.
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['search'])) {
            $search = (string) $filters['search'];
            $searchTerm = strtolower($search);

            $query->where(function (Builder $searchQuery) use ($search, $searchTerm): void {
                $searchQuery->search($search)
                    ->orWhereHas('metadataValues', function (Builder $metadataQuery) use ($searchTerm): void {
                        $metadataQuery
                            ->whereRaw('LOWER(research_metadata_values.term) = ?', ['subject'])
                            ->whereRaw('LOWER(research_metadata_values.value) LIKE ?', ["%{$searchTerm}%"]);
                    });
            });
        }

        if (!empty($filters['years'])) {
            $query->whereIn('completed_year', array_map('intval', (array) $filters['years']));
        }

        if (!empty($filters['programs'])) {
            $query->whereIn('program_id', array_map('intval', (array) $filters['programs']));
        }

        if (!empty($filters['advisers'])) {
            $query->whereIn('research_adviser', array_map('intval', (array) $filters['advisers']));
        }

        if (!empty($filters['panelist'])) {
            $query->byPanelist($filters['panelist']);
        }

        if (!empty($filters['year'])) {
            $query->byYear($filters['year']);
        }

        if (!empty($filters['program'])) {
            $query->byProgram($filters['program']);
        }

        if (!empty($filters['adviser'])) {
            $query->byAdviser($filters['adviser']);
        }

        if (!empty($filters['status'])) {
            $query->byStatusFilter((string) $filters['status']);
        } elseif (array_key_exists('archived', $filters)) {
            $filters['archived'] ? $query->archived() : $query->active();
        }

        return $query;
    }

    /**
     * Paginate with filters applied.
     */
    public function paginateFiltered(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->queryWithRelations();
        $this->applyFilters($query, $filters);

        $researches = $query
            ->paginate($perPage)
            ->withQueryString();

        $researches->setCollection($researches->getCollection()->map(fn (Research $research) => BrowserData::publicResearch($research)));

        return $researches;
    }
}
