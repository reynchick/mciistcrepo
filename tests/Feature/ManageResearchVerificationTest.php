<?php

use App\Models\Faculty;
use App\Enums\ResearchStatus;
use App\Models\Keyword;
use App\Models\Program;
use App\Models\Research;
use App\Models\Role;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeFaculty(string $facultyId): Faculty
{
    return Faculty::create([
        'faculty_id' => $facultyId,
        'first_name' => 'Test',
        'last_name' => 'Faculty-' . $facultyId,
    ]);
}

function seedManageResearchFixtures(): array
{
    $program = Program::factory()->create(['name' => 'BS Computer Science', 'code' => 'BSCS']);
    $adviser = makeFaculty('ADV-' . uniqid());
    $research = Research::factory()->create([
        'research_title' => 'Verification Research Title',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
    ]);
    $research->researchers()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jd@usep.edu.ph']);
    $keyword = Keyword::create(['keyword_name' => 'ExistingKeyword']);
    $research->keywords()->attach($keyword->id);

    return compact('program', 'adviser', 'research');
}

function seedResearchWithStoredFiles(): array
{
    $fixtures = seedManageResearchFixtures();
    $research = $fixtures['research'];

    $manuscriptPath =
        \Illuminate\Http\UploadedFile::fake()->create('existing-manuscript.pdf', 140, 'application/pdf')
            ->store('research/manuscripts', 'private');

    $research->update([
        'research_manuscript' => $manuscriptPath,
    ]);

    return [
        ...$fixtures,
        'manuscript_path' => $manuscriptPath,
    ];
}

test('guests are redirected away from manage research', function () {
    $this->get('/staff/research')->assertRedirect('/login');
});

test('students cannot access manage research', function () {
    $student = User::factory()->asStudent()->create([
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
    ]);
    $this->actingAs($student)->get('/staff/research')->assertForbidden();
});

test('faculty cannot access manage research', function () {
    $faculty = User::factory()->asFaculty()->create(['faculty_profile_completed' => true]);
    $this->actingAs($faculty)->get('/staff/research')->assertForbidden();
});

test('mciis staff can view the manage research table with adviser data', function () {
    ['research' => $research, 'adviser' => $adviser] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->get('/staff/research')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('staff/research/index')
            ->has('researches.data', 1)
            ->where('researches.data.0.id', $research->id)
            ->where('researches.data.0.research_title', 'Verification Research Title')
            ->where('researches.data.0.program.name', 'BS Computer Science')
            ->where('researches.data.0.adviser.id', $adviser->id)
            ->where('researches.data.0.status', $research->status->value)
            ->has('agendas')
            ->has('sdgs')
            ->has('srigs')
        );
});

