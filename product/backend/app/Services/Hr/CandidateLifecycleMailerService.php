<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrJobPosting;
use App\Models\HrOrganizationSetting;
use App\Models\Organization;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Automated Candidate Lifecycle Email Service.
 *
 * Sends branded, empathetic emails at every recruitment milestone:
 * 1. Application received (warm acknowledgement when AI fit >= 50%)
 * 2. AI skills-mismatch / unfit (kind, respectful email keeping candidate for future roles)
 * 3. Every pipeline stage transition (Shortlisted, Interview Scheduled, Technical/HR Interview,
 *    Offer Sent, Hired, Rejected).
 */
class CandidateLifecycleMailerService
{
    public function sendApplicationOutcomeEmail(
        Organization $org,
        HrCandidate $candidate,
        HrJobPosting $job,
        ?int $aiMatchScore = null
    ): bool {
        if (empty($candidate->email)) {
            return false;
        }

        $brand = HrOrganizationSetting::query()->where('organization_id', $org->id)->first();
        $companyName = $brand?->company_display_name ?: $org->name;
        $primaryColor = $brand?->primary_color ?: '#059669';
        $isUnfit = $aiMatchScore !== null && $aiMatchScore < 50;

        if ($isUnfit) {
            $subject = "Thank you for applying to {$job->title} at {$companyName}";
            $headline = 'Thank you for your interest in joining us';
            $body = "Hi {$candidate->name},\n\n"
                . "Thank you for taking the time to apply for the {$job->title} role at {$companyName}. We truly appreciate your interest in our team.\n\n"
                . "After an initial review of your profile against the specific technical requirements for this opening, unfortunately your current skills did not closely match what we are looking for at this moment.\n\n"
                . "Please don't be discouraged — we have saved your profile in our talent community and will gladly consider you for future roles that better align with your strengths and experience.\n\n"
                . "Wishing you all the very best in your career search.\n\n"
                . "Warm regards,\n"
                . "Talent Acquisition Team, {$companyName}";
        } else {
            $subject = "Application Received — {$job->title} at {$companyName}";
            $headline = 'Congratulations! Your application has been received';
            $body = "Hi {$candidate->name},\n\n"
                . "Congratulations! We have successfully received your application for the {$job->title} position at {$companyName}.\n\n"
                . "Our hiring team is currently reviewing your profile and experience. If your background aligns with the next round requirements, a recruiter will contact you shortly with interview details.\n\n"
                . "Thank you for considering {$companyName} for the next chapter of your career.\n\n"
                . "Best regards,\n"
                . "Talent Acquisition Team, {$companyName}";
        }

        return $this->deliverHtmlEmail($candidate->email, $subject, $companyName, $primaryColor, $headline, $body);
    }

