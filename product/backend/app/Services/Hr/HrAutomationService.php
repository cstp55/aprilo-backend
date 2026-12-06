<?php

namespace App\Services\Hr;

use App\Models\HrCandidate;
use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Models\HrDocumentTemplate;
use App\Models\HrEmployeeProfile;
use App\Models\HrIssuedDocument;
use App\Models\HrJobPosting;
use App\Models\HrResignation;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class HrAutomationService
{
    public function __construct(
        private readonly HrOperationsService $hrOps
    ) {}

    /**
     * @return Collection<int, HrDocumentTemplate>
     */
    public function ensureDefaultDocumentTemplates(Organization $organization): Collection
    {
        $existing = HrDocumentTemplate::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $defaults = [
            [
                'name' => 'Employment Offer Letter',
                'slug' => 'offer-letter',
                'category' => 'offer',
                'subject' => 'Offer of Employment — {{designation}} at {{organization_name}}',
                'body_html' => '<p>Date: {{current_date}}</p><p>Dear <strong>{{employee_name}}</strong>,</p><p>We are pleased to offer you the position of <strong>{{designation}}</strong> in the <strong>{{department}}</strong> department at <strong>{{organization_name}}</strong>, effective <strong>{{joining_date}}</strong>.</p><p>Please review and sign this offer letter to initiate your pre-boarding checklist.</p><p>Warm regards,<br><strong>HR Operations, {{organization_name}}</strong></p>',
            ],
            [
                'name' => 'No Objection Certificate (NOC)',
                'slug' => 'noc-letter',
                'category' => 'noc',
                'subject' => 'No Objection Certificate — {{employee_name}} ({{employee_id}})',
                'body_html' => '<p>Date: {{current_date}}</p><p><strong>To Whom It May Concern,</strong></p><p>This is to certify that <strong>{{employee_name}}</strong> (Employee ID: <strong>{{employee_id}}</strong>) is a full-time employee of <strong>{{organization_name}}</strong> serving as <strong>{{designation}}</strong> since <strong>{{joining_date}}</strong>.</p><p>The company has no objection to their application for official, travel, or residential verification purposes.</p><p>Sincerely,<br><strong>Authorized Signatory, {{organization_name}}</strong></p>',
            ],
            [
                'name' => 'Salary & Employment Verification',
                'slug' => 'salary-certificate',
                'category' => 'salary_certificate',
                'subject' => 'Employment & Salary Verification — {{employee_name}}',
                'body_html' => '<p>Date: {{current_date}}</p><p><strong>To Whom It May Concern,</strong></p><p>This letter confirms that <strong>{{employee_name}}</strong> (Employee ID: <strong>{{employee_id}}</strong>) is actively employed with <strong>{{organization_name}}</strong> as <strong>{{designation}}</strong> in the <strong>{{department}}</strong> team since <strong>{{joining_date}}</strong>.</p><p>This certificate is issued upon the employee\'s request for banking/financial verification.</p><p>Regards,<br><strong>HR & Payroll, {{organization_name}}</strong></p>',
            ],
            [
                'name' => 'Experience & Relieving Letter',
                'slug' => 'relieving-experience-letter',
                'category' => 'relieving',
                'subject' => 'Experience & Relieving Letter — {{employee_name}}',
                'body_html' => '<p>Date: {{current_date}}</p><p>Dear <strong>{{employee_name}}</strong>,</p><p>This certifies that <strong>{{employee_name}}</strong> (Employee ID: <strong>{{employee_id}}</strong>) was employed with <strong>{{organization_name}}</strong> from <strong>{{joining_date}}</strong> to <strong>{{last_working_day}}</strong> as <strong>{{designation}}</strong> ({{department}}).</p><p>All clearance formalities have been completed and they are relieved from duties effective close of business on <strong>{{last_working_day}}</strong>. We wish them every success ahead.</p><p>Best regards,<br><strong>HR Operations, {{organization_name}}</strong></p>',
            ],
        ];

        foreach ($defaults as $tpl) {
            HrDocumentTemplate::firstOrCreate(
                ['organization_id' => $organization->id, 'slug' => $tpl['slug']],
                array_merge($tpl, ['is_active' => true])
            );
        }

        return HrDocumentTemplate::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get();
    }

    public function startChecklist(
        Organization $organization,
        User $employee,
        string $type,
        User $initiator,
        ?string $targetDate = null
    ): HrChecklist {
        $isOffboarding = $type === 'offboarding';

        $checklist = HrChecklist::create([
            'organization_id' => $organization->id,
            'user_id' => $employee->id,
            'type' => $isOffboarding ? 'offboarding' : 'onboarding',
            'title' => $isOffboarding
                ? "Offboarding & Clearance — {$employee->name}"
                : "New Joiner Onboarding — {$employee->name}",
            'status' => 'in_progress',
            'target_date' => $targetDate ?? now()->addDays($isOffboarding ? 30 : 7)->toDateString(),
            'initiated_by' => $initiator->id,
        ]);

        $tasks = $isOffboarding
            ? [
                ['title' => 'Confirm Last Working Day & notice period', 'owner_team' => 'hr', 'rule' => 'human_evidence_required'],
                ['title' => 'Complete project & knowledge handover', 'owner_team' => 'manager', 'rule' => 'human_evidence_required'],
                ['title' => 'Collect laptop, charger & physical access badge', 'owner_team' => 'it', 'rule' => 'human_evidence_required'],
                ['title' => 'Revoke corporate email, VPN & Git/cloud access', 'owner_team' => 'it', 'rule' => 'human_evidence_required'],
                ['title' => 'Verify Full & Final (FnF) dues & reimbursements', 'owner_team' => 'finance', 'rule' => 'human_evidence_required'],
                ['title' => 'Conduct exit interview & issue Relieving Letter', 'owner_team' => 'hr', 'rule' => 'human_evidence_required'],
            ]
            : [
                ['title' => 'Verify PAN Card eKYC (Format + HR/NSDL Sign-off)', 'owner_team' => 'hr', 'rule' => 'kyc_pan_verified'],
                ['title' => 'Verify Aadhaar eKYC (Masked + HR/UIDAI Sign-off)', 'owner_team' => 'hr', 'rule' => 'kyc_aadhaar_verified'],
                ['title' => 'Issue signed Offer / Appointment Letter', 'owner_team' => 'hr', 'rule' => 'offer_letter_issued'],
                ['title' => 'Provision corporate email, Slack/Teams & Git access', 'owner_team' => 'it', 'rule' => 'human_evidence_required'],
                ['title' => 'Issue Active Digital Employee ID Card', 'owner_team' => 'hr', 'rule' => 'id_card_active'],
                ['title' => 'Complete Week-1 manager orientation & laptop handover', 'owner_team' => 'manager', 'rule' => 'human_evidence_required'],
            ];

        foreach ($tasks as $index => $task) {
            HrChecklistItem::create([
                'checklist_id' => $checklist->id,
                'title' => $task['title'],
                'owner_team' => $task['owner_team'],
                'verification_rule' => $task['rule'],
                'is_completed' => false,
                'status' => 'pending',
                'sort_order' => $index + 1,
            ]);
        }

        return $checklist->load(['user.hrProfile.department', 'items']);
    }

    public function toggleChecklistItem(HrChecklistItem $item, User $actor): HrChecklist
    {
        $nextState = ! $item->is_completed;
        $item->update([
            'is_completed' => $nextState,
            'completed_by' => $nextState ? $actor->id : null,
            'completed_at' => $nextState ? now() : null,
        ]);

        $checklist = $item->checklist()->with('items')->firstOrFail();
        $allDone = $checklist->items->isNotEmpty() && $checklist->items->every(fn ($i) => $i->is_completed);

        $checklist->update([
            'status' => $allDone ? 'completed' : 'in_progress',
            'completed_at' => $allDone ? now() : null,
        ]);

        return $checklist->load(['user.hrProfile.department', 'items']);
    }

    public function issueDocument(
        Organization $organization,
        HrDocumentTemplate $template,
        User $employee,
        User $issuer
    ): HrIssuedDocument {
        $employee->loadMissing(['hrProfile.department']);
        $resignation = HrResignation::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $employee->id)
            ->latest()
            ->first();

        $replacements = [
            '{{employee_name}}' => e($employee->name),
            '{{employee_id}}' => e($employee->employee_id ?: 'N/A'),
            '{{designation}}' => e($employee->hrProfile?->designation ?: 'Team Member'),
            '{{department}}' => e($employee->hrProfile?->department?->name ?: 'General'),
            '{{joining_date}}' => e($employee->hrProfile?->joining_date?->format('F d, Y') ?? $employee->created_at->format('F d, Y')),
            '{{last_working_day}}' => e($resignation?->last_working_day?->format('F d, Y') ?? now()->format('F d, Y')),
            '{{organization_name}}' => e($organization->name),
            '{{current_date}}' => now()->format('F d, Y'),
        ];

        $rendered = str_replace(array_keys($replacements), array_values($replacements), $template->body_html);
        $title = str_replace(array_keys($replacements), array_values($replacements), $template->subject);

        $year = now()->format('Y');
        $count = HrIssuedDocument::query()->where('organization_id', $organization->id)->count() + 1;
        do {
            $ref = sprintf('LTR-%s-%04d', $year, $count);
            $exists = HrIssuedDocument::query()->where('reference_number', $ref)->exists();
            $count++;
        } while ($exists);

        return HrIssuedDocument::create([
            'organization_id' => $organization->id,
            'user_id' => $employee->id,
            'template_id' => $template->id,
            'reference_number' => $ref,
            'title' => strip_tags($title),
            'rendered_html' => $rendered,
            'issued_by' => $issuer->id,
            'issued_at' => now(),
        ]);
    }

    /**
     * Deterministic AI-assisted candidate fit scoring against Job Posting requirements.
     *
     * @return array{score: int, summary: string}
     */
    public function scoreCandidateFit(HrJobPosting $job, HrCandidate $candidate): array
    {
        $skills = collect($job->skills_required ?? [])
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->values();

        $corpus = Str::lower(implode(' ', [
            $candidate->resume_text ?? '',
            $candidate->current_company ?? '',
            $candidate->notes ?? '',
        ]));

        $matched = [];
        $missing = [];
        foreach ($skills as $skill) {
            if (Str::contains($corpus, Str::lower($skill))) {
                $matched[] = $skill;
            } else {
                $missing[] = $skill;
            }
        }

        $skillScore = $skills->isNotEmpty()
            ? (int) round((count($matched) / $skills->count()) * 70)
            : 45;

        $expScore = 15;
        if ($candidate->experience_years !== null) {
            $expScore = $candidate->experience_years >= 2 ? 25 : 15;
        }

        $resumeBonus = strlen(trim((string) $candidate->resume_text)) > 40 ? 5 : 0;
        $score = min(98, max(25, $skillScore + $expScore + $resumeBonus));

        $parts = [];
        if (! empty($matched)) {
            $parts[] = 'Matched skills: ' . implode(', ', $matched);
        }
        if (! empty($missing)) {
            $parts[] = 'Verify in interview: ' . implode(', ', array_slice($missing, 0, 4));
        }
        if ($candidate->experience_years !== null) {
            $parts[] = "{$candidate->experience_years} yrs experience";
        }

        return [
            'score' => $score,
            'summary' => implode(' | ', $parts) ?: 'Baseline profile reviewed; proceed with screening call.',
        ];
    }

    public function convertCandidateToEmployee(HrCandidate $candidate, User $actor): User
    {
        $job = $candidate->jobPosting;
        $org = $candidate->organization;
        $employeeRole = Role::query()->where('slug', 'employee')->first();

        $count = User::query()->where('organization_id', $org->id)->count() + 1;
        do {
            $empId = sprintf('EMP-%s-%03d', now()->format('Y'), $count);
            $exists = User::query()->where('employee_id', $empId)->exists();
            $count++;
        } while ($exists);

        $user = User::firstOrCreate(
            ['email' => $candidate->email],
            [
                'organization_id' => $org->id,
                'role_id' => $employeeRole?->id,
                'name' => $candidate->name,
                'phone' => $candidate->phone,
                'employee_id' => $empId,
                'password' => Hash::make('Welcome@123'),
                'role' => 'employee',
                'status' => 'active',
            ]
        );

        HrEmployeeProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'organization_id' => $org->id,
                'department_id' => $job?->department_id,
                'designation' => $job?->title ?? 'Associate',
                'employment_type' => $job?->employment_type ?? 'full_time',
                'work_mode' => $job?->work_mode ?? 'hybrid',
                'work_location' => $job?->location,
                'joining_date' => now()->toDateString(),
                'employment_status' => 'probation',
            ]
        );

        $this->hrOps->ensureUserLeaveBalances($org, $user);
        $this->startChecklist($org, $user, 'onboarding', $actor);

        $candidate->update(['stage' => 'hired']);

        return $user;
    }
}