test('staff manage research filters by status program adviser and completion year in oldest-first order', function () {
    $program = Program::factory()->create();
    $adviser = makeFaculty('FILTER-' . uniqid());
    $secondProgram = Program::factory()->create();
    $secondAdviser = makeFaculty('FILTER-SECOND-' . uniqid());
    $oldestDate = now()->subDays(3);
    $newestDate = now()->subDay();
    $oldest = Research::factory()->create([
        'research_title' => 'Oldest matching draft',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
        'status' => ResearchStatus::DRAFT,
        'created_at' => $oldestDate,
        'updated_at' => $oldestDate,
    ]);
    $newest = Research::factory()->create([
        'research_title' => 'Newest matching draft',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
        'status' => ResearchStatus::DRAFT,
        'created_at' => $newestDate,
        'updated_at' => $newestDate,
    ]);
    $alsoMatching = Research::factory()->create([
        'research_title' => 'Another selected filter match',
        'program_id' => $secondProgram->id,
        'research_adviser' => $secondAdviser->id,
        'completed_year' => 2021,
        'status' => ResearchStatus::DRAFT,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);
    Research::factory()->posted()->create([
        'research_title' => 'Different status',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
    ]);
    $staff = User::factory()->asMCIISStaff()->create();
    $query = http_build_query([
        'status' => 'draft',
        'programs' => [$program->id, $secondProgram->id],
        'advisers' => [$adviser->id, $secondAdviser->id],
        'years' => [2020, 2021],
    ]);

    $this->actingAs($staff)->get("/staff/research?{$query}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('researches.data', 3)
            ->where('researches.data.0.id', $oldest->id)
            ->where('researches.data.1.id', $alsoMatching->id)
            ->where('researches.data.2.id', $newest->id)
            ->where('filters.programs', [$program->id, $secondProgram->id])
            ->where('filters.advisers', [$adviser->id, $secondAdviser->id])
            ->where('filters.years', [2020, 2021])
        );
});

test('librarian manage research filters by status program adviser and completion year in oldest-first order', function () {
    $program = Program::factory()->create();
    $adviser = makeFaculty('LIB-FILTER-' . uniqid());
    $secondProgram = Program::factory()->create();
    $secondAdviser = makeFaculty('LIB-FILTER-SECOND-' . uniqid());
    $oldestDate = now()->subDays(3);
    $newestDate = now()->subDay();
    $oldest = Research::factory()->posted()->create([
        'research_title' => 'Oldest matching posted',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
        'created_at' => $oldestDate,
        'updated_at' => $oldestDate,
    ]);
    $newest = Research::factory()->posted()->create([
        'research_title' => 'Newest matching posted',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
        'created_at' => $newestDate,
        'updated_at' => $newestDate,
    ]);
    $alsoMatching = Research::factory()->posted()->create([
        'research_title' => 'Another selected posted match',
        'program_id' => $secondProgram->id,
        'research_adviser' => $secondAdviser->id,
        'completed_year' => 2021,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);
    Research::factory()->draft()->create([
        'research_title' => 'Different status',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_year' => 2020,
    ]);
    $librarian = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Librarian'], ['description' => 'Librarian']);
    $librarian->roles()->sync([$role->id]);
    $query = http_build_query([
        'status' => 'posted',
        'programs' => [$program->id, $secondProgram->id],
        'advisers' => [$adviser->id, $secondAdviser->id],
        'years' => [2020, 2021],
    ]);

    $this->actingAs($librarian)->get("/librarian/research?{$query}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('librarian/research/index')
            ->has('researches.data', 3)
            ->where('researches.data.0.id', $oldest->id)
            ->where('researches.data.1.id', $alsoMatching->id)
            ->where('researches.data.2.id', $newest->id)
            ->where('researches.data.0.can_view_activity', true)
            ->where('filters.status', 'posted')
            ->where('filters.programs', [$program->id, $secondProgram->id])
            ->where('filters.advisers', [$adviser->id, $secondAdviser->id])
            ->where('filters.years', [2020, 2021])
        );
});

test('staff archives research without deleting its record or files', function () {
    \Illuminate\Support\Facades\Storage::fake('private');
    ['research' => $research] = seedManageResearchFixtures();
    $path = \Illuminate\Http\UploadedFile::fake()->create('manuscript.pdf', 100, 'application/pdf')
        ->store('research/manuscripts', 'private');
    $research->update(['status' => ResearchStatus::POSTED, 'research_manuscript' => $path]);
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->from('/staff/research')->post("/research/{$research->id}/archive", [
        'reason' => 'Superseded record',
    ])->assertSessionHasNoErrors()->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->exists)->toBeTrue()
        ->and($research->status)->toBe(ResearchStatus::ARCHIVED)
        ->and($research->archived_at)->not->toBeNull()
        ->and($research->archive_reason)->toBe('Superseded record');
    \Illuminate\Support\Facades\Storage::disk('private')->assertExists($path);

    $this->actingAs($staff)->get('/staff/research')
        ->assertInertia(fn ($page) => $page->component('staff/research/index')->has('researches.data', 0));
});

test('staff restores archived research to its prior status and researcher access', function () {
    ['research' => $research, 'adviser' => $adviser] = seedManageResearchFixtures();
    $researcher = $research->researchers()->where('email', 'jd@usep.edu.ph')->firstOrFail();
    $student = User::factory()->asStudent()->create([
        'email' => $researcher->email,
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
    ]);
    $researcher->update(['user_id' => $student->id]);
    $research->update(['status' => ResearchStatus::POSTED]);
    $staff = User::factory()->asMCIISStaff()->create(['faculty_profile_completed' => true]);

    $this->actingAs($staff)->post("/research/{$research->id}/archive", ['reason' => 'Temporary removal'])
        ->assertSessionHasNoErrors();
    expect($researcher->refresh()->user_id)->toBeNull();

    $this->actingAs($staff)->from('/staff/research?status=archived')->post("/research/{$research->id}/restore")
        ->assertSessionHasNoErrors()
        ->assertRedirect('/staff/research?status=archived');

    expect($research->refresh()->status)->toBe(ResearchStatus::POSTED)
        ->and($research->archived_at)->toBeNull()
        ->and($research->archived_by)->toBeNull()
        ->and($researcher->refresh()->user_id)->toBe($student->id);

    $this->actingAs($staff)->get('/staff/research')
        ->assertInertia(fn ($page) => $page->has('researches.data', 1)->where('researches.data.0.id', $research->id));
    $this->get('/browse')->assertSee($research->research_title);
    $this->actingAs($student)->get('/student/my-researches')
        ->assertInertia(fn ($page) => $page->has('researches', 1)->where('researches.0.id', $research->id));
});

test('staff upload records explicit unavailable markers for panelists and documents', function () {
    $program = Program::factory()->create();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->post('/research', [
        'workflow_action' => 'draft',
        'research_title' => 'Unavailable Fields Research',
        'program_id' => $program->id,
        'research_manuscript_url' => 'https://repository.example.org/full-manuscript',
        'panelists_unavailable' => true,
        'manuscript_unavailable' => true,
    ])->assertSessionHasNoErrors();

    $research = Research::where('research_title', 'Unavailable Fields Research')->firstOrFail();
    expect($research->panelists_unavailable)->toBeTrue()
        ->and($research->manuscript_unavailable)->toBeTrue()
        ->and($research->research_manuscript_url)->toBe('https://repository.example.org/full-manuscript')
        ->and($research->panelists()->count())->toBe(0)
        ->and($research->research_manuscript)->toBeNull();
});

test('faculty can mark a manuscript unavailable when creating and editing their own draft', function () {
    $program = Program::factory()->create();
    $facultyProfile = makeFaculty('FAC-UNAVAILABLE-' . uniqid());
    $faculty = User::factory()->asFaculty()->create([
        'faculty_profile_completed' => true,
        'faculty_id' => $facultyProfile->faculty_id,
    ]);

    $this->actingAs($faculty)->post('/research', [
        'workflow_action' => 'draft',
        'research_title' => 'Faculty Unavailable Manuscript Research',
        'program_id' => $program->id,
        'research_adviser' => $facultyProfile->id,
        'manuscript_unavailable' => true,
    ])->assertSessionHasNoErrors();

    $research = Research::where('research_title', 'Faculty Unavailable Manuscript Research')->firstOrFail();
    expect($research->manuscript_unavailable)->toBeTrue()
        ->and($research->research_manuscript)->toBeNull();

    $this->actingAs($faculty)->put("/research/{$research->id}", [
        'workflow_action' => 'draft',
        'research_title' => $research->research_title,
        'program_id' => $program->id,
        'manuscript_unavailable' => false,
    ])->assertSessionHasNoErrors();

    expect($research->refresh()->manuscript_unavailable)->toBeFalse();
});

test('faculty cannot mark panelist information unavailable', function () {
    $program = Program::factory()->create();
    $facultyProfile = makeFaculty('FAC-PANELIST-UNAVAILABLE-' . uniqid());
    $faculty = User::factory()->asFaculty()->create([
        'faculty_profile_completed' => true,
        'faculty_id' => $facultyProfile->faculty_id,
    ]);

    $this->actingAs($faculty)->post('/research', [
        'workflow_action' => 'draft',
        'research_title' => 'Faculty Panelist Unavailable Research',
        'program_id' => $program->id,
        'research_adviser' => $facultyProfile->id,
        'panelists_unavailable' => true,
        'manuscript_unavailable' => true,
    ])->assertSessionHasErrors('panelists_unavailable');
});

test('librarian can mark a manuscript unavailable when creating research', function () {
    $program = Program::factory()->create();
    $adviser = makeFaculty('LIB-UNAVAILABLE-' . uniqid());
    $librarian = User::factory()->create();
    $librarianRole = Role::firstOrCreate(['name' => 'Librarian'], ['description' => 'Librarian']);
    $librarian->roles()->sync([$librarianRole->id]);

    $this->actingAs($librarian)->post('/research', [
        'workflow_action' => 'draft',
        'research_title' => 'Librarian Unavailable Manuscript Research',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'available_in_main_library' => false,
        'available_in_cic_library' => false,
        'manuscript_unavailable' => true,
    ])->assertSessionHasNoErrors();

    $research = Research::where('research_title', 'Librarian Unavailable Manuscript Research')->firstOrFail();
    expect($research->manuscript_unavailable)->toBeTrue()
        ->and($research->research_manuscript)->toBeNull();
});

test('staff edit persists, pre-fills, and clears unavailable markers in every editable workflow status', function () {
    $staff = User::factory()->asMCIISStaff()->create();
    $program = Program::factory()->create();

    foreach ([
        ResearchStatus::DRAFT,
        ResearchStatus::POSTED,
    ] as $status) {
        $research = Research::factory()->create([
            'program_id' => $program->id,
            'status' => $status,
        ]);

        $this->actingAs($staff)->put("/research/{$research->id}", [
            'research_title' => $research->research_title,
            'program_id' => $program->id,
            'workflow_action' => 'staff_save',
            'panelists_unavailable' => true,
            'manuscript_unavailable' => true,
        ])->assertSessionHasNoErrors();

        $payload = $this->actingAs($staff)->getJson("/research/{$research->id}/edit-data")
            ->assertOk()
            ->json('data');

        expect($payload['panelists_unavailable'])->toBeTrue()
            ->and($payload['manuscript_unavailable'])->toBeTrue();
    }

    $research = Research::where('status', ResearchStatus::DRAFT)->latest('id')->firstOrFail();
    $this->actingAs($staff)->put("/research/{$research->id}", [
        'research_title' => $research->research_title,
        'program_id' => $program->id,
        'workflow_action' => 'staff_save',
        'panelists_unavailable' => false,
        'manuscript_unavailable' => false,
    ])->assertSessionHasNoErrors();

    $research->refresh();
    expect($research->panelists_unavailable)->toBeFalse()
        ->and($research->manuscript_unavailable)->toBeFalse();
});

test('search filters by title, id, and program', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->get('/staff/research?search=Verification')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('researches.data', 1));

    $this->actingAs($staff)->get('/staff/research?search=' . $research->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('researches.data', 1));

    $this->actingAs($staff)->get('/staff/research?search=BSCS')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('researches.data', 1));

    $this->actingAs($staff)->get('/staff/research?search=NoSuchThingAtAll')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('researches.data', 0));
});

