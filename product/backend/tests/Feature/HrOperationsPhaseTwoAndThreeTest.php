<?php

namespace Tests\Feature;

use App\Models\HrCandidate;
use App\Models\HrChecklist;
use App\Models\HrDocumentTemplate;
use App\Models\HrEmployeeProfile;
use App\Models\HrIssuedDocument;
use App\Models\HrJobPosting;
use App\Models\HrResignation;
use App\Models\IdCard;
use App\Models\User;
use Database\Seeders\ApriloInfotechHrDemoSeeder;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrOperationsPhaseTwoAndThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApriloInfotechHrDemoSeeder::class);
    }

    public function test_aprilo_infotech_hr_demo_seeder_and_vue_bootstrap_api(): void
    {
        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();

        $response = $this->actingAs($hrAdmin)
            ->getJson(route('admin.hr.api.bootstrap'))
            ->assertOk()
            ->json();

        $this->assertEquals('Aprilo Infotech', $response['organization']['name']);
        $this->assertGreaterThanOrEqual(8, count($response['employees']));
        $this->assertGreaterThanOrEqual(4, count($response['departments']));
        $this->assertGreaterThanOrEqual(2, count($response['jobs']));
        $this->assertGreaterThanOrEqual(3, count($response['candidates']));
        $this->assertGreaterThanOrEqual(4, count($response['templates']));
        $this->assertGreaterThanOrEqual(2, count($response['checklists']));
    }

    public function test_hiring_ats_ai_scoring_and_one_click_hire_to_onboarding(): void
    {
        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $job = HrJobPosting::where('organization_id', $hrAdmin->organization_id)
            ->where('slug', 'senior-laravel-vue-engineer')
            ->firstOrFail();

        // Add candidate -> auto AI fit scored
        $create = $this->actingAs($hrAdmin)
            ->postJson(route('admin.hr.api.candidates.store'), [
                'job_posting_id' => $job->id,
                'name' => 'Vikram Deshmukh',
                'email' => 'vikram.d@example.com',
                'experience_years' => 4,
                'resume_text' => 'Senior developer skilled in Laravel, Vue.js, MySQL, REST API, and Tailwind CSS.',
            ])
            ->assertCreated()
            ->json();

        $this->assertGreaterThanOrEqual(80, $create['ai_match_score']);

        $candidate = HrCandidate::findOrFail($create['id']);

        // 1-click Hire & Start Onboarding
        $hire = $this->actingAs($hrAdmin)
            ->postJson(route('admin.hr.api.candidates.hire', $candidate->id))
            ->assertOk()
            ->json();

        $this->assertNotEmpty($hire['employee_id']);

        $newUser = User::where('email', 'vikram.d@example.com')->firstOrFail();
        $this->assertEquals('hired', $candidate->fresh()->stage);
        $this->assertTrue(
            HrChecklist::where('user_id', $newUser->id)->where('type', 'onboarding')->exists()
        );
    }

    public function test_letter_generation_checklist_completion_and_offboarding_suspends_id_card(): void
    {
        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $employee = User::where('email', 'rohit.dev@apriloinfotech.com')->firstOrFail();
        $template = HrDocumentTemplate::where('organization_id', $hrAdmin->organization_id)
            ->where('slug', 'salary-certificate')
            ->firstOrFail();

        // Issue official letter & verify printable letterhead view
        $issued = $this->actingAs($hrAdmin)
            ->postJson(route('admin.hr.api.documents.issue'), [
                'user_id' => $employee->id,
                'template_id' => $template->id,
            ])
            ->assertCreated()
            ->json();

        $doc = HrIssuedDocument::where('reference_number', $issued['reference_number'])->firstOrFail();
        $this->actingAs($hrAdmin)
            ->get(route('admin.hr.api.documents.print', $doc->id))
            ->assertOk()
            ->assertSee('Rohit Verma')
            ->assertSee($doc->reference_number);

        // Complete existing resignation -> marks exited & suspends ID card
        $resignation = HrResignation::where('organization_id', $hrAdmin->organization_id)->firstOrFail();
        $this->actingAs($hrAdmin)
            ->patchJson(route('admin.hr.api.resignations.update', $resignation->id), [
                'status' => 'completed',
                'fnf_status' => 'settled',
                'exit_interview_notes' => 'Smooth handover completed.',
            ])
            ->assertOk();

        $this->assertEquals('exited', HrEmployeeProfile::where('user_id', $resignation->user_id)->value('employment_status'));
        $this->assertEquals('suspended', IdCard::where('user_id', $resignation->user_id)->value('status'));
    }
}
