<?php
namespace App\Http\Controllers;


use App\Enums\ResearchStatus;
use App\Models\Research;
use App\Models\Researcher;
use App\Models\ResearchEntryLog;
use App\Models\Program;
use App\Models\Faculty;
use App\Models\Keyword;
use App\Models\Agenda;
use App\Models\Sdg;
use App\Models\Srig;
use App\Models\User;
use App\Http\Actions\Research\ArchiveResearchAction;
use App\Http\Actions\Research\ChangeResearchStatusAction;
use App\Http\Actions\Research\HardDeleteResearchAction;
use App\Http\Actions\Research\PostResearchAction;
use App\Http\Actions\Research\RequestAdviserMetadataAction;
use App\Http\Actions\Research\RestoreResearchAction;
use App\Repositories\ResearchRepository;
use App\Services\ResearchMailService;
use App\Services\ResearchService;
use App\Http\Requests\HardDeleteResearchRequest;
use App\Http\Requests\StoreResearchRequest;
use App\Http\Requests\TransitionResearchStatusRequest;
use App\Http\Requests\UpdateResearchRequest;
use App\Services\ResearchSaveDecisionService;
use App\Services\ResearchAuditSnapshotService;
use App\Services\PostingReadinessService;
use App\Services\ResearchMetadataService;
use App\Observers\ResearchObserver;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;
use App\Support\BrowserData;


class ResearchController extends Controller
{
    public function __construct(
        protected ArchiveResearchAction $archiveAction,
        protected RestoreResearchAction $restoreAction,
        protected RequestAdviserMetadataAction $requestAdviserMetadataAction,
        protected PostResearchAction $postAction,
        protected ChangeResearchStatusAction $changeStatusAction,
        protected HardDeleteResearchAction $hardDeleteAction,
        protected ResearchRepository $researchRepository,
        protected ResearchService $researchService,
        protected ResearchMailService $mailService,
        protected ResearchSaveDecisionService $saveDecisionService,
        protected ResearchAuditSnapshotService $researchAuditSnapshots,
        protected PostingReadinessService $postingReadinessService,
        protected ResearchMetadataService $metadataService,
    ) {
        // `edit` needs a status-aware redirect for posted entries.  Keep the
        // normal resource authorization for every mutating action, but handle
        // edit explicitly in edit() so a linked viewer is sent to the detail
        // page rather than rejected before the controller runs.
        $this->authorizeResource(Research::class, 'research', ['except' => ['edit']]);
    }
    
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $query = $this->researchRepository->queryWithRelations();
        $filters = $request->only([
            'search', 'program', 'adviser', 'panelist', 'year', 'archived',
            'years', 'programs', 'advisers',
        ]);

        $this->researchRepository->applyFilters($query, $filters);

        $researches = $query->paginate(15)->withQueryString();


        return Inertia::render('research/index', [
            'researches' => $researches,
            'programs' => Program::select('id', 'name')->get(),
            'advisers' => Faculty::select('id', 'first_name', 'middle_name', 'last_name')->get(),
            'filters' => $request->only(['search', 'program', 'adviser', 'panelist', 'year', 'archived'])
        ]);
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('research/create', [
            'programs' => Program::select('id', 'name', 'code')->orderBy('name')->get(),
            'advisers' => Faculty::select('id', 'first_name', 'middle_name', 'last_name')->get(),
            'workflow' => [
                'status' => 'draft',
                'postingReadiness' => [
                    'ready' => false,
                    'missing' => ['research_title', 'program_id'],
                ],
            ],
        ]);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function checkTitle(Request $request): JsonResponse
    {
        $title = trim((string) $request->query('title', ''));
        $exceptResearchId = $request->integer('except');

        if ($title === '') {
            return response()->json(['unique' => true]);
        }

        $query = Research::query()
            ->where('research_title', $title)
            ->where('status', '!=', \App\Enums\ResearchStatus::ARCHIVED->value);

        if ($exceptResearchId > 0) {
            $query->whereKeyNot($exceptResearchId);
        }

        $exists = $query->exists();

        return response()->json(['unique' => ! $exists]);
    }