test('edit data endpoint returns raw editable attributes', function () {
    ['research' => $research, 'program' => $program, 'adviser' => $adviser] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $json = $this->actingAs($staff)->getJson("/research/{$research->id}/edit-data")
        ->assertOk()
        ->assertJsonPath('data.id', $research->id)
        ->assertJsonPath('data.research_title', 'Verification Research Title')
        ->assertJsonPath('data.program_id', $program->id)
        ->assertJsonPath('data.research_adviser', $adviser->id)
        ->json('data');

    expect($json['keyword_names'])->toContain('ExistingKeyword');
    expect(collect($json['researchers'])->pluck('first_name'))->toContain('Jane');
});

test('edit data endpoint is not cacheable', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->getJson("/research/{$research->id}/edit-data")
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');
});

test('staff can load the full editor data for a posted research', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $research->update([
        'status' => ResearchStatus::POSTED,
        'research_manuscript_url' => 'https://repository.example.org/full-manuscript',
    ]);
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->getJson("/research/{$research->id}/edit-data")
        ->assertOk()
        ->assertJsonPath('data.id', $research->id)
        ->assertJsonPath('data.status', 'posted')
        ->assertJsonPath('data.research_title', $research->research_title)
        ->assertJsonPath('data.research_manuscript_url', 'https://repository.example.org/full-manuscript');
});