    public function sendStageTransitionEmail(HrApplication $application, string $toStage): bool
    {
        $application->loadMissing(['candidate', 'jobPosting', 'organization']);
        $candidate = $application->candidate;
        $job = $application->jobPosting;
        $org = $application->organization;

        if (! $candidate || empty($candidate->email) || ! $job || ! $org) {
            return false;
        }

        $brand = HrOrganizationSetting::query()->where('organization_id', $org->id)->first();
        $companyName = $brand?->company_display_name ?: $org->name;
        $primaryColor = $brand?->primary_color ?: '#059669';

        $templates = [
            'screening' => [
                'subject' => "Application Under Review — {$job->title} at {$companyName}",
                'headline' => 'Your application is under active review',
                'body' => "Hi {$candidate->name},\n\nYour application for {$job->title} at {$companyName} is now in our screening stage. Our HR team will update you shortly on next steps.\n\nBest regards,\n{$companyName} HR Team",
            ],
            'shortlisted' => [
                'subject' => "Shortlisted! {$job->title} at {$companyName}",
                'headline' => 'Great news — you have been shortlisted',
                'body' => "Hi {$candidate->name},\n\nCongratulations! Your profile has been shortlisted for the {$job->title} role at {$companyName}. Our recruitment team will reach out shortly to coordinate your interview schedule.\n\nBest regards,\n{$companyName} HR Team",
            ],
            'interview_scheduled' => [
                'subject' => "Interview Scheduled — {$job->title} at {$companyName}",
                'headline' => 'Your interview has been scheduled',
                'body' => "Hi {$candidate->name},\n\nWe are excited to move forward with your interview for {$job->title} at {$companyName}. Please watch your inbox for the calendar invite and meeting link from our recruiting coordinator.\n\nBest of luck!\n{$companyName} HR Team",
            ],
            'technical_interview' => [
                'subject' => "Technical Interview Stage — {$job->title} at {$companyName}",
                'headline' => 'Moving to Technical Interview',
                'body' => "Hi {$candidate->name},\n\nYou have advanced to the Technical Interview stage for {$job->title} at {$companyName}. Our engineering panel looks forward to speaking with you.\n\nBest regards,\n{$companyName} HR Team",
            ],
            'hr_interview' => [
                'subject' => "HR Discussion Stage — {$job->title} at {$companyName}",
                'headline' => 'Moving to Final HR Discussion',
                'body' => "Hi {$candidate->name},\n\nGreat progress! You have advanced to the HR discussion round for {$job->title} at {$companyName}. We will connect with you shortly.\n\nBest regards,\n{$companyName} HR Team",
            ],
            'offer_sent' => [
                'subject' => "Job Offer from {$companyName} — {$job->title}",
                'headline' => 'Congratulations on your offer!',
                'body' => "Hi {$candidate->name},\n\nCongratulations! We are delighted to extend an official offer for the {$job->title} position at {$companyName}. Please review your offer details and let us know if you have any questions.\n\nWarm regards,\n{$companyName} HR Team",
            ],
            'hired' => [
                'subject' => "Welcome to {$companyName}!",
                'headline' => "Welcome aboard, {$candidate->name}!",
                'body' => "Hi {$candidate->name},\n\nWelcome to {$companyName}! We are thrilled to have you join us as {$job->title}. Our HR Operations team will share your onboarding, eKYC, and digital agreement links shortly.\n\nWarm regards,\n{$companyName} HR Team",
            ],
            'rejected' => [
                'subject' => "Update on your application for {$job->title} at {$companyName}",
                'headline' => 'Thank you for your time and interest',
                'body' => "Hi {$candidate->name},\n\nThank you for applying for the {$job->title} role at {$companyName}. Unfortunately, we will not be moving forward with your application for this specific opening.\n\nWe genuinely appreciate your interest and have kept your profile on file so we can consider you for future roles that match your skills.\n\nWishing you continued success,\n{$companyName} HR Team",
            ],
        ];

        $tpl = $templates[$toStage] ?? null;
        if (! $tpl) {
            return false;
        }

        return $this->deliverHtmlEmail(
            $candidate->email,
            $tpl['subject'],
            $companyName,
            $primaryColor,
            $tpl['headline'],
            $tpl['body']
        );
    }

    private function deliverHtmlEmail(
        string $toEmail,
        string $subject,
        string $companyName,
        string $primaryColor,
        string $headline,
        string $plainBody
    ): bool {
        $htmlBody = nl2br(e($plainBody));
        $html = <<<HTML
<div style="font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:24px;color:#0f172a;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
    <div style="border-top:5px solid {$primaryColor};padding:20px 24px;border-bottom:1px solid #f1f5f9;">
      <div style="font-size:12px;font-weight:700;color:{$primaryColor};text-transform:uppercase;letter-spacing:0.04em;">{$companyName}</div>
      <h2 style="margin:6px 0 0;font-size:18px;color:#0f172a;">{$headline}</h2>
    </div>
    <div style="padding:20px 24px;font-size:14px;line-height:1.65;color:#334155;">{$htmlBody}</div>
    <div style="padding:14px 24px;background:#f8fafc;border-top:1px solid #f1f5f9;font-size:11.5px;color:#64748b;">
      Sent via Aprilo HR Recruitment Operations on behalf of {$companyName}.
    </div>
  </div>
</div>
HTML;

        try {
            Mail::html($html, function ($message) use ($toEmail, $subject): void {
                $message->to($toEmail)->subject($subject);
            });

            return true;
        } catch (\Throwable $e) {
            Log::warning('Candidate lifecycle email delivery failed (non-blocking).', [
                'to' => $toEmail,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