    public function store(StoreResearchRequest $request): RedirectResponse
    {
        $data = $request->safe()->except([
            'research_manuscript', 'keywords', 'researchers', 'panelists', 'agendas', 'sdgs', 'srigs', 'metadata', 'hardbound_location',
            'available_in_main_library', 'available_in_cic_library',
        ]);

        $user = Auth::user();
        $workflowAction = (string) $request->input('workflow_action', 'draft');

        if ($workflowAction === 'post') {
            $this->authorize('post', new Research(['status' => ResearchStatus::DRAFT]));
        }

        // Ensure uploaded_by is set to the authenticated user
        $data['uploaded_by'] = $user->id;

        foreach ([
            'research_adviser',
            'completed_month',
            'completed_year',
            'research_abstract',
        ] as $field) {
            $data[$field] = $data[$field] ?? null;
        }

        // Staff and Faculty share this endpoint, but their adviser rules are
        // deliberately different.  Use the active role, not merely a role
        // assigned to the account: a multi-role user acting as Staff must be
        // able to upload on behalf of the faculty selected in the form.
        $explicitAdviserId = $request->input('research_adviser');

        if ($user->isActingAs('Faculty') && $user->faculty) {
            // Faculty uploader is always the adviser for this workflow.
            $data['research_adviser'] = $user->faculty->id;
        } elseif ($user->isActingAs('MCIIS Staff') || $user->isMCIISStaff()) {
            // Staff upload records on behalf of any faculty, so preserve the
            // Adviser selected and submitted from the Staff upload form.
            $data['research_adviser'] = $explicitAdviserId ?: null;
        } elseif ($user->isLibrarian()) {
            $data['research_adviser'] = $explicitAdviserId ?: null;
        } elseif (!empty($explicitAdviserId)) {
            $data['research_adviser'] = $explicitAdviserId;
        } else {
            // Only staff and faculty can create research
            abort(403, 'Unauthorized');
        }

        if ($user->isLibrarian()) {
            $data['hardbound_location'] = filled($request->validated('hardbound_location'))
                ? trim((string) $request->validated('hardbound_location'))
                : null;
            $data['available_in_main_library'] = $request->boolean('available_in_main_library');
            $data['available_in_cic_library'] = $request->boolean('available_in_cic_library');
        }

        DB::beginTransaction();

        try {
            $research = Research::create($data);

            // Record an explicit manuscript-unavailable declaration separately
            // from an empty file field; faculty and librarians may make it too.
            $unavailableAttributes = [];
            if ($request->boolean('manuscript_unavailable')) {
                $unavailableAttributes['manuscript_unavailable_legacy_at'] = now();
                $unavailableAttributes['manuscript_unavailable_legacy_by'] = $user->id;
            }
            if (($user->isMCIISStaff() || $user->isAdministrator()) && $request->boolean('panelists_unavailable')) {
                $unavailableAttributes['panelists_unavailable_legacy_at'] = now();
                $unavailableAttributes['panelists_unavailable_legacy_by'] = $user->id;
            }
            foreach (['panelists', 'manuscript'] as $field) {
                $input = "{$field}_unavailable";
                if ($request->has($input) && ! $request->boolean($input)) {
                    $unavailableAttributes["{$field}_unavailable_legacy_at"] = null;
                    $unavailableAttributes["{$field}_unavailable_legacy_by"] = null;
                }
            }
            if ($unavailableAttributes !== []) {
                ResearchObserver::withoutAuditLogging(function () use ($research, $unavailableAttributes): void {
                    $research->forceFill($unavailableAttributes)->save();
                });
            }

            if ($request->hasFile('research_manuscript')) {
                ResearchObserver::withoutAuditLogging(function () use ($research, $request): void {
                    $this->researchService->uploadFiles(
                        $research,
                        $request->file('research_manuscript')
                    );
                });
            }

            if ($request->has('keywords')) {
                $keywordIds = collect($request->input('keywords', []))
                    ->map(fn ($name) => trim((string) $name))
                    ->filter()
                    ->map(fn ($name) => Keyword::firstOrCreate(['keyword_name' => $name])->id)
                    ->unique()
                    ->values()
                    ->all();
                $research->keywords()->sync($keywordIds);
            }

            if ($request->has('panelists')) {
                $research->panelists()->sync($request->input('panelists', []));
            }

            if ($request->has('researchers')) {
                $researchers = $request->input('researchers', []);
                $this->syncResearchers($research, $researchers);
            }

            if ($request->has('agendas')) {
                $research->agendas()->sync($request->input('agendas', []));
            }

            if ($request->has('sdgs')) {
                $research->sdgs()->sync($request->input('sdgs', []));
            }

            if ($request->has('srigs')) {
                $research->srigs()->sync($request->input('srigs', []));
            }

            if ($request->has('alignment_entries')) {
                $research->alignmentEntries()->sync(
                    collect($request->input('alignment_entries', []))
                        ->flatten()
                        ->filter(fn ($id) => is_numeric($id))
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values()
                        ->all()
                );
            }

            if ($user->isLibrarian()) {
                $this->metadataService->replaceValues(
                    $research,
                    $request->validated('metadata', []),
                    $user->id
                );
            }

            if ($workflowAction === 'post') {
                $this->authorize('post', $research);
                $this->postAction->execute($research, $user);
                DB::commit();

                return redirect()->back()
                    ->with('success', 'Research posted successfully.')
                    ->with('new_research_id', $research->id)
                    ->with('new_research_title', $research->research_title);
            }

            DB::commit();

            return redirect()->back()
                ->with('success', 'Research created successfully.')
                ->with('new_research_id', $research->id)
                ->with('new_research_title', $research->research_title);
        } catch (InvalidArgumentException $exception) {
            DB::rollBack();

            if ($workflowAction === 'post') {
                return redirect()->back()->withErrors([
                    'post' => $exception->getMessage(),
                ])->withInput();
            }

            throw $exception;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }


    /**
     * Display the specified resource.
     */
    public function show(Research $research): Response
    {
        $research->load([
            'program:id,name',
            'adviser:id,first_name,middle_name,last_name',
            'researchers:id,research_id,first_name,middle_name,last_name',
            'keywords:id,keyword_name',
            'panelists:id,first_name,middle_name,last_name',
            'agendas:id,name',
            'sdgs:id,name',
            'srigs:id,name',
            'uploadedBy:id,first_name,last_name,email',
            'researchEntryLogsTargeting.modifiedBy:id,first_name,last_name,email',
        ]);

        $user = Auth::user();
        if ($user?->hasAnyRole(['Faculty', 'MCIIS Staff', 'Librarian'])) {
            $research->makeVisible('research_manuscript_url');
        }
        $missing = $this->postingReadinessService->missingRequirements($research);

        return Inertia::render('research/show', [
            'research' => $research,
            'displayStatusLabel' => $research->status?->label() ?? $research->status,
            'capabilities' => $this->researchCapabilities($research, $user),
            'workflow' => $this->researchWorkflow($research),
            'postingReadiness' => [
                'ready' => empty($missing),
                'missing' => array_values($missing),
            ],
            'latestNotes' => $research->researchEntryLogsTargeting()
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
                ->map(fn ($log) => $log->metadata['note'] ?? null)
                ->filter()
                ->values(),
        ]);
    }

    /**
     * Display the Manage Research page for MCIIS Staff (and Admin).
     */
    public function manage(Request $request): Response
    {
        $this->authorize('manage', Research::class);

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', ''));
        $validStatuses = array_keys(config('research.statuses', []));

        if ($status === 'all' || ! in_array($status, $validStatuses, true)) {
            $status = '';
        }

        $parseIds = static function ($values, int $legacyValue): array {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', is_array($values) ? $values : []),
                static fn (int $id): bool => $id > 0,
            )));

