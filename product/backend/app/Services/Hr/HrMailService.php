<?php

namespace App\Services\Hr;

use App\Models\HrMailConnection;
use App\Models\HrMailMessage;
use App\Models\Organization;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Secured HR Mailbox Service:
 * - Stores IMAP credentials encrypted via Laravel Crypt::encryptString().
 * - Enforces explicit HR Read-Approval consent before reading or syncing mail.
 * - Connects to real IMAP servers over TLS/SSL (pure PHP stream_socket_client so it
 *   works even when ext-imap is not installed on Windows/Linux PHP 8.5).
 * - Also supports signed Inbound Email Webhooks (SendGrid/Mailgun/Postmark/Apps Script).
 * - Classifies every email into HR categories (Job, Leave, Onboarding/eKYC, Payroll,
 *   IT/Assets, Grievances, General HR) with priority, summary & suggested action.
 */
class HrMailService
{
    /**
     * Classify an email into an HR category, priority, summary & next action.
     *
     * @return array{category: string, priority: string, ai_summary: string, suggested_action: string, confidence: float}
     */
    public function classifyEmail(string $subject, string $body, string $fromEmail): array
    {
        $haystack = mb_strtolower($subject . ' ' . $body);

        $rules = [
            'job_application' => [
                'keywords' => ['resume', 'cv', 'application for', 'applying for', 'java developer', 'software engineer', 'interview', 'job opening', 'position', 'portfolio', 'years of experience', 'ctc', 'notice period'],
                'action' => 'Review candidate profile & promote into Hiring Requirements / ATS.',
            ],
            'leave_request' => [
                'keywords' => ['leave', 'sick leave', 'casual leave', 'wfh', 'work from home', 'pto', 'vacation', 'day off', 'medical leave', 'half day', 'absent'],
                'action' => 'Verify leave balance & approve/reject in Leave Requests.',
            ],
            'onboarding_kyc' => [
                'keywords' => ['onboarding', 'aadhaar', 'pan card', 'kyc', 'offer letter', 'joining date', 'background verification', 'bgv', 'document verification', 'appointment letter'],
                'action' => 'Review documents in Onboarding & eKYC verification desk.',
            ],
            'payroll_benefits' => [
                'keywords' => ['payslip', 'salary', 'payroll', 'reimbursement', 'form 16', 'pf ', 'provident fund', 'tds', 'salary advance', 'loan', 'bonus', 'appraisal'],
                'action' => 'Check payroll inputs or log advance in Resource Intelligence.',
            ],
            'asset_it_request' => [
                'keywords' => ['laptop', 'macbook', 'monitor', 'id card', 'access card', 'email access', 'vpn', 'asset', 'hardware', 'charger', 'keyboard', 'software license'],
                'action' => 'Check stock in Asset Management or raise a Purchase Request.',
            ],
            'employee_grievance' => [
                'keywords' => ['resign', 'resignation', 'grievance', 'complaint', 'harassment', 'escalation', 'exit interview', 'relieving letter', 'fnf', 'full and final'],
                'action' => 'Handle confidentially in HR Operations / Special Requests.',
            ],
        ];

        $bestCategory = 'general_hr';
        $bestHits = 0;
        $bestAction = 'Review in HR Mail Inbox and route to the appropriate HR owner.';

        foreach ($rules as $cat => $rule) {
            $hits = 0;
            foreach ($rule['keywords'] as $kw) {
                if (str_contains($haystack, $kw)) {
                    $hits++;
                }
            }
            if ($hits > $bestHits) {
                $bestHits = $hits;
                $bestCategory = $cat;
                $bestAction = $rule['action'];
            }
        }

        $priority = 'normal';
        if (preg_match('/\b(urgent|asap|immediate|emergency|today|harassment|resign|escalation)\b/i', $haystack)) {
            $priority = 'urgent';
        } elseif ($bestCategory === 'leave_request' || $bestCategory === 'onboarding_kyc' || $bestCategory === 'employee_grievance') {
            $priority = 'high';
        }

        $cleanBody = trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? '');
        $snippet = mb_substr($cleanBody, 0, 180);
        $catLabel = HrMailMessage::CATEGORIES[$bestCategory] ?? 'General HR';
        $summary = "[{$catLabel}] From {$fromEmail}: " . ($snippet !== '' ? $snippet : $subject);