test('staff save keeps an incomplete draft as draft with only title and program', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $research->update([
        'status' => ResearchStatus::DRAFT,
        'completed_month' => null,
        'completed_year' => null,
        'research_abstract' => null,
    ]);
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->from('/staff/research')->put("/research/{$research->id}", [
        'workflow_action' => 'staff_save',
        'research_title' => 'Still a Draft',
        'program_id' => $research->program_id,
    ])->assertSessionHasNoErrors()->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->status)->toBe(ResearchStatus::DRAFT)
        ->and($research->research_title)->toBe('Still a Draft');
});

test('staff can update all research attributes and see them persisted', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();
    $newProgram = Program::factory()->create(['name' => 'BS Information Technology', 'code' => 'BSIT']);
    $newAdviser = makeFaculty('NEWADV-' . uniqid());
    $panelist = makeFaculty('PANEL-' . uniqid());

    $response = $this->actingAs($staff)->from('/staff/research')->put("/research/{$research->id}", [
        'research_title' => 'Updated Research Title',
        'program_id' => $newProgram->id,
        'research_adviser' => $newAdviser->id,
        'completed_month' => 6,
        'completed_year' => 2024,
        'research_abstract' => 'Updated abstract text.',
        'research_manuscript_url' => 'https://repository.example.org/updated-manuscript',
        'researchers' => [
            ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'js@usep.edu.ph'],
        ],
        'keywords' => ['NewKeyword', 'AnotherKeyword'],
        'panelists' => [$panelist->id],
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->research_title)->toBe('Updated Research Title');
    expect($research->program_id)->toBe($newProgram->id);
    expect($research->research_adviser)->toBe($newAdviser->id);
    expect($research->completed_month)->toBe(6);
    expect($research->completed_year)->toBe(2024);
    expect($research->research_abstract)->toBe('Updated abstract text.');
    expect($research->research_manuscript_url)->toBe('https://repository.example.org/updated-manuscript');

    expect($research->researchers()->count())->toBe(1);
    expect($research->researchers()->first()->first_name)->toBe('John');

    expect($research->keywords()->pluck('keyword_name')->sort()->values()->all())
        ->toBe(['AnotherKeyword', 'NewKeyword']);

    expect($research->panelists()->pluck('faculties.id')->all())->toBe([$panelist->id]);
});

