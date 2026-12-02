<?php

namespace App\Services;

use App\Models\Research;
use App\Models\ResearchAccessLog;
use App\Support\DublinCoreTerms;
use App\Repositories\ResearchRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ResearchService
{
    public function __construct(
        protected ResearchRepository $researchRepository,
    ) {}
    /**
     * Handle file uploads.
     */
    public function uploadFiles(Research $research, ?UploadedFile $manuscript): void
    {
        $this->syncFiles($research, $manuscript, false);
    }

    public function syncFiles(
        Research $research,
        ?UploadedFile $manuscript,
        bool $clearManuscript = false,
    ): void
    {
        $dirty = false;

        if ($manuscript) {
            if ($research->research_manuscript) {
                Storage::disk('private')->delete($research->research_manuscript);
                Storage::disk('public')->delete($research->research_manuscript);
            }
            $manuscriptPath = $manuscript->store('research/manuscripts', 'private');
            $research->research_manuscript = $manuscriptPath;
            $dirty = true;
        } elseif ($clearManuscript && $research->research_manuscript) {
            Storage::disk('private')->delete($research->research_manuscript);
            Storage::disk('public')->delete($research->research_manuscript);
            $research->research_manuscript = null;
            $dirty = true;
        }

        if ($dirty) {
            $research->save();
        }
    }

    public function attachKeywords($research, array $keywordIds): void
    {
        $oldKeywords = $research->keywords()->pluck('keywords.id')->toArray();
        $research->keywords()->sync($keywordIds);
        $newKeywords = $research->keywords()->pluck('keywords.id')->toArray();
        $added = array_diff($newKeywords, $oldKeywords);
        $removed = array_diff($oldKeywords, $newKeywords);
        if (!empty($added) || !empty($removed)) {
            $research->logAudit('synced', null, [
                'relation' => 'keywords',
                'added' => $added,
                'removed' => $removed
            ]);
        }
    }

    public function attachPanelists($research, array $facultyIds): void
    {
        $oldPanelists = $research->panelists()->pluck('faculty.id')->toArray();
        $research->panelists()->sync($facultyIds);
        $newPanelists = $research->panelists()->pluck('faculty.id')->toArray();
        $added = array_diff($newPanelists, $oldPanelists);
        $removed = array_diff($oldPanelists, $newPanelists);
        if (!empty($added) || !empty($removed)) {
            $research->logAudit('synced', null, [
                'relation' => 'panelists',
                'added' => $added,
                'removed' => $removed
            ]);
        }
    }

    // --- Moved controller logic below ---
    public function archive(Research $research, $user, string $reason): void
    {
        $research->archive($user, $reason);
    }

    public function restore(Research $research): void
    {
        $research->restore();
    }

    public function downloadPdf(Research $research): ?BinaryFileResponse
    {
        if (!$research->research_manuscript || !Storage::disk('private')->exists($research->research_manuscript)) {
            return null;
        }
        return response()->download(
            Storage::disk('private')->path($research->research_manuscript),
            $this->downloadFilename($research, 'Manuscript', $research->research_manuscript)
        );
    }

    /**
     * Build a sensible, filesystem-safe download filename from the research
     * title, e.g. "My_Research_Title_Manuscript.pdf". Keeps the stored
     * file's real extension so legacy non-PDF uploads don't get mislabeled.
     */
    protected function downloadFilename(Research $research, string $suffix, string $storedPath): string
    {
        $slug = preg_replace('/[^A-Za-z0-9]+/', '_', trim($research->research_title));
        $slug = trim($slug, '_') ?: 'Research';
        $extension = pathinfo($storedPath, PATHINFO_EXTENSION) ?: 'pdf';

        return "{$slug}_{$suffix}.{$extension}";
    }

    public function browse(array $filters, int $perPage = 12)
    {
        $allowed = [12, 24, 48, 96];
        if (!in_array($perPage, $allowed, true)) {
            $perPage = 12;
        }
        return $this->researchRepository->paginateFiltered($filters, $perPage);
    }

    public function details(Research $research): array
    {
        $research->load([
            'program:id,name,code',
            'adviser:id,first_name,middle_name,last_name',
            'researchers:id,research_id,first_name,middle_name,last_name,is_lead_author',
            'metadataValues:id,research_id,term,value,scheme,sort_order',
            'panelists:id,first_name,middle_name,last_name',
            'keywords:id,keyword_name',
            'agendas:id,name',
            'sdgs:id,name',
            'srigs:id,name',
        ]);

        return [
            'id' => $research->id,
            'status' => $research->status?->value ?? $research->status,
            'research_title' => $research->research_title,
            'program' => [
                'id' => $research->program?->id,
                'name' => $research->program?->name,
                'code' => $research->program?->code ?? null,
            ],
            'completed_month' => $research->completed_month,
            'completed_year' => $research->completed_year,
            'research_abstract' => $research->research_abstract,
            'hardbound_location' => $research->hardbound_location,
            'available_in_main_library' => (bool) $research->available_in_main_library,
            'available_in_cic_library' => (bool) $research->available_in_cic_library,
            'has_manuscript' => (bool) $research->research_manuscript,
            'manuscript_unavailable' => (bool) $research->manuscript_unavailable_legacy_at,
            'panelists_unavailable' => (bool) $research->panelists_unavailable_legacy_at,
            'adviser' => [
                'id' => $research->adviser?->id,
                'name' => $research->adviser?->full_name ?? null,
            ],
            'researchers' => $research->researchers
                ->map(function ($r) {
                    $name = collect([$r->first_name, $r->middle_name, $r->last_name])
                        ->filter()
                        ->join(' ');
                    return [
                        'id' => $r->id,
                        'name' => $name,
                        'is_lead_author' => (bool) $r->is_lead_author,
                    ];
                })
                ->values(),
            'metadata_values' => $research->metadataValues
                ->reject(fn ($metadata) => in_array($metadata->term, DublinCoreTerms::derived(), true))
                ->map(fn ($metadata) => [
                    'term' => $metadata->term,
                    'value' => $metadata->value,
                    'scheme' => $metadata->scheme,
                    'sort_order' => $metadata->sort_order,
                ])->values(),
            'panelists' => $research->panelists->map(fn($p) => [
                'id' => $p->id,
                'name' => collect([$p->first_name, $p->middle_name, $p->last_name])
                    ->filter()
                    ->join(' '),
            ])->values(),
            'keywords' => $research->keywords->map(fn($k) => [
                'id' => $k->id,
                'keyword_name' => $k->keyword_name,
            ])->values(),
            'agendas' => $research->agendas->map(fn($agenda) => [
                'id' => $agenda->id,
                'name' => $agenda->name,
            ])->values(),
            'sdgs' => $research->sdgs->map(fn($sdg) => [
                'id' => $sdg->id,
                'name' => $sdg->name,
            ])->values(),
            'srigs' => $research->srigs->map(fn($srig) => [
                'id' => $srig->id,
                'name' => $srig->name,
            ])->values(),
        ];
    }

    public function logAccess(Research $research, int $userId): void
    {
        try {
            $recentExists = ResearchAccessLog::where('research_id', $research->id)
                ->where('user_id', $userId)
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();
            if (!$recentExists) {
                ResearchAccessLog::create([
                    'research_id' => $research->id,
                    'user_id' => $userId,
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Unable to record authenticated research access.', [
                'research_id' => $research->id,
                'exception' => $exception,
            ]);
        }
    }
}
