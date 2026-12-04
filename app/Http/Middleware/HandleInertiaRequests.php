<?php


namespace App\Http\Middleware;


use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Support\BrowserData;


class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';


    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }


    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');


        $activeRole = $request->session()->get('active_role');
        if ($request->user() && (! is_string($activeRole) || ! $request->user()->roles()->where('name', $activeRole)->exists())) {
            $activeRole = $request->user()->dashboardRoleName() ?? 'Student';
            $request->session()->put('active_role', $activeRole);
        }
        $activeRole ??= 'Student';
        $canReviewAccessRequests = $request->user()?->isStudent()
            && \App\Models\Researcher::where('user_id', $request->user()->id)
                ->where('is_lead_author', true)
                ->exists();
        $ownFaculty = $request->user()?->faculty;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'ownFaculty' => $ownFaculty ? [
                'id' => $ownFaculty->id,
                'faculty_id' => $ownFaculty->faculty_id,
            ] : null,
            'auth' => [
                'user' => $request->user() ? BrowserData::user($request->user()->load('roles')) : null,
                'active_role' => $activeRole,
                'activeRole' => $activeRole,
            ],
            'active_role' => $activeRole,
            'can_review_access_requests' => (bool) $canReviewAccessRequests,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'csv_import_summary' => fn () => $request->session()->get('csv_import_summary'),
            ],
            'researchStatuses' => config('research.statuses', []),
            'researchStatusTransitions' => config('research.transitions', []),
            'researchStatusFilterOptions' => config('research.status_filter_options', []),
        ];
    }
}