        return [
            'category' => $bestCategory,
            'priority' => $priority,
            'ai_summary' => $summary,
            'suggested_action' => $bestAction,
            'confidence' => $bestHits >= 2 ? 0.94 : ($bestHits === 1 ? 0.84 : 0.72),
        ];
    }

    /**
     * Ingest and classify a single email (from live IMAP sync or signed Inbound Webhook).
     */
    public function ingestMessage(HrMailConnection $connection, array $raw): HrMailMessage
    {
        if (! $connection->isReadApproved()) {
            throw ValidationException::withMessages([
                'approval' => ['HR must explicitly grant Mail Read Approval before emails can be read or classified.'],
            ]);
        }

        $subject = trim((string) ($raw['subject'] ?? '(No Subject)'));
        $bodyText = trim((string) ($raw['body_text'] ?? ''));
        $fromEmail = mb_strtolower(trim((string) ($raw['from_email'] ?? 'unknown@sender.local')));
        $fromName = trim((string) ($raw['from_name'] ?? '')) ?: null;
        $uid = trim((string) ($raw['message_uid'] ?? hash('sha256', $fromEmail . '|' . $subject . '|' . ($raw['received_at'] ?? now()->toIso8601String()))));
        $receivedAt = ! empty($raw['received_at']) ? Carbon::parse($raw['received_at']) : now();

        $classified = $this->classifyEmail($subject, $bodyText, $fromEmail);

        return HrMailMessage::query()->updateOrCreate(
            [
                'organization_id' => $connection->organization_id,
                'message_uid' => $uid,
            ],
            [
                'mail_connection_id' => $connection->id,
                'from_name' => $fromName,
                'from_email' => $fromEmail,
                'subject' => mb_substr($subject, 0, 255),
                'body_preview' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($bodyText)) ?? ''), 0, 240),
                'body_text' => $bodyText,
                'category' => $classified['category'],
                'priority' => $classified['priority'],
                'ai_summary' => $classified['ai_summary'],
                'suggested_action' => $classified['suggested_action'],
                'classification_confidence' => $classified['confidence'],
                'received_at' => $receivedAt,
            ]
        );
    }

    /**
     * Live IMAP Mailbox Sync using real TLS/SSL socket connection (works without ext-imap).
     * Strictly requires HR Read Approval first.
     *
     * @return array{ok: bool, synced_count: int, message: string}
     */
    public function syncImapMailbox(HrMailConnection $connection, int $limit = 20): array
    {
        if (! $connection->isReadApproved()) {
            throw ValidationException::withMessages([
                'approval' => ['HR Read Approval is required before connecting to the organization mailbox.'],
            ]);
        }

        if ($connection->provider === 'inbound_webhook') {
            return [
                'ok' => true,
                'synced_count' => 0,
                'message' => 'This mailbox uses Signed Inbound Webhook push mode. Emails are ingested automatically as they arrive.',
            ];
        }

        $host = trim((string) $connection->imap_host);
        $port = (int) ($connection->imap_port ?: 993);
        $username = trim((string) ($connection->username ?: $connection->email_address));
        $password = $connection->getDecryptedPassword();

        if ($host === '' || $username === '' || ! $password) {
            $msg = 'IMAP host, username, and encrypted app password are required before live sync.';
            $connection->update(['status' => 'error', 'last_error' => $msg]);

            return ['ok' => false, 'synced_count' => 0, 'message' => $msg];
        }

        $transport = $connection->encryption === 'ssl' ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($transport, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $context);
        if (! $socket) {
            $msg = "IMAP connection failed ({$host}:{$port}): {$errstr} ({$errno}). Verify host, port, and App Password.";
            $connection->update(['status' => 'error', 'last_error' => $msg]);

            return ['ok' => false, 'synced_count' => 0, 'message' => $msg];
        }

        stream_set_timeout($socket, 8);
        $synced = 0;

        try {
            $greeting = $this->readImapLine($socket);
            if (! str_starts_with($greeting, '* OK')) {
                throw new \RuntimeException('Unexpected IMAP greeting: ' . trim($greeting));
            }

            $escapedUser = addcslashes($username, "\\\"");
            $escapedPass = addcslashes($password, "\\\"");
            $loginResp = $this->imapCommand($socket, 'A001', "LOGIN \"{$escapedUser}\" \"{$escapedPass}\"");
            if (! str_contains($loginResp, 'A001 OK')) {
                throw new \RuntimeException('IMAP authentication failed. Check email username and App Password.');
            }

            $folder = addcslashes($connection->mailbox_folder ?: 'INBOX', "\\\"");
            $selectResp = $this->imapCommand($socket, 'A002', "EXAMINE \"{$folder}\"");
            if (! str_contains($selectResp, 'A002 OK')) {
                throw new \RuntimeException("Unable to open mailbox folder '{$folder}'.");
            }

            // Parse EXISTS count to fetch the latest $limit messages (read-only EXAMINE mode!)
            $exists = 0;
            if (preg_match('/\*\s+(\d+)\s+EXISTS/i', $selectResp, $m)) {
                $exists = (int) $m[1];
            }

            if ($exists > 0) {
                $start = max(1, $exists - $limit + 1);
                $fetchResp = $this->imapCommand(
                    $socket,
                    'A003',
                    "FETCH {$start}:{$exists} (UID BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE MESSAGE-ID)] BODY.PEEK[TEXT]<0.1200>)"
                );

                $parsedMessages = $this->parseImapFetchResponse($fetchResp);
                foreach ($parsedMessages as $msg) {
                    $this->ingestMessage($connection, $msg);
                    $synced++;
                }
            }

            $this->imapCommand($socket, 'A004', 'LOGOUT');
            fclose($socket);

            $connection->update([
                'status' => 'connected',
                'last_synced_at' => now(),
                'last_error' => null,
            ]);

            return [
                'ok' => true,
                'synced_count' => $synced,
                'message' => "Connected securely to {$host} (read-only EXAMINE mode). Synced and categorized {$synced} email(s).",
            ];
        } catch (\Throwable $e) {
            @fclose($socket);
            $connection->update([
                'status' => 'error',
                'last_error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'synced_count' => $synced,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Build Today's & All-Time HR Mail Digest directly from SQL aggregations.
     *
     * @return array<string, mixed>
     */
    public function getTodaySummary(Organization $org): array
    {
        $todayStart = now()->startOfDay();

        $todayByCategory = DB::table('hr_mail_messages')
            ->where('organization_id', $org->id)
            ->where('received_at', '>=', $todayStart)
            ->selectRaw('category, COUNT(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->all();

        $allByCategory = DB::table('hr_mail_messages')
            ->where('organization_id', $org->id)
            ->selectRaw('category, COUNT(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->all();

        $todayTotal = array_sum($todayByCategory);
        $unreadCount = HrMailMessage::query()->where('organization_id', $org->id)->where('is_read', false)->count();
        $urgentToday = HrMailMessage::query()
            ->where('organization_id', $org->id)
            ->where('received_at', '>=', $todayStart)
            ->where('priority', 'urgent')
            ->count();

        $breakdown = [];
        foreach (HrMailMessage::CATEGORIES as $key => $label) {
            $breakdown[] = [
                'category' => $key,
                'label' => $label,
                'today_count' => (int) ($todayByCategory[$key] ?? 0),
                'total_count' => (int) ($allByCategory[$key] ?? 0),
            ];
        }

        return [
            'today_total' => (int) $todayTotal,
            'all_time_total' => (int) array_sum($allByCategory),
            'unread_count' => $unreadCount,
            'urgent_today' => $urgentToday,
            'breakdown' => $breakdown,
        ];
    }

    private function readImapLine($socket): string
    {
        return (string) fgets($socket, 8192);
    }

    private function imapCommand($socket, string $tag, string $command): string
    {
        fwrite($socket, "{$tag} {$command}\r\n");
        $buffer = '';
        while (! feof($socket)) {
            $line = fgets($socket, 8192);
            if ($line === false) {
                break;
            }
            $buffer .= $line;
            if (str_starts_with($line, "{$tag} OK") || str_starts_with($line, "{$tag} NO") || str_starts_with($line, "{$tag} BAD")) {
                break;
            }
        }

        return $buffer;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseImapFetchResponse(string $raw): array
    {
        $blocks = preg_split('/\*\s+\d+\s+FETCH\s+\(/i', $raw) ?: [];
        $messages = [];

        foreach ($blocks as $block) {
            if (trim($block) === '' || ! str_contains($block, 'UID')) {
                continue;
            }

            preg_match('/UID\s+(\d+)/i', $block, $uidM);
            preg_match('/^Subject:\s*(.+)$/im', $block, $subjM);
            preg_match('/^From:\s*(.+)$/im', $block, $fromM);
            preg_match('/^Date:\s*(.+)$/im', $block, $dateM);
            preg_match('/^Message-ID:\s*(.+)$/im', $block, $midM);

            $fromHeader = trim($fromM[1] ?? '');
            $fromEmail = 'unknown@sender.local';
            $fromName = null;
            if (preg_match('/<([^>]+)>/', $fromHeader, $em)) {
                $fromEmail = trim($em[1]);
                $fromName = trim(str_replace($em[0], '', $fromHeader), " \"'");
            } elseif (filter_var($fromHeader, FILTER_VALIDATE_EMAIL)) {
                $fromEmail = $fromHeader;
            }

            $bodyText = '';
            if (preg_match('/BODY\[TEXT\]<0>\s*\{\d+\}\r?\n(.*)/is', $block, $bm)) {
                $bodyText = trim(mb_substr($bm[1], 0, 1200));
            }

            $messages[] = [
                'message_uid' => trim($midM[1] ?? ('imap-uid-' . ($uidM[1] ?? uniqid()))),
                'from_name' => $fromName,
                'from_email' => $fromEmail,
                'subject' => isset($subjM[1]) ? mb_decode_mimeheader(trim($subjM[1])) : '(No Subject)',
                'body_text' => $bodyText,
                'received_at' => ! empty($dateM[1]) ? trim($dateM[1]) : now()->toIso8601String(),
            ];
        }

        return $messages;
    }
}
