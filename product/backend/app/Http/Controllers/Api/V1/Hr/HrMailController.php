<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrCandidate;
use App\Models\HrJobPosting;
use App\Models\HrMailConnection;
use App\Models\HrMailMessage;
use App\Services\Hr\CandidateIntakeEvaluationService;
use App\Services\Hr\HrMailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class HrMailController extends Controller
{
    public function __construct(
        private readonly HrMailService $mailService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $org = $request->user()->organization;
        $connection = HrMailConnection::query()
            ->with('approver:id,name')
            ->where('organization_id', $org->id)
            ->first();

        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', 'all'));
        $range = trim((string) $request->query('range', 'all')); // today, 7d, all
        $perPage = max(10, min(50, (int) $request->query('per_page', 20)));

        $query = HrMailMessage::query()->where('organization_id', $org->id);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhere('from_email', 'like', "%{$search}%")
                    ->orWhere('from_name', 'like', "%{$search}%")
                    ->orWhere('body_preview', 'like', "%{$search}%");
            });
        }

        if ($category !== '' && $category !== 'all') {
            $query->where('category', $category);
        }

        if ($range === 'today') {
            $query->where('received_at', '>=', now()->startOfDay());
        } elseif ($range === '7d') {
            $query->where('received_at', '>=', now()->subDays(7));
        }

        $paginated = $query->orderByDesc('received_at')->paginate($perPage);

        $jobs = HrJobPosting::query()
            ->where('organization_id', $org->id)
            ->latest()
            ->get(['id', 'title', 'location', 'status']);

        return response()->json([
            'connection' => $connection ? $this->formatConnection($connection) : null,
            'summary' => $this->mailService->getTodaySummary($org),
            'categories' => HrMailMessage::CATEGORIES,
            'jobs' => $jobs,
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
        ]);
    }

    public function configure(Request $request): JsonResponse
    {
        $org = $request->user()->organization;

        $validated = $request->validate([
            'provider' => ['required', 'in:imap,gmail_imap,outlook_imap,inbound_webhook'],
            'email_address' => ['required', 'email', 'max:180'],
            'imap_host' => ['nullable', 'string', 'max:180'],
            'imap_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['nullable', 'in:ssl,tls,none'],
            'username' => ['nullable', 'string', 'max:180'],
            'password' => ['nullable', 'string', 'max:255'],
            'mailbox_folder' => ['nullable', 'string', 'max:80'],
        ]);

        // Preset standard IMAP hosts for Gmail / Outlook if user leaves host blank
        $imapHost = $validated['imap_host'] ?? null;
        if (empty($imapHost)) {
            if ($validated['provider'] === 'gmail_imap') {
                $imapHost = 'imap.gmail.com';
            } elseif ($validated['provider'] === 'outlook_imap') {
                $imapHost = 'outlook.office365.com';
            }
        }

        $connection = HrMailConnection::query()->firstOrNew(['organization_id' => $org->id]);
        if (! $connection->exists) {
            $connection->webhook_secret = 'hrmail_' . Str::random(36);
            $connection->status = 'pending_approval';
        }

        $connection->provider = $validated['provider'];
        $connection->email_address = mb_strtolower(trim($validated['email_address']));
        $connection->imap_host = $imapHost;
        $connection->imap_port = (int) ($validated['imap_port'] ?? 993);
        $connection->encryption = $validated['encryption'] ?? 'ssl';
        $connection->username = trim((string) ($validated['username'] ?? $validated['email_address']));
        $connection->mailbox_folder = trim((string) ($validated['mailbox_folder'] ?? 'INBOX'));

        if (! empty($validated['password'])) {
            $connection->setPlainPassword($validated['password']);
        }

        $connection->save();

        return response()->json([
            'data' => $this->formatConnection($connection->fresh('approver:id,name')),
            'message' => 'HR Mailbox credentials encrypted and saved. Grant HR Read Approval to activate live reading.',
        ]);
    }

    /**
     * Explicit HR Read-Approval Consent Gate before Aprilo's model can read HR mail.
     */
    public function approveRead(Request $request): JsonResponse
    {
        $org = $request->user()->organization;
        $connection = HrMailConnection::query()->where('organization_id', $org->id)->firstOrFail();

        $connection->update([
            'hr_read_approved_by' => $request->user()->id,
            'hr_read_approved_at' => now(),
            'status' => $connection->provider === 'inbound_webhook' ? 'connected' : 'connected',
            'last_error' => null,
        ]);

        return response()->json([
            'data' => $this->formatConnection($connection->fresh('approver:id,name')),
            'message' => 'HR Mail Read Approval granted. Live IMAP sync and signed webhook ingestion are now active.',
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $org = $request->user()->organization;
        $connection = HrMailConnection::query()->where('organization_id', $org->id)->firstOrFail();

        $result = $this->mailService->syncImapMailbox($connection, 20);

        return response()->json([
            'data' => $result,
            'connection' => $this->formatConnection($connection->fresh('approver:id,name')),
            'summary' => $this->mailService->getTodaySummary($org),
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Signed Inbound Email Webhook (for SendGrid / Mailgun / Postmark / Google Apps Script / Power Automate).
     * Authenticated via the per-tenant cryptographic `webhook_secret`.
     */
    public function inboundWebhook(Request $request, string $webhookSecret): JsonResponse
    {
        $connection = HrMailConnection::query()->where('webhook_secret', $webhookSecret)->first();
        if (! $connection) {
            abort(403, 'Invalid HR mail webhook secret.');
        }

        $validated = $request->validate([
            'from_email' => ['required', 'email', 'max:180'],
            'from_name' => ['nullable', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:255'],
            'body_text' => ['nullable', 'string', 'max:20000'],
            'message_uid' => ['nullable', 'string', 'max:190'],
            'received_at' => ['nullable', 'date'],
        ]);

        $message = $this->mailService->ingestMessage($connection, $validated);
        $connection->update(['last_synced_at' => now(), 'status' => 'connected']);

        return response()->json([
            'data' => $message,
        ], 201);
    }

    public function updateMessage(Request $request, HrMailMessage $message): JsonResponse
    {
        if ($message->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: mail belongs to another organization.');
        }

        $validated = $request->validate([
            'is_read' => ['sometimes', 'boolean'],
            'triage_status' => ['sometimes', 'in:new,reviewed,actioned,archived'],
            'category' => ['sometimes', 'in:' . implode(',', array_keys(HrMailMessage::CATEGORIES))],
        ]);

        $message->update($validated);

        return response()->json(['data' => $message->fresh()]);
    }

    /**
     * Promote a candidate email from HR Mail Inbox directly into the Candidate Pipeline
     * with automatic AI resume/body evaluation and saved `ai_fit_category`.
     */
    public function promoteToCandidate(
        Request $request,
        HrMailMessage $message,
        CandidateIntakeEvaluationService $intake
    ): JsonResponse {
        if ($message->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: mail belongs to another organization.');
        }

        $validated = $request->validate([
            'job_posting_id' => ['required', 'uuid'],
        ]);

        $job = HrJobPosting::query()
            ->where('organization_id', $request->user()->organization_id)
            ->findOrFail($validated['job_posting_id']);

        $result = $intake->intakeAndEvaluate(
            $request->user()->organization,
            $request->user(),
            $job,
            [
                'name' => $message->from_name ?: ucfirst(explode('@', $message->from_email)[0]),
                'email' => $message->from_email,
                'source' => 'hr_mail',
                'resume_text' => trim($message->subject . "\n" . ($message->body_text ?: $message->body_preview)),
                'notes' => "Promoted from HR Mail Inbox ({$message->subject}).",
            ]
        );

        $message->update([
            'is_read' => true,
            'triage_status' => 'actioned',
        ]);

        return response()->json([
            'data' => $result,
            'message' => sprintf(
                'Promoted %s to Candidate Pipeline: %d%% AI match (%s).',
                $result['candidate']->name,
                $result['candidate']->ai_match_score,
                HrCandidate::FIT_CATEGORIES[$result['ai_fit_category']] ?? $result['ai_fit_category']
            ),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatConnection(HrMailConnection $conn): array
    {
        return [
            'id' => $conn->id,
            'provider' => $conn->provider,
            'email_address' => $conn->email_address,
            'imap_host' => $conn->imap_host,
            'imap_port' => $conn->imap_port,
            'encryption' => $conn->encryption,
            'username' => $conn->username,
            'mailbox_folder' => $conn->mailbox_folder,
            'has_credentials' => ! empty($conn->password_encrypted),
            'webhook_url' => url("/api/v1/hr/mail/inbound/{$conn->webhook_secret}"),
            'status' => $conn->status,
            'is_read_approved' => $conn->isReadApproved(),
            'approved_by_name' => $conn->approver?->name,
            'hr_read_approved_at' => $conn->hr_read_approved_at?->toIso8601String(),
            'last_synced_at' => $conn->last_synced_at?->toIso8601String(),
            'last_error' => $conn->last_error,
        ];
    }
}