            if ($ids === [] && $legacyValue > 0) {
                $ids[] = $legacyValue;
            }

            return $ids;
        };
        $programIds = $parseIds($request->input('programs'), $request->integer('program'));
        $adviserIds = $parseIds($request->input('advisers'), $request->integer('adviser'));
        $years = $parseIds($request->input('years'), $request->integer('year'));
        $query = Research::query()
            ->select(['id', 'research_title', 'program_id', 'research_adviser', 'completed_year', 'status'])
            ->with([
                'program:id,name,code',
                'adviser:id,first_name,middle_name,last_name',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('research_title', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhereHas('program', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        if ($programIds !== []) {
            $query->whereIn('program_id', $programIds);
        }

        if ($adviserIds !== []) {
            $query->whereIn('research_adviser', $adviserIds);
        }

        if ($years !== []) {
            $query->whereIn('completed_year', $years);
        }

        if ($status !== '') {
            $query->where('status', $status);
        } else {
            // Archived records remain available to staff through the explicit
            // status filter, but never appear in the default management list.
            $query->active();
        }

        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $researches = $query->orderBy('created_at')->orderBy('id')->paginate($perPage)->withQueryString();

        return Inertia::render('staff/research/index', [
            'researches' => $researches,
            'filters' => [
                'search' => $search,
                'status' => $status !== '' ? $status : 'all',
                'programs' => $programIds,
                'advisers' => $adviserIds,
                'years' => $years,
            ],
            'programs' => Program::select('id', 'name', 'code')->orderBy('name')->get(),
            'faculties' => Faculty::select('id', 'first_name', 'middle_name', 'last_name', 'position')->orderBy('last_name')->get(),
            'yearOptions' => Research::query()
                ->whereNotNull('completed_year')
                ->distinct()
                ->orderBy('completed_year')
                ->pluck('completed_year')
                ->values(),
            'keywordOptions' => Keyword::select('id', 'keyword_name')->orderBy('keyword_name')->get(),
            'agendas' => Agenda::select('id', 'name')->orderBy('name')->get(),
            'sdgs' => Sdg::select('id', 'name')->orderBy('name')->get(),
            'srigs' => Srig::select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    /**
     * Display the My Researches page for Faculty (researches they advise).
     */
    public function facultyMyResearches(Request $request): Response
    {
        $user = Auth::user();
        $this->authorize('viewOwn', Research::class);

        if (! $user->isFaculty() || ! $user->faculty) {
            abort(403);
        }

        $facultyId = $user->faculty->id;
        $search = trim((string) $request->input('search', ''));

        $query = Research::query()
            ->where('research_adviser', $facultyId)
            ->select(['id', 'research_title', 'program_id', 'research_adviser', 'uploaded_by', 'status'])
            ->with([
                'program:id,name,code',
                'adviser:id,first_name,middle_name,last_name',
                'uploadedBy.roles:id,name',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('research_title', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhereHas('program', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $researches = $query->orderByDesc('id')->paginate($perPage)->withQueryString();
        $researches->getCollection()->each(function (Research $research): void {
            $research->setAttribute('staff_originated', $research->uploadedBy?->isMCIISStaff() ?? false);
        });

        return Inertia::render('faculty/research/index', [
            'researches' => $researches,
            'filters' => ['search' => $search],
            'capabilities' => $this->researchCapabilitiesForList($user),
            'currentFaculty' => [
                'id' => $user->faculty->id,
                'first_name' => $user->faculty->first_name,
                'middle_name' => $user->faculty->middle_name,
                'last_name' => $user->faculty->last_name,
            ],
            'programs' => Program::select('id', 'name', 'code')->orderBy('name')->get(),
            'faculties' => Faculty::select('id', 'first_name', 'middle_name', 'last_name')->orderBy('last_name')->get(),
            'keywordOptions' => Keyword::select('id', 'keyword_name')->orderBy('keyword_name')->get(),
            'agendas' => Agenda::select('id', 'name')->orderBy('name')->get(),
            'sdgs' => Sdg::select('id', 'name')->orderBy('name')->get(),
            'srigs' => Srig::select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    /**
     * Lightweight JSON payload of a research's raw, editable attributes.
     */
    public function editData(Research $research): JsonResponse
    {
        $this->authorize('update', $research);

        $research->load([
            'researchers:id,research_id,first_name,middle_name,last_name,email,is_lead_author',
            'keywords:id,keyword_name',
            'panelists:id',
            'agendas:id',
            'sdgs:id',
            'srigs:id',
            'metadataValues:id,research_id,term,value,scheme,sort_order',
        ]);

        $missingPostingRequirements = $this->postingReadinessService->missingRequirements($research);

        return response()->json([
            'data' => [
                'id' => $research->id,
                'status' => $research->status?->value ?? $research->status,
                'updated_at' => $research->updated_at?->toJSON(),
                'research_title' => $research->research_title,
                'program_id' => $research->program_id,
                'research_adviser' => $research->research_adviser,
                'completed_month' => $research->completed_month,
                'completed_year' => $research->completed_year,
                'research_abstract' => $research->research_abstract,
                ...(Auth::user()?->hasAnyRole(['Faculty', 'MCIIS Staff', 'Librarian'])
                    ? ['research_manuscript_url' => $research->research_manuscript_url]
                    : []),
                'research_manuscript' => $research->research_manuscript,
                'hardbound_location' => $research->hardbound_location,
                'available_in_main_library' => (bool) $research->available_in_main_library,
                'available_in_cic_library' => (bool) $research->available_in_cic_library,
                'metadata_values' => $research->metadataValues
                    ->reject(fn ($metadata) => in_array($metadata->term, \App\Support\DublinCoreTerms::derived(), true))
                    ->reject(fn ($metadata) => $metadata->term === 'identifier'
                        && $metadata->value === (string) $research->id
                        && strtolower(trim((string) $metadata->scheme)) === 'local research id')
                    ->reject(fn ($metadata) => $metadata->term === 'description'
                        && trim($metadata->value) === trim((string) $research->research_abstract)
                        && blank($metadata->scheme))
                    ->map(fn ($metadata) => [
                        'term' => $metadata->term,
                        'value' => $metadata->value,
                        'scheme' => $metadata->scheme,
                        'sort_order' => $metadata->sort_order,
                    ])->values(),
                'manuscript_unavailable' => $research->manuscript_unavailable,
                'panelists_unavailable' => $research->panelists_unavailable,
                'posting_readiness' => [
                    'ready' => empty($missingPostingRequirements),
                    'missing' => array_values($missingPostingRequirements),
                ],
                'researchers' => $research->researchers->map(fn ($r) => [
                    'id' => $r->id,
                    'first_name' => $r->first_name,
                    'middle_name' => $r->middle_name,
                    'last_name' => $r->last_name,
                    'email' => $r->email,
                    'is_lead_author' => (bool) $r->is_lead_author,
                ])->values(),
                'keyword_names' => $research->keywords->pluck('keyword_name')->values(),
                'panelist_ids' => $research->panelists->pluck('id')->values(),
                'agenda_ids' => $research->agendas->pluck('id')->values(),
                'sdg_ids' => $research->sdgs->pluck('id')->values(),
                'srig_ids' => $research->srigs->pluck('id')->values(),
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Research $research): Response|RedirectResponse
    {
        // A posted entry is intentionally read-only.  It remains viewable to
        // linked students and its adviser, so send those users to the detail
        // page instead of letting the resource authorization turn this into a
        // dead edit page.
        if (($research->status?->value ?? $research->status) === 'posted') {
            $this->authorize('view', $research);

            return redirect()->route('research.show', $research);
        }

        // Do this explicitly as well as through authorizeResource().  This
        // protects direct requests to the edit endpoint and keeps its access
        // contract obvious when the route is changed in the future.
        $this->authorize('update', $research);

        $research->load(['researchers', 'keywords', 'agendas', 'sdgs', 'srigs', 'panelists']);

        $user = Auth::user();
        $missing = $this->postingReadinessService->missingRequirements($research);

        return Inertia::render('research/edit', [
            'research' => $research,
            'programs' => Program::select('id', 'name', 'code')->orderBy('name')->get(),
            // ResearchEditPage/BasicInfo consume this prop as `faculties`.
            // Previously this was named `advisers`, leaving `faculties`
            // undefined and throwing on faculties.map() before React could
            // mount the application shell.
            'faculties' => Faculty::select('id', 'first_name', 'middle_name', 'last_name')->orderBy('last_name')->get(),
            'keywords' => Keyword::select('id', 'keyword_name')->orderBy('keyword_name')->get(),
            'agendas' => Agenda::select('id', 'name')->orderBy('name')->get(),
            'sdgs' => Sdg::select('id', 'name')->orderBy('name')->get(),
            'srigs' => Srig::select('id', 'name')->orderBy('name')->get(),
            'capabilities' => $this->researchCapabilities($research, $user),
            'workflow' => $this->researchWorkflow($research),
            'postingReadiness' => [
                'ready' => empty($missing),
                'missing' => array_values($missing),
            ],
            'displayStatusLabel' => $research->status?->label() ?? $research->status,
            'latestNotes' => $research->researchEntryLogsTargeting()
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
                ->map(fn ($log) => $log->metadata['note'] ?? null)
                ->filter()
                ->values(),
        ]);
    }

    public function studentMyResearches(): Response
    {
        $user = Auth::user();
        $this->authorize('viewOwn', Research::class);

        if (! $user->isStudent()) {
            abort(403);
        }

        $query = Research::query()
            ->where('status', ResearchStatus::POSTED->value)
            ->whereHas('researchers', function ($researchers) use ($user): void {
                $researchers->where('user_id', $user->id);
            })
            ->select(['id', 'research_title', 'program_id', 'status'])
            ->with(['program:id,name']);

        $researches = $query->orderByDesc('id')->get()
            ->map(function (Research $research) use ($user) {
                return [
                    'id' => $research->id,
                    'research_title' => $research->research_title,
                    'program' => $research->program ? [
                        'id' => $research->program->id,
                        'name' => $research->program->name,
                    ] : null,
                    'status' => $research->status?->value ?? $research->status,
                    'capabilities' => [
                        'can_view' => (bool) $user->can('view', $research),
                        'read_only_reason' => $this->readOnlyReasonFor($research),
                    ],
                ];
            })
            ->values();

        return Inertia::render('research/my-researches', ['researches' => $researches]);
    }

    protected function researchActivityForFaculty(User $user): array
    {
        $facultyId = $user->faculty?->id;

        return $this->researchActivityQuery()
            ->whereHas('targetResearch', function ($query) use ($user, $facultyId): void {
                $query->where('uploaded_by', $user->id)
                    ->orWhere('research_adviser', $facultyId);
            })
            ->get()
            ->map(fn (ResearchEntryLog $log) => $this->researchActivityPayload($log))
            ->all();
    }

    protected function researchActivityForStudent(User $user): array
    {
        return $this->researchActivityQuery()
            ->whereHas('targetResearch.researchers', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->get()
            ->map(fn (ResearchEntryLog $log) => $this->researchActivityPayload($log))
            ->all();
    }

    protected function researchActivityQuery()
    {
        return ResearchEntryLog::query()
            ->whereNotIn('action_type', ResearchEntryLog::RETIRED_REVIEW_ACTION_TYPES)
            ->with([
                'targetResearch:id,research_title,completed_year',
                'targetResearch.researchers:id,research_id,first_name,middle_name,last_name',
                'modifiedBy:id,first_name,last_name',
            ])
            ->latest('created_at')
            ->orderByDesc('id')
            ->limit(15);
    }

    protected function researchActivityPayload(ResearchEntryLog $log): array
    {
        $safeLog = BrowserData::log($log, true);

        return [
            'id' => $safeLog['id'],
            'action_type' => $safeLog['action_type'],
            'created_at' => $safeLog['created_at']?->toIso8601String(),
            'modified_by' => $safeLog['modifiedByUser'] ?? null,
            'old_values' => $safeLog['old_values'] ?? [],
            'new_values' => $safeLog['new_values'] ?? [],
            'metadata' => $safeLog['metadata'] ?? [],
            'research_title' => $safeLog['research_title'] ?? null,
        ];
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateResearchRequest $request, Research $research)
    {
        $user = Auth::user();
        $workflowAction = (string) $request->input('workflow_action', '');
        if ($workflowAction === 'post') {
            $this->authorize('post', $research);
        }

        $oldAuditSnapshot = $this->researchAuditSnapshots->capture($research);
        $data = $request->safe()->except([
            'research_manuscript',
            'metadata',
            'hardbound_location',
            'available_in_main_library',
            'available_in_cic_library',
        ]);

        if ($user->isActingAs('Faculty') && $user->faculty) {
            $data['research_adviser'] = $research->research_adviser;
        }

        // The invitation workflow has been removed; all updates are committed directly.
        $result = $this->saveDecisionService->commit(
            $research,
            $data,
            $request->input('updated_at'),
            $user,
            false,
        );

        ResearchObserver::withoutAuditLogging(function () use ($request, $research, $user, $result): void {
            $unavailableAttributes = [];
            if ($request->has('manuscript_unavailable')) {
                $unavailableAttributes['manuscript_unavailable_legacy_at'] = $request->boolean('manuscript_unavailable') ? now() : null;
                $unavailableAttributes['manuscript_unavailable_legacy_by'] = $request->boolean('manuscript_unavailable') ? $user->id : null;
            }
            if (($user->isMCIISStaff() || $user->isAdministrator()) && $request->has('panelists_unavailable')) {
                $unavailableAttributes['panelists_unavailable_legacy_at'] = $request->boolean('panelists_unavailable') ? now() : null;
                $unavailableAttributes['panelists_unavailable_legacy_by'] = $request->boolean('panelists_unavailable') ? $user->id : null;
            }

            if ($unavailableAttributes !== []) {
                $research->forceFill($unavailableAttributes)->save();
                $result['research']->refresh();
            }

            if (
                $request->hasFile('research_manuscript')
                || $request->boolean('clear_research_manuscript')
            ) {
                $this->researchService->syncFiles(
                    $research,
                    $request->file('research_manuscript'),
                    $request->boolean('clear_research_manuscript')
                );
                $result['research']->refresh();
            }
        });

        $updatedResearch = $result['research']->fresh();
        if ($user->isLibrarian()) {
            ResearchObserver::withoutAuditLogging(function () use ($request, $research, $user): void {
                $this->metadataService->replaceValues(
                    $research,
                    $request->validated('metadata', []),
                    $user->id,
                );

                $research->forceFill([
                    'hardbound_location' => filled($request->validated('hardbound_location'))
                        ? trim((string) $request->validated('hardbound_location'))
                        : null,
                    'available_in_main_library' => (bool) $request->validated('available_in_main_library'),
                    'available_in_cic_library' => (bool) $request->validated('available_in_cic_library'),
                ])->save();
            });
            $updatedResearch = $research->fresh();
        }

        $this->researchAuditSnapshots->recordChanges(
            $updatedResearch,
            $oldAuditSnapshot,
            $this->researchAuditSnapshots->capture($updatedResearch),
            $user,
            'research_edit',
        );
        $result['research'] = $updatedResearch;

        if ($workflowAction === 'post') {
            $this->postAction->execute($research->refresh(), $user);
        }

        if ($workflowAction === 'staff_save' && ($research->refresh()->status?->value ?? $research->status) === 'posted') {
            $this->authorize('changeStatus', $research);

            $oldValues = $research->getAttributes();
            ResearchObserver::withoutAuditLogging(function () use ($research): void {
                $research->forceFill([
                    'status' => 'draft',
                    'posted_at' => null,
                ])->save();
            });

            ResearchEntryLog::create([
                'modified_by' => $user->id,
                'target_research_id' => $research->id,
                'action_type' => ResearchEntryLog::ACTION_CHANGE_STATUS,
                'old_values' => array_intersect_key($oldValues, array_flip(['status', 'posted_at'])),
                'new_values' => array_intersect_key($research->getAttributes(), array_flip(['status', 'posted_at'])),
                'metadata' => ['context' => 'staff_save_unpost'],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([ 'success' => true, 'data' => $result ]);
        }

        return redirect()->back()->with('success', 'Research updated successfully.');
    }

    /**
     * Reconcile the research's researchers with the submitted list:
     * update matched-by-id rows, create new ones, delete removed ones.
     */
    protected function syncResearchers(Research $research, array $researchers): void
    {
        $keepIds = [];

        foreach ($researchers as $data) {
            if (blank($data['first_name'] ?? null) || blank($data['last_name'] ?? null)) {
                continue;
            }

            $payload = [
                'first_name' => $data['first_name'] ?? null,
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'] ?? null,
                'email' => $data['email'] ?? null,
                'is_lead_author' => (bool) ($data['is_lead_author'] ?? false),
            ];

            $normalizedEmail = strtolower(trim((string) ($payload['email'] ?? '')));
            $matchedStudentId = $normalizedEmail === ''
                ? null
                : User::query()
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->whereHas('roles', fn ($query) => $query->where('name', 'Student'))
                    ->value('id');

            $researcher = !empty($data['id']) ? $research->researchers()->find($data['id']) : null;

            if ($researcher) {
                $researcher->update(array_merge($payload, ['user_id' => $matchedStudentId]));
            } else {
                $researcher = $research->researchers()->create(array_merge($payload, ['user_id' => $matchedStudentId]));
            }

            $keepIds[] = $researcher->id;
        }

        $removed = $research->researchers()->whereNotIn('id', $keepIds)->get();

        foreach ($removed as $r) {
            $r->revokePendingInvitations();
            $r->revokeAccess();
            $r->delete();
        }
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Research $research): RedirectResponse
    {
        $research->delete();

        return redirect()->route('research.index')
            ->with('success', 'Research deleted successfully.');
    }

    public function requestAdviserMetadata(Request $request, Research $research): RedirectResponse
    {
        $this->authorize('requestAdviserMetadata', $research);

        $this->requestAdviserMetadataAction->execute($research, $request->user(), $request->input('note', ''), $request->input('context', 'staff_to_adviser'));

        return back()->with('success', 'Adviser metadata request sent.');
    }

    public function post(Request $request, Research $research): RedirectResponse
    {
        $this->authorize('post', $research);

        $this->postAction->execute($research, $request->user(), $request->input('note'));

        return back()->with('success', 'Research posted.');
    }

    public function archive(Request $request, Research $research): RedirectResponse
    {
        $this->authorize('archive', $research);

        $this->archiveAction->execute($research, $request->input('reason', ''), $request->user());

        return back()->with('success', 'Research archived.');
    }

    public function restore(Request $request, Research $research): RedirectResponse
    {
        $this->authorize('restore', $research);

        $this->restoreAction->execute($research, $request->user());

        return back()->with('success', 'Research restored.');
    }

    public function updateStatus(TransitionResearchStatusRequest $request, Research $research): RedirectResponse
    {
        $this->authorize('changeStatus', $research);

        $this->changeStatusAction->execute($research, $request->user(), $request->input('status'), $request->input('note'));

        return back()->with('success', 'Research status updated.');
    }

    public function forceDelete(HardDeleteResearchRequest $request, Research $research): RedirectResponse
    {
        $this->authorize('hardDelete', $research);

        $this->hardDeleteAction->execute($research, $request->user(), $request->input('reason'));

        return redirect()->route('research.index')->with('success', 'Research permanently deleted.');
    }

    protected function researchCapabilities(Research $research, $user): array
    {
        $canEdit = (bool) ($user?->can('update', $research) ?? false);

        return [
            'can_view' => (bool) ($user?->can('view', $research) ?? false),
            'can_edit' => (bool) ($user?->can('update', $research) ?? false),
            'can_manage_researchers' => (bool) ($user?->can('manageResearchers', $research) ?? false),
            'can_post' => (bool) ($user?->can('post', $research) ?? false),
            'can_archive' => (bool) ($user?->can('archive', $research) ?? false),
            'can_restore' => (bool) ($user?->can('restore', $research) ?? false),
            'can_hard_delete' => (bool) ($user?->can('hardDelete', $research) ?? false),
            'can_request_metadata' => (bool) ($user?->can('requestAdviserMetadata', $research) ?? false),
            'is_staff' => (bool) ($user?->isAdministrator() || $user?->isMCIISStaff()),
            'read_only_reason' => $canEdit ? null : $this->readOnlyReasonFor($research),
        ];
    }

    protected function researchCapabilitiesForList($user): array
    {
        return [
            'can_view' => false,
            'can_edit' => false,
            'can_manage_researchers' => false,
            'can_post' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_hard_delete' => (bool) ($user?->isAdministrator() || $user?->isMCIISStaff()),
            'can_request_metadata' => false,
            'is_staff' => (bool) ($user?->isAdministrator() || $user?->isMCIISStaff()),
            'read_only_reason' => null,
        ];
    }

    protected function researchWorkflow(Research $research): array
    {
        $missing = $this->postingReadinessService->missingRequirements($research);

        return [
            'status' => $research->status?->value ?? $research->status,
            'postingReadiness' => [
                'ready' => empty($missing),
                'missing' => array_values($missing),
            ],
        ];
    }

    protected function readOnlyReasonFor(Research $research): ?string
    {
        $status = $research->status?->value ?? $research->status;

        if ($status === 'posted') {
            return 'Posted research entries are read-only.';
        }

        if ($status === 'archived') {
            return 'Archived research entries are read-only.';
        }

        return null;
    }

    public function statusHistory(Research $research): JsonResponse
    {
        $this->authorize('view', $research);

        $logs = $research->researchEntryLogsTargeting()
            ->whereNotIn('action_type', ResearchEntryLog::RETIRED_REVIEW_ACTION_TYPES)
            ->with([
                'targetResearch:id,research_title,completed_year',
                'targetResearch.researchers:id,research_id,first_name,middle_name,last_name',
                'modifiedBy:id,first_name,last_name',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ResearchEntryLog $log) => BrowserData::log($log, true));

        return response()->json(['data' => $logs]);
    }

}