test('removing the manuscript and uploading a replacement saves the new file and deletes the old one', function () {
    \Illuminate\Support\Facades\Storage::fake('private');
    ['research' => $research, 'manuscript_path' => $manuscriptPath] = seedResearchWithStoredFiles();
    $staff = User::factory()->asMCIISStaff()->create();
    $existingResearcher = $research->researchers()->firstOrFail();
    $replacement = \Illuminate\Http\UploadedFile::fake()->create('replacement-manuscript.pdf', 150, 'application/pdf');

    $response = $this->actingAs($staff)->from('/staff/research')->post("/research/{$research->id}", [
        '_method' => 'put',
        'research_title' => $research->research_title,
        'program_id' => $research->program_id,
        'research_adviser' => $research->research_adviser,
        'published_year' => $research->published_year,
        'research_abstract' => $research->research_abstract,
        'research_manuscript_url' => null,
        'researchers' => [
            ['id' => $existingResearcher->id, 'first_name' => $existingResearcher->first_name, 'last_name' => $existingResearcher->last_name, 'email' => $existingResearcher->email],
        ],
        'keywords' => $research->keywords()->pluck('keyword_name')->all(),
        'clear_research_manuscript' => true,
        'research_manuscript' => $replacement,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->research_manuscript)->not->toBe($manuscriptPath);
    \Illuminate\Support\Facades\Storage::disk('private')->assertMissing($manuscriptPath);
    \Illuminate\Support\Facades\Storage::disk('private')->assertExists($research->research_manuscript);
});

test('mciis staff with faculty role can change the adviser and persist it', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $staffFacultyRecord = makeFaculty('STAFFFAC-' . uniqid());
    $staff = User::factory()->create([
        'faculty_profile_completed' => true,
        'faculty_id' => $staffFacultyRecord->faculty_id,
    ]);

    $roleStaff = Role::firstOrCreate(['name' => 'MCIIS Staff'], ['description' => 'MCIIS Staff']);
    $roleFaculty = Role::firstOrCreate(['name' => 'Faculty'], ['description' => 'Faculty']);
    $staff->roles()->sync([$roleStaff->id, $roleFaculty->id]);

    $newAdviser = makeFaculty('NEWADV-' . uniqid());

    $response = $this->actingAs($staff)->from('/staff/research')->put("/research/{$research->id}", [
        'research_title' => 'Updated Research Title',
        'program_id' => $research->program_id,
        'research_adviser' => $newAdviser->id,
        'completed_month' => 6,
        'completed_year' => 2024,
        'research_abstract' => 'Updated abstract text.',
        'researchers' => [
            ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'js@usep.edu.ph'],
        ],
        'keywords' => ['NewKeyword', 'AnotherKeyword'],
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->research_adviser)->toBe($newAdviser->id);
});

