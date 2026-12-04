<?php

use App\Enums\ResearchStatus;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Research;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('browse only shows posted research items', function () {
    $program = Program::factory()->create();
    $adviser = Faculty::create([
        'faculty_id' => 'ADV-VIS-1',
        'first_name' => 'Visible',
        'last_name' => 'Adviser',
    ]);

    $posted = Research::factory()->posted()->create([
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'research_title' => 'Visible Posted Study',
        'completed_year' => now()->year,
    ]);

    Research::factory()->draft()->create([
        'program_id' => $program->id,
        'research_adviser' => $adviser->id,
        'research_title' => 'Hidden Draft Study',
    ]);

    $response = $this->get('/browse');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('researches.data', 1)
            ->where('researches.data.0.research_title', $posted->research_title)
        );
});

test('browse search matches subject metadata but not other catalog metadata', function () {
    $subjectMatch = Research::factory()->posted()->create([
        'research_title' => 'Unrelated Research Title',
        'research_abstract' => 'An unrelated abstract.',
    ]);
    $subjectMatch->metadataValues()->create([
        'term' => 'subject',
        'value' => 'Community Health Equity',
    ]);

    $otherMetadataMatch = Research::factory()->posted()->create([
        'research_title' => 'Another Unrelated Research Title',
        'research_abstract' => 'Another unrelated abstract.',
    ]);
    $otherMetadataMatch->metadataValues()->create([
        'term' => 'description',
        'value' => 'Community Health Equity',
    ]);

    $this->get('/browse?search=community%20health')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('researches.data', 1)
            ->where('researches.data.0.id', $subjectMatch->id)
        );
});

test('search suggestions include subject metadata from posted research', function () {
    $research = Research::factory()->posted()->create([
        'research_title' => 'Unrelated Research Title',
    ]);
    $research->metadataValues()->create([
        'term' => 'subject',
        'value' => 'Community Health Equity',
    ]);

    $this->getJson('/api/search-suggestions?q=community%20health')
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Community Health Equity (Subject)',
            'type' => 'subject',
        ]);
});

test('posted research details endpoint returns core data without duplicate metadata rows', function () {
    $research = Research::factory()->posted()->create([
        'research_title' => 'Posted Details Payload',
        'hardbound_location' => 'Library shelf A',
        'available_in_main_library' => true,
        'available_in_cic_library' => false,
    ]);
    $this->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.id', $research->id)
        ->assertJsonPath('data.research_title', 'Posted Details Payload')
        ->assertJsonPath('data.status', ResearchStatus::POSTED->value)
        ->assertJsonPath('data.metadata_values', [])
        ->assertJsonPath('data.hardbound_location', 'Library shelf A')
        ->assertJsonPath('data.available_in_main_library', true)
        ->assertJsonPath('data.available_in_cic_library', false)
        ->assertJsonPath('data.has_manuscript', false)
        ->assertJsonPath('data.can_view_activity', false)
        ->assertJsonMissingPath('data.research_manuscript');
});

test('full manuscript URL is returned only to faculty, staff, and librarians', function () {
    $research = Research::factory()->posted()->create([
        'research_manuscript_url' => 'https://repository.example.org/full-manuscript',
        'available_in_main_library' => true,
        'available_in_cic_library' => true,
    ]);

    $this->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.available_in_main_library', true)
        ->assertJsonPath('data.available_in_cic_library', true)
        ->assertJsonMissingPath('data.research_manuscript_url');

    $student = User::factory()->asStudent()->create([
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
    ]);
    $this->actingAs($student)
        ->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.available_in_main_library', true)
        ->assertJsonPath('data.available_in_cic_library', true)
        ->assertJsonMissingPath('data.research_manuscript_url');

    $facultyProfile = Faculty::create([
        'faculty_id' => 'FAC-URL-' . uniqid(),
        'first_name' => 'Link',
        'last_name' => 'Viewer',
    ]);
    $faculty = User::factory()->asFaculty()->create([
        'faculty_profile_completed' => true,
        'faculty_id' => $facultyProfile->faculty_id,
    ]);
    $staff = User::factory()->asMCIISStaff()->create();
    $librarian = User::factory()->create();
    $librarianRole = Role::firstOrCreate(['name' => 'Librarian'], ['description' => 'Librarian']);
    $librarian->roles()->sync([$librarianRole->id]);

    foreach ([$faculty, $staff, $librarian] as $authorizedUser) {
        $this->actingAs($authorizedUser)
            ->getJson("/research/{$research->id}/details")
            ->assertOk()
            ->assertJsonPath('data.research_manuscript_url', 'https://repository.example.org/full-manuscript');
    }
});

test('staff research details payload exposes the real non-public workflow status', function () {
    $staff = User::factory()->asMCIISStaff()->create();
    $research = Research::factory()->create(['status' => ResearchStatus::DRAFT]);

    $this->actingAs($staff)->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.status', ResearchStatus::DRAFT->value)
        ->assertJsonPath('data.can_view_activity', true);
});

test('students cannot view non-posted research even when linked as a researcher', function () {
    $student = User::factory()->asStudent()->create([
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
    ]);

    foreach ([ResearchStatus::DRAFT, ResearchStatus::ARCHIVED] as $status) {
        $research = Research::factory()->create([
            'status' => $status,
            'research_title' => "Hidden {$status->value} Research",
        ]);
        $research->researchers()->create([
            'user_id' => $student->id,
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'email' => $student->email,
        ]);

        $this->actingAs($student)
            ->get("/research/{$research->id}/details")
            ->assertForbidden();
    }
});

test('student my researches only includes posted linked research', function () {
    $student = User::factory()->asStudent()->create([
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
    ]);

    foreach ([ResearchStatus::DRAFT, ResearchStatus::POSTED] as $status) {
        $research = Research::factory()->create([
            'status' => $status,
            'research_title' => "Linked {$status->value} Research",
        ]);
        $research->researchers()->create([
            'user_id' => $student->id,
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'email' => $student->email,
        ]);
    }

    $this->actingAs($student)->get('/student/my-researches')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('researches', 1)
            ->where('researches.0.status', ResearchStatus::POSTED->value)
        );
});

test('download permission in research details follows the active role', function () {
    $research = Research::factory()->posted()->create([
        'program_id' => Program::factory()->create()->id,
    ]);
    $user = User::factory()->asStudent()->create([
        'student_access_approved' => true,
        'student_access_approved_at' => now(),
        'faculty_profile_completed' => true,
    ]);
    $facultyRole = Role::firstOrCreate(['name' => 'Faculty'], ['description' => 'Faculty']);
    $user->roles()->syncWithoutDetaching([$facultyRole->id]);

    $this->actingAs($user)
        ->withSession(['active_role' => 'Student'])
        ->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.can_download_files', false)
        ->assertJsonPath('data.can_view_activity', true);

    $this->actingAs($user)
        ->withSession(['active_role' => 'Faculty'])
        ->getJson("/research/{$research->id}/details")
        ->assertOk()
        ->assertJsonPath('data.can_download_files', true);
});
