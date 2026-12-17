<?php

namespace Tests\Feature;

use App\Models\HrCandidate;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\ApriloInfotechPortalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HrCandidateAuthPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_reuses_single_org_and_candidate_password_generation_login_update_and_reset(): void
    {
        // Pre-create Aprilo Infotech org to prove seeder NEVER duplicates it
        $existingOrg = Organization::query()->create([
            'name' => 'Aprilo Infotech',
            'email' => 'contact@apriloinfotech.com',
        ]);

        $this->seed(ApriloInfotechPortalDemoSeeder::class);

        $this->assertSame(1, Organization::query()->where('name', 'Aprilo Infotech')->count());
        $hrAdmin = User::query()->where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $this->assertSame($existingOrg->id, $hrAdmin->organization_id);

        $candidate = HrCandidate::query()->where('email', 'candidate@apriloinfotech.com')->firstOrFail();

        // 1. HR generates a new temporary password for the candidate
        $genRes = $this->actingAs($hrAdmin)
            ->postJson("/api/v1/hr/candidates/{$candidate->id}/generate-password")
            ->assertOk()
            ->assertJsonPath('data.candidate_email', 'candidate@apriloinfotech.com')
            ->assertJsonPath('data.must_change_password', true);

        $tempPassword = $genRes->json('data.temporary_password');
        $this->assertNotEmpty($tempPassword);

        // 2. Candidate logs in with HR-generated temporary password
        $this->post('/org/aprilo-infotech/candidate/login', [
            'email' => 'candidate@apriloinfotech.com',
            'password' => $tempPassword,
        ])->assertRedirect('/org/aprilo-infotech/candidate');

        $this->get('/org/aprilo-infotech/candidate')
            ->assertOk()
            ->assertSee('Aarav Sharma')
            ->assertSee('Technical System Design Round');

        // 3. Candidate updates password from inside Candidate Portal
        $this->post('/org/aprilo-infotech/candidate/update-password', [
            'current_password' => $tempPassword,
            'new_password' => 'MyNewSecure@2026',
            'new_password_confirmation' => 'MyNewSecure@2026',
        ])->assertRedirect('/org/aprilo-infotech/candidate');

        $candidate->refresh();
        $this->assertFalse($candidate->portal_must_change_password);
        $this->assertTrue(Hash::check('MyNewSecure@2026', $candidate->portal_password));

        // 4. Candidate logs out and uses Forgot / Reset Password flow
        $this->post('/org/aprilo-infotech/candidate/logout')->assertRedirect('/org/aprilo-infotech');

        $forgotRes = $this->post('/org/aprilo-infotech/candidate/forgot-password', [
            'email' => 'candidate@apriloinfotech.com',
        ])->assertSessionHas('candidate_reset_link');

        $resetUrl = $forgotRes->getSession()->get('candidate_reset_link');
        $token = basename((string) parse_url($resetUrl, PHP_URL_PATH));

        $this->get("/org/aprilo-infotech/candidate/reset-password/{$token}")
            ->assertOk()
            ->assertSee('Reset Candidate Password');

        $this->post('/org/aprilo-infotech/candidate/reset-password', [
            'token' => $token,
            'new_password' => 'ResetPass@2026',
            'new_password_confirmation' => 'ResetPass@2026',
        ])->assertRedirect('/org/aprilo-infotech');

        $this->assertTrue(Hash::check('ResetPass@2026', $candidate->fresh()->portal_password));

        // 5. Candidate logs in with the newly reset password
        $this->post('/org/aprilo-infotech/candidate/login', [
            'email' => 'candidate@apriloinfotech.com',
            'password' => 'ResetPass@2026',
        ])->assertRedirect('/org/aprilo-infotech/candidate');
    }
}