test('update requires the core fields', function () {
    ['research' => $research] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->put("/research/{$research->id}", ['workflow_action' => 'post'])
        ->assertSessionHasErrors([
            'research_title',
            'program_id',
            'research_adviser',
            'completed_month',
            'completed_year',
            'research_abstract',
            'researchers',
            'keywords',
            'panelists',
            'agendas',
            'sdgs',
            'srigs',
        ]);
});

test('staff can upload a new research with all attributes and files', function () {
    \Illuminate\Support\Facades\Storage::fake('private');
    $program = Program::factory()->create(['name' => 'BS Computer Science', 'code' => 'BSCS']);
    $adviser = makeFaculty('UPLOAD-ADV-' . uniqid());
    $panelist = makeFaculty('UPLOAD-PANEL-' . uniqid());
    $staff = User::factory()->asMCIISStaff()->create();

    $response = $this->actingAs($staff)->from('/staff/research')->post('/research', [
        'research_title' => 'Brand New Research',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_month' => 3,
        'completed_year' => 2025,
        'research_abstract' => 'A brand new abstract.',
        'researchers' => [
            ['first_name' => 'Alice', 'last_name' => 'Wonder', 'email' => 'alice@usep.edu.ph'],
        ],
        'keywords' => ['FreshKeyword', 'AnotherFreshKeyword'],
        'panelists' => [$panelist->id],
        'research_manuscript' => \Illuminate\Http\UploadedFile::fake()->create('manuscript.pdf', 100, 'application/pdf'),
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research = Research::where('research_title', 'Brand New Research')->firstOrFail();
    expect($research->program_id)->toBe($program->id);
    expect($research->research_adviser)->toBe($adviser->id);
    expect($research->uploaded_by)->toBe($staff->id);
    expect($research->research_manuscript)->not->toBeNull();
    \Illuminate\Support\Facades\Storage::disk('private')->assertExists($research->research_manuscript);

    expect($research->researchers()->count())->toBe(1);
    expect($research->keywords()->pluck('keyword_name')->sort()->values()->all())
        ->toBe(['AnotherFreshKeyword', 'FreshKeyword']);
    expect($research->panelists()->pluck('faculties.id')->all())->toBe([$panelist->id]);
});

test('librarian research creation stores only submitted catalog terms', function () {
    $program = Program::factory()->create();
    $librarian = User::factory()->create();
    $librarianRole = Role::firstOrCreate(['name' => 'Librarian'], ['description' => 'Librarian']);
    $librarian->roles()->sync([$librarianRole->id]);

    $this->actingAs($librarian)
        ->withSession(['active_role' => 'Librarian'])
        ->from('/librarian/research')
        ->post('/research', [
            'research_title' => 'Librarian Core Record',
            'program_id' => $program->id,
            'completed_month' => 5,
            'completed_year' => 2025,
            'research_abstract' => 'Core abstract is not copied into Description.',
            'researchers' => [
                ['first_name' => 'Ana', 'last_name' => 'Cruz'],
            ],
            'hardbound_location' => 'Shelf C',
            'available_in_main_library' => true,
            'available_in_cic_library' => false,
            'metadata' => [
                ['term' => 'subject', 'value' => 'Research repositories'],
                ['term' => 'identifier', 'value' => 'LIB-2025-01'],
            ],
        ])
        ->assertSessionHasNoErrors();

    $research = Research::where('research_title', 'Librarian Core Record')->firstOrFail();

    expect($research->metadataValues()->orderBy('sort_order')->pluck('term')->all())
        ->toBe(['subject', 'identifier'])
        ->and($research->research_adviser)->toBeNull()
        ->and($research->metadataValues()->pluck('value', 'term')->all())
        ->toMatchArray([
            'subject' => 'Research repositories',
            'identifier' => 'LIB-2025-01',
        ])
        ->and($research->hardbound_location)->toBe('Shelf C')
        ->and($research->available_in_main_library)->toBeTrue()
        ->and($research->available_in_cic_library)->toBeFalse()
        ->and($research->researchers()->first()->full_name)->toBe('Ana Cruz');
});

test('only librarians can set library availability when creating or editing research', function () {
    $program = Program::factory()->create();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->from('/staff/research')->post('/research', [
        'workflow_action' => 'draft',
        'research_title' => 'Staff Cannot Set Library Availability',
        'program_id' => $program->id,
        'available_in_main_library' => true,
        'available_in_cic_library' => true,
    ])->assertSessionHasErrors(['available_in_main_library', 'available_in_cic_library']);

    $research = Research::factory()->create([
        'available_in_main_library' => false,
        'available_in_cic_library' => false,
    ]);

    $this->actingAs($staff)->from('/staff/research')->put("/research/{$research->id}", [
        'workflow_action' => 'staff_save',
        'research_title' => $research->research_title,
        'program_id' => $research->program_id,
        'available_in_main_library' => true,
        'available_in_cic_library' => true,
    ])->assertSessionHasErrors(['available_in_main_library', 'available_in_cic_library']);

    expect($research->refresh()->available_in_main_library)->toBeFalse()
        ->and($research->available_in_cic_library)->toBeFalse();
});

test('librarian can edit the full research record and catalog metadata', function () {
    $program = Program::factory()->create();
    $adviser = makeFaculty('LIB-EDIT-ADV-' . uniqid());
    $research = Research::factory()->posted()->create([
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'research_title' => 'Before librarian edit',
        'hardbound_location' => 'Shelf A',
        'available_in_main_library' => false,
        'available_in_cic_library' => false,
    ]);
    $researcher = $research->researchers()->create([
        'first_name' => 'Ana',
        'last_name' => 'Cruz',
        'email' => null,
    ]);
    $research->metadataValues()->create([
        'term' => 'subject',
        'value' => 'Repositories',
    ]);

    $librarian = User::factory()->create();
    $librarianRole = Role::firstOrCreate(['name' => 'Librarian'], ['description' => 'Librarian']);
    $librarian->roles()->sync([$librarianRole->id]);
    $this->actingAs($librarian)->withSession(['active_role' => 'Librarian']);

    $this->get("/librarian/research/{$research->id}/metadata")
        ->assertRedirect(route('librarian.research.index', ['edit' => $research->id]));
    $this->get('/librarian/research?edit=' . $research->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('editResearchId', $research->id));

    $this->getJson("/research/{$research->id}/edit-data")
        ->assertOk()
        ->assertJsonPath('data.metadata_values.0.term', 'subject');

    $this->put("/research/{$research->id}", [
        'research_title' => 'After librarian edit',
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'completed_month' => 5,
        'completed_year' => 2025,
        'research_abstract' => 'The core abstract remains authoritative.',
        'researchers' => [[
            'id' => $researcher->id,
            'first_name' => 'Ana',
            'last_name' => 'Cruz',
        ]],
        'keywords' => ['Repository systems'],
        'panelists' => [],
        'agendas' => [],
        'sdgs' => [],
        'srigs' => [],
        'metadata' => [
            ['term' => 'subject', 'value' => 'Controlled subject', 'scheme' => 'Example vocabulary'],
            ['term' => 'description', 'value' => 'Additional catalog note'],
        ],
        'hardbound_location' => 'Shelf B',
        'available_in_main_library' => true,
        'available_in_cic_library' => true,
        'manuscript_unavailable' => false,
    ])->assertSessionHasNoErrors();

    $research->refresh();
    expect($research->research_title)->toBe('After librarian edit')
        ->and($research->research_abstract)->toBe('The core abstract remains authoritative.')
        ->and($research->hardbound_location)->toBe('Shelf B')
        ->and($research->available_in_main_library)->toBeTrue()
        ->and($research->available_in_cic_library)->toBeTrue()
        ->and($research->metadataValues()->orderBy('term')->pluck('term')->all())->toBe(['description', 'subject'])
        ->and($research->metadataValues()->where('term', 'description')->value('value'))->toBe('Additional catalog note')
        ->and($research->metadataValues()->whereIn('term', ['title', 'creator', 'date'])->count())->toBe(0);
});

test('staff upload reports a duplicate researcher email on the matching email field', function () {
    ['research' => $existingResearch] = seedManageResearchFixtures();
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->from('/staff/research')->post('/research', [
        'research_title' => 'Duplicate Researcher Email Upload',
        'program_id' => $existingResearch->program_id,
        'completed_year' => now()->year,
        'research_abstract' => 'Testing the duplicate researcher email validation message.',
        'researchers' => [[
            'first_name' => 'Duplicate',
            'last_name' => 'Researcher',
            'email' => 'jd@usep.edu.ph',
        ]],
        'keywords' => ['DuplicateEmailValidation'],
    ])->assertSessionHasErrors([
        'researchers.0.email' => 'This email is already used by another researcher.',
    ]);
});

test('mciis staff with faculty role uploads research and honors selected adviser', function () {
    $program = Program::factory()->create(['name' => 'BS Computer Science', 'code' => 'BSCS']);
    $selectedAdviser = makeFaculty('UPLOAD-ADV-' . uniqid());
    $staffFacultyRecord = makeFaculty('STAFFFAC-' . uniqid());

    $staff = User::factory()->create([
        'faculty_profile_completed' => true,
        'faculty_id' => $staffFacultyRecord->faculty_id,
    ]);

    $roleStaff = Role::firstOrCreate(['name' => 'MCIIS Staff'], ['description' => 'MCIIS Staff']);
    $roleFaculty = Role::firstOrCreate(['name' => 'Faculty'], ['description' => 'Faculty']);
    $staff->roles()->sync([$roleStaff->id, $roleFaculty->id]);

    $response = $this->actingAs($staff)->from('/staff/research')->post('/research', [
        'research_title' => 'Dual Role Research',
        'program_id' => $program->id,
        'research_adviser' => $selectedAdviser->id,
        'completed_year' => 2025,
        'research_abstract' => 'Testing dual-role upload behavior.',
        'researchers' => [
            ['first_name' => 'Dual', 'last_name' => 'Role', 'email' => 'dual@usep.edu.ph'],
        ],
        'keywords' => ['DualRoleKeyword'],
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research = Research::where('research_title', 'Dual Role Research')->firstOrFail();
    expect($research->research_adviser)->toBe($selectedAdviser->id);
    expect($research->uploaded_by)->toBe($staff->id);
});

test('upload requires the core fields', function () {
    $staff = User::factory()->asMCIISStaff()->create();

    $this->actingAs($staff)->post('/research', ['workflow_action' => 'post'])
        ->assertSessionHasErrors([
            'research_title',
            'research_adviser',
            'program_id',
            'completed_month',
            'completed_year',
            'research_abstract',
            'research_manuscript',
            'researchers',
            'keywords',
            'panelists',
            'agendas',
            'sdgs',
            'srigs',
        ]);
});

test('staff can update research via method-spoofed post with a new file while keeping the manuscript intact', function () {
    \Illuminate\Support\Facades\Storage::fake('private');
    ['research' => $research] = seedManageResearchFixtures();
    $existingManuscript = \Illuminate\Http\UploadedFile::fake()->create('existing-manuscript.pdf', 100, 'application/pdf')
        ->store('research/manuscripts', 'private');
    $research->update(['research_manuscript' => $existingManuscript]);
    $existingResearcher = $research->researchers()->where('email', 'jd@usep.edu.ph')->firstOrFail();
    $staff = User::factory()->asMCIISStaff()->create();

    $response = $this->actingAs($staff)->from('/staff/research')->post("/research/{$research->id}", [
        '_method' => 'put',
        'research_title' => 'Only Title Changed',
        'program_id' => $research->program_id,
        'research_adviser' => $research->research_adviser,
        'completed_year' => $research->completed_year,
        'research_abstract' => $research->research_abstract,
        'researchers' => [
            ['id' => $existingResearcher->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jd@usep.edu.ph'],
        ],
        'keywords' => ['ExistingKeyword'],
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect('/staff/research');

    $research->refresh();
    expect($research->research_title)->toBe('Only Title Changed');
    expect($research->research_manuscript)->toBe($existingManuscript);
    \Illuminate\Support\Facades\Storage::disk('private')->assertExists($research->research_manuscript);
});
