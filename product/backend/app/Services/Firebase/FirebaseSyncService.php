<?php

namespace App\Services\Firebase;

use App\Models\Organization;
use App\Models\OrganizationChatUsage;
use App\Models\OrganizationSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FirebaseSyncService
{
    protected string $projectId;
    protected string $apiKey;
    protected string $firestoreBaseUrl;
    protected string $rtdbBaseUrl;
    protected ?string $lastHttpError = null;
    protected ?int $lastHttpStatus = null;

    public function __construct()
    {
        $this->projectId = config('services.firebase.project_id', env('FIREBASE_PROJECT_ID', 'aprilo-infotech'));
        $this->apiKey = config('services.firebase.api_key', env('FIREBASE_API_KEY', 'AIzaSyDU5Ce2X5w35sZH81e5nX9i41xXj6YXoMg'));
        $this->firestoreBaseUrl = "https://firestore.googleapis.com/v1/projects/{$this->projectId}/databases/(default)/documents";
        $this->rtdbBaseUrl = env('FIREBASE_DATABASE_URL', 'https://aprilo-infotech-default-rtdb.firebaseio.com');
    }

    /**
     * Resolve Firebase Service Account JSON (for Admin reads on protected collections like product_analytics).
     */
    protected function loadServiceAccount(): ?array
    {
        $candidates = array_filter([
            env('FIREBASE_CREDENTIALS'),
            env('GOOGLE_APPLICATION_CREDENTIALS'),
            storage_path('app/firebase-service-account.json'),
            storage_path('app/firebase/service-account.json'),
            base_path('firebase-service-account.json'),
        ]);

        foreach ($candidates as $candidate) {
            $raw = null;
            if (is_string($candidate) && str_starts_with(trim($candidate), '{')) {
                $raw = $candidate;
            } elseif (is_string($candidate) && is_file($candidate)) {
                $raw = file_get_contents($candidate);
            }

            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && ! empty($decoded['client_email']) && ! empty($decoded['private_key'])) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    /**
     * Exchange Service Account RS256 JWT for a Google OAuth2 access token (cached 50 min).
     */
    public function getServiceAccountAccessToken(): ?string
    {
        $sa = $this->loadServiceAccount();
        if (! $sa) {
            return null;
        }

        $cacheKey = 'firebase_sa_token_' . md5((string) $sa['client_email']);

        return Cache::remember($cacheKey, 3000, function () use ($sa): ?string {
            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}');
            $claim = $this->base64UrlEncode(json_encode([
                'iss' => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/datastore',
                'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]) ?: '{}');

            $signingInput = "{$header}.{$claim}";
            $signature = '';
            $signed = @openssl_sign($signingInput, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
            if (! $signed) {
                return null;
            }

            $jwt = $signingInput . '.' . $this->base64UrlEncode($signature);
            try {
                $res = Http::withoutVerifying()
                    ->asForm()
                    ->timeout(8)
                    ->post($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'assertion' => $jwt,
                    ]);

                return $res->successful() ? $res->json('access_token') : null;
            } catch (\Throwable $e) {
                Log::warning('FirebaseSyncService: Service account token exchange failed', ['message' => $e->getMessage()]);
                return null;
            }
        });
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Fetch all documents from a Firestore collection (or subcollection path like product_analytics/{slug}/countries).
     */
    public function fetchCollection(string $collectionName): array
    {
        $allDocs = [];
        $pageToken = null;
        $accessToken = $this->getServiceAccountAccessToken();
        $url = $accessToken
            ? "{$this->firestoreBaseUrl}/{$collectionName}?pageSize=300"
            : "{$this->firestoreBaseUrl}/{$collectionName}?pageSize=300&key={$this->apiKey}";

        do {
            $requestUrl = $pageToken ? ($url . '&pageToken=' . urlencode($pageToken)) : $url;

            try {
                $client = Http::withoutVerifying()->connectTimeout(4)->timeout(8);
                if ($accessToken) {
                    $client = $client->withToken($accessToken);
                }
                $response = $client->get($requestUrl);
            } catch (\Throwable $e) {
                $this->lastHttpStatus = 0;
                $this->lastHttpError = $e->getMessage();
                Log::warning("FirebaseSyncService: Connection error fetching {$collectionName}", [
                    'message' => $e->getMessage(),
                ]);
                break;
            }

            if (! $response->successful()) {
                $this->lastHttpStatus = $response->status();
                $this->lastHttpError = $response->json('error.message') ?? $response->body();
                Log::warning("FirebaseSyncService: Failed to fetch {$collectionName}", [
                    'status' => $response->status(),
                    'error' => $response->json(),
                ]);
                break;
            }

            $data = $response->json();
            $documents = $data['documents'] ?? [];
            foreach ($documents as $doc) {
                $allDocs[] = $this->parseFirestoreDocument($doc);
            }

            $pageToken = $data['nextPageToken'] ?? null;
        } while ($pageToken);

        // Fallback for `leads`: if client-side Firestore rules deny unauthenticated REST reads (403)
        // when no local Service Account JSON is present, pull directly from the Admin-SDK Cloud Function feed.
        if ($collectionName === 'leads' && empty($allDocs)) {
            $syncKey = env('APRILO_ADMIN_SYNC_KEY', 'aprilo_firestore_leads_sync_2026');
            $feedEndpoints = [
                'https://apriloinfotech.com/api/leads?sync_key=' . urlencode((string) $syncKey),
                'https://aprilo-infotech.web.app/api/leads?sync_key=' . urlencode((string) $syncKey),
            ];
            foreach ($feedEndpoints as $feedUrl) {
                try {
                    $feedRes = Http::withoutVerifying()->connectTimeout(3)->timeout(6)->get($feedUrl);
                    if ($feedRes->successful() && is_array($feedRes->json('leads'))) {
                        $allDocs = $feedRes->json('leads');
                        $this->lastHttpStatus = 200;
                        $this->lastHttpError = null;
                        break;
                    }
                } catch (\Throwable $e) {
                    Log::info('FirebaseSyncService leads feed fallback note: ' . $e->getMessage());
                }
            }
        }

        return $allDocs;
    }

    /**
     * Sync Cloud Firestore `leads` collection directly into MySQL `marketing_leads`
     * so every website, popup, and campaign inquiry shows up in Super Admin Dashboard & Campaigns Hub.
     */
    public function syncLeadsToDatabase(bool $force = false): int
    {
        $cacheKey = 'firebase_leads_db_sync_v1';
        if (! $force && Cache::has($cacheKey)) {
            return (int) Cache::get($cacheKey, 0);
        }

        if (! Schema::hasTable('marketing_leads')) {
            return 0;
        }

        $leads = $this->fetchCollection('leads');
        $synced = 0;

        foreach ($leads as $doc) {
            if (! is_array($doc)) {
                continue;
            }
            $fsId = (string) ($doc['id'] ?? '');
            $name = trim((string) ($doc['name'] ?? ''));
            $email = mb_strtolower(trim((string) ($doc['email'] ?? '')));
            $rawMobile = (string) ($doc['mobile'] ?? $doc['phone'] ?? '');
            if ($name === '' && $email === '' && $rawMobile === '') {
                continue;
            }

            $digits = preg_replace('/\D+/', '', $rawMobile) ?: '';
            if (strlen($digits) === 10) {
                $digits = '91' . $digits;
            }
            $phone = strlen($digits) >= 7 ? $digits : null;

            $product = mb_substr(trim((string) ($doc['product_interest'] ?? 'Website Inquiry')), 0, 100);
            $operation = trim((string) ($doc['current_operation'] ?? ''));
            $scale = trim((string) ($doc['operation_scale'] ?? ''));
            $offer = trim((string) ($doc['campaign_offer'] ?? ''));
            $source = trim((string) ($doc['source'] ?? 'Firestore Leads'));
            $company = trim((string) ($doc['company'] ?? ''));
            if (strtolower($company) === 'not specified') {
                $company = '';
            }

            $existing = null;
            if ($fsId !== '') {
                $existing = \App\Models\MarketingLead::query()
                    ->where('metadata->firestore_id', $fsId)
                    ->first();
            }
            if (! $existing && $email !== '') {
                $existing = \App\Models\MarketingLead::query()
                    ->where('email', $email)
                    ->where('target_product', $product)
                    ->first();
            }

            $notes = implode(' | ', array_filter([
                $offer !== '' ? "Offer: {$offer}" : null,
                $operation !== '' && strtolower($operation) !== 'not specified'
                    ? "Operating: {$operation}" . ($scale !== '' ? " ({$scale})" : '')
                    : null,
                ! empty($doc['preferred_demo_datetime']) ? 'Demo: ' . $doc['preferred_demo_datetime'] : null,
                ! empty($doc['requirement']) ? (string) $doc['requirement'] : null,
                "Source: {$source}",
            ]));

            $tags = array_values(array_unique(array_filter([
                'firestore_lead',
                str_contains(strtolower($offer), '6 month') || str_contains(strtolower($offer), 'christmas')
                    ? 'christmas_6m_free'
                    : null,
                ! empty($doc['intent']) ? strtolower((string) $doc['intent']) : null,
                ! empty($doc['vertical']) ? strtolower((string) $doc['vertical']) : null,
            ])));

            $meta = array_merge(is_array($existing?->metadata) ? $existing->metadata : [], [
                'firestore_id' => $fsId ?: null,
                'current_operation' => $operation ?: null,
                'operation_scale' => $scale ?: null,
                'city' => $doc['city'] ?? null,
                'campaign_offer' => $offer ?: null,
                'intent' => $doc['intent'] ?? null,
                'vertical' => $doc['vertical'] ?? null,
                'preferred_demo_datetime' => $doc['preferred_demo_datetime'] ?? null,
                'how_found' => $doc['how_found'] ?? null,
                'acquisition_channel' => $doc['acquisition_channel'] ?? null,
                'utm_source' => $doc['utm_source'] ?? null,
                'utm_campaign' => $doc['utm_campaign'] ?? null,
                'visitor_country' => $doc['visitor_country'] ?? null,
                'device_type' => $doc['device_type'] ?? null,
                'demo_env_url' => $doc['demo_env_url'] ?? null,
                'fast_whatsapp_url' => $doc['fast_whatsapp_url'] ?? null,
                'source' => $source,
                'page_url' => $doc['page_url'] ?? null,
                'firestore_created_at' => $doc['created_at'] ?? $doc['_create_time'] ?? null,
            ]);

            if ($existing) {
                $existing->update([
                    'name' => $name !== '' ? mb_substr($name, 0, 120) : $existing->name,
                    'phone' => $phone ?? $existing->phone,
                    'company_name' => $company !== '' ? mb_substr($company, 0, 150) : $existing->company_name,
                    'last_campaign_name' => mb_substr($offer !== '' ? $offer : $source, 0, 150),
                    'conversion_notes' => $notes !== '' ? $notes : $existing->conversion_notes,
                    'tags' => $tags,
                    'metadata' => $meta,
                ]);
            } else {
                \App\Models\MarketingLead::query()->create([
                    'name' => mb_substr($name !== '' ? $name : 'Website Visitor', 0, 120),
                    'phone' => $phone,
                    'email' => $email !== '' ? mb_substr($email, 0, 150) : null,
                    'company_name' => $company !== '' ? mb_substr($company, 0, 150) : null,
                    'status' => 'lead',
                    'target_product' => $product,
                    'preferred_channel' => $phone ? 'whatsapp' : 'email',
                    'last_campaign_name' => mb_substr($offer !== '' ? $offer : $source, 0, 150),
                    'conversion_notes' => $notes,
                    'tags' => $tags,
                    'metadata' => $meta,
                ]);
            }
            $synced++;
        }

        Cache::put($cacheKey, $synced, 60);

        return $synced;
    }

    /**
     * Fetch and aggregate Firestore `product_analytics` + per-product `countries` subcollections
     * for the Super Admin Analytics tab (cached for 60 seconds unless $forceRefresh = true).
     */
    public function getProductAnalytics(bool $forceRefresh = false): array
    {
        $cacheKey = 'super_admin_firestore_product_analytics_v1';
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 60, function (): array {
            $this->lastHttpStatus = null;
            $this->lastHttpError = null;
            $hasServiceAccount = $this->loadServiceAccount() !== null;

            $rawProducts = $this->fetchCollection('product_analytics');
            $permissionDenied = $this->lastHttpStatus === 403;

            $products = [];
            $countryTotals = [];
            $categoryTotals = [];
            $totalVisits = 0;

            foreach ($rawProducts as $doc) {
                $slug = (string) ($doc['productSlug'] ?? $doc['id'] ?? '');
                if ($slug === '') {
                    continue;
                }

                $visits = (int) ($doc['totalVisits'] ?? 0);
                $category = (string) ($doc['category'] ?? 'Aprilo Product');
                $name = (string) ($doc['productName'] ?? ucwords(str_replace('-', ' ', $slug)));
                $totalVisits += $visits;
                $categoryTotals[$category] = ($categoryTotals[$category] ?? 0) + $visits;

                $rawCountries = $this->fetchCollection("product_analytics/{$slug}/countries");
                $productCountries = [];
                foreach ($rawCountries as $cDoc) {
                    $code = strtoupper((string) ($cDoc['countryCode'] ?? $cDoc['id'] ?? 'UNKNOWN'));
                    $cName = (string) ($cDoc['countryName'] ?? $code);
                    $cVisits = (int) ($cDoc['visits'] ?? 0);

                    $productCountries[] = [
                        'country_code' => $code,
                        'country_name' => $cName,
                        'visits' => $cVisits,
                        'last_visited_at' => $cDoc['lastVisitedAt'] ?? $cDoc['_update_time'] ?? null,
                    ];

                    if (! isset($countryTotals[$code])) {
                        $countryTotals[$code] = [
                            'country_code' => $code,
                            'country_name' => $cName,
                            'visits' => 0,
                        ];
                    }
                    $countryTotals[$code]['visits'] += $cVisits;
                }

                usort($productCountries, fn ($a, $b) => $b['visits'] <=> $a['visits']);

                $products[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'category' => $category,
                    'total_visits' => $visits,
                    'last_country' => (string) ($doc['lastCountry'] ?? '—'),
                    'last_path' => (string) ($doc['lastPath'] ?? "/products/{$slug}"),
                    'last_visited_at' => $doc['lastVisitedAt'] ?? $doc['_update_time'] ?? null,
                    'countries' => $productCountries,
                ];
            }

            usort($products, fn ($a, $b) => $b['total_visits'] <=> $a['total_visits']);

            $countries = array_values($countryTotals);
            usort($countries, fn ($a, $b) => $b['visits'] <=> $a['visits']);
            $countrySum = max(1, array_sum(array_column($countries, 'visits')));
            foreach ($countries as &$c) {
                $c['share_pct'] = round(($c['visits'] / $countrySum) * 100, 1);
            }
            unset($c);

            arsort($categoryTotals);
            $categories = [];
            foreach ($categoryTotals as $catName => $catVisits) {
                $categories[] = [
                    'name' => $catName,
                    'visits' => $catVisits,
                    'share_pct' => $totalVisits > 0 ? round(($catVisits / $totalVisits) * 100, 1) : 0,
                ];
            }

            return [
                'project_id' => $this->projectId,
                'collection' => 'product_analytics',
                'auth_mode' => $hasServiceAccount ? 'service_account' : 'api_key',
                'permission_denied' => $permissionDenied,
                'error_message' => $this->lastHttpError,
                'synced_at' => now()->toIso8601String(),
                'totals' => [
                    'total_visits' => $totalVisits,
                    'tracked_products' => count($products),
                    'unique_countries' => count($countries),
                    'top_product' => $products[0]['name'] ?? '—',
                    'top_country' => $countries[0]['country_name'] ?? '—',
                ],
                'products' => $products,
                'countries' => $countries,
                'categories' => $categories,
            ];
        });
    }

    /**
     * Parse raw Firestore REST document structure into flat key-value pairs.
     */
    public function parseFirestoreDocument(array $rawDoc): array
    {
        $fields = $rawDoc['fields'] ?? [];
        $parsed = [
            '_firestore_name' => $rawDoc['name'] ?? '',
            '_create_time' => $rawDoc['createTime'] ?? null,
            '_update_time' => $rawDoc['updateTime'] ?? null,
        ];

        foreach ($fields as $key => $val) {
            if (isset($val['stringValue'])) {
                $parsed[$key] = $val['stringValue'];
            } elseif (isset($val['integerValue'])) {
                $parsed[$key] = (int) $val['integerValue'];
            } elseif (isset($val['doubleValue'])) {
                $parsed[$key] = (float) $val['doubleValue'];
            } elseif (isset($val['booleanValue'])) {
                $parsed[$key] = (bool) $val['booleanValue'];
            } elseif (isset($val['timestampValue'])) {
                $parsed[$key] = $val['timestampValue'];
            } elseif (isset($val['nullValue'])) {
                $parsed[$key] = null;
            } elseif (isset($val['arrayValue']['values'])) {
                // Convert array values to scalar items, then join as string if all are scalar
                $items = array_map(fn ($item) => reset($item), $val['arrayValue']['values']);
                $allScalar = array_reduce($items, fn ($carry, $i) => $carry && (is_string($i) || is_numeric($i) || is_bool($i) || is_null($i)), true);
                $parsed[$key] = $allScalar ? implode(', ', array_filter($items, fn ($i) => ! is_null($i))) : $items;
            } elseif (isset($val['mapValue']['fields'])) {
                // Nested map — skip rendering, store as JSON string
                $parsed[$key] = json_encode($val['mapValue']['fields']);
            } else {
                // Unknown type — skip rather than storing raw Firestore structure
                $parsed[$key] = null;
            }
        }

        if (! isset($parsed['id']) && isset($rawDoc['name'])) {
            $parsed['id'] = basename($rawDoc['name']);
        }

        return $parsed;
    }

    /**
     * Get aggregated metrics from all Firestore collections for monitoring board.
     */
    public function getFirestoreSummary(?string $filterOrgId = null): array
    {
        $conversations = $this->fetchCollection('conversations');
        $customers = $this->fetchCollection('customers');
        $messages = $this->fetchCollection('messages');
        $leads = $this->fetchCollection('leads');
        
        $bookings = $this->fetchCollection('bookings');
        if (empty($bookings)) {
            $bookings = $this->fetchCollection('bookins');
        }

        $mail = $this->fetchCollection('mail');
        if (empty($mail)) {
            $mail = $this->fetchCollection('mails');
        }
        if (empty($mail)) {
            $mail = $this->fetchCollection('emails');
        }

        if ($filterOrgId) {
            $conversations = array_values(array_filter(
                $conversations,
                fn ($c) => ($c['organization_id'] ?? '') === $filterOrgId
            ));

            $convIds = array_column($conversations, 'id');

            $customers = array_values(array_filter(
                $customers,
                fn ($c) => ($c['organization_id'] ?? '') === $filterOrgId
            ));

            $messages = array_values(array_filter(
                $messages,
                function ($m) use ($filterOrgId, $convIds) {
                    $org = $m['organization_id'] ?? null;
                    if ($org === $filterOrgId) {
                        return true;
                    }
                    if (! empty($m['conversation_id']) && in_array($m['conversation_id'], $convIds, true)) {
                        return true;
                    }
                    // If no explicit org_id on message but it's part of the aprilo tenant's data
                    return ! $org && $filterOrgId === '01a0ca0a-90e0-7257-a23c-4d5c723aff99';
                }
            ));

            $leads = array_values(array_filter(
                $leads,
                fn ($l) => ($l['organization_id'] ?? '') === $filterOrgId || ! isset($l['organization_id'])
            ));

            $bookings = array_values(array_filter(
                $bookings,
                fn ($b) => ($b['organization_id'] ?? '') === $filterOrgId || ! isset($b['organization_id'])
            ));

            $mail = array_values(array_filter(
                $mail,
                fn ($m) => ($m['organization_id'] ?? '') === $filterOrgId || ! isset($m['organization_id'])
            ));
        }

        $totalConversations = count($conversations);
        $totalCustomers = count($customers);
        $totalMessages = count($messages);
        $totalLeads = count($leads);
        $totalBookings = count($bookings);
        $totalMail = count($mail);

        $totalAiQueries = 0;
        $totalAiResolved = 0;
        $totalHumanPending = 0;
        $totalHumanConnected = 0;
        $totalWaitSeconds = 0;
        $waitCount = 0;
        $channels = [];
        $statusCounts = [];
        $modes = ['ai' => 0, 'human_pending' => 0, 'human' => 0];

        foreach ($conversations as $c) {
            $queries = (int) ($c['ai_query_count'] ?? 0);
            if ($queries === 0 && ($c['mode'] ?? '') === 'ai') {
                $queries = 1;
            }
            $totalAiQueries += $queries;

            if (! empty($c['ai_resolved'])) {
                $totalAiResolved++;
            }

            $mode = $c['mode'] ?? 'ai';
            $modes[$mode] = ($modes[$mode] ?? 0) + 1;
            if ($mode === 'human_pending') {
                $totalHumanPending++;
            } elseif ($mode === 'human') {
                $totalHumanConnected++;
            }

            $ch = $c['channel'] ?? 'website';
            $channels[$ch] = ($channels[$ch] ?? 0) + 1;

            $st = $c['status'] ?? 'open';
            $statusCounts[$st] = ($statusCounts[$st] ?? 0) + 1;

            if (isset($c['wait_time_seconds']) && is_numeric($c['wait_time_seconds'])) {
                $totalWaitSeconds += (int) $c['wait_time_seconds'];
                $waitCount++;
            }
        }

        $avgWaitTime = $waitCount > 0 ? round($totalWaitSeconds / $waitCount, 1) : 0;

        return [
            'total_conversations' => $totalConversations,
            'total_customers' => $totalCustomers,
            'total_messages' => $totalMessages,
            'total_leads' => $totalLeads,
            'total_bookings' => $totalBookings,
            'total_mail' => $totalMail,
            'collections_counts' => [
                'conversations' => $totalConversations,
                'messages' => $totalMessages,
                'customers' => $totalCustomers,
                'leads' => $totalLeads,
                'bookings' => $totalBookings,
                'mail' => $totalMail,
            ],
            'total_ai_queries' => $totalAiQueries,
            'total_ai_resolved' => $totalAiResolved,
            'total_human_pending' => $totalHumanPending,
            'total_human_connected' => $totalHumanConnected,
            'avg_wait_time_seconds' => $avgWaitTime,
            'channels' => $channels,
            'status_counts' => $statusCounts,
            'modes' => $modes,
            'conversations' => array_values($conversations),
            'customers' => array_values($customers),
            'messages' => array_values($messages),
            'leads' => array_values($leads),
            'bookings' => array_values($bookings),
            'mail' => array_values($mail),
        ];
    }

    /**
     * Sync conversations from Firestore into local MySQL database (organization_chat_usages)
     * and bridge active state into Firebase Realtime Database for the agent app.
     *
     * @param bool $force Bypass cache and re-sync
     * @return array Summary of synced records
     */
    public function syncAll(bool $force = false): array
    {
        $cacheKey = 'firebase_chat_synced_data';
        if (! $force && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $conversations = $this->fetchCollection('conversations');
        $customers = $this->fetchCollection('customers');
        $messages = $this->fetchCollection('messages');
        $leads = $this->fetchCollection('leads');
        
        $bookings = $this->fetchCollection('bookings');
        if (empty($bookings)) {
            $bookings = $this->fetchCollection('bookins');
        }

        $mail = $this->fetchCollection('mail');
        if (empty($mail)) {
            $mail = $this->fetchCollection('mails');
        }

        $syncedDays = 0;
        $totalConvs = count($conversations);
        $totalAiQueries = 0;
        $totalTokens = 0;

        // Group conversations by organization_id and date
        $grouped = [];
        $knownOrgIds = Organization::pluck('id')->all();
        $fallbackOrgId = $knownOrgIds[0] ?? '01a0ca0a-90e0-7257-a23c-4d5c723aff99';

        foreach ($conversations as $conv) {
            $orgId = $conv['organization_id'] ?? null;

            if (! $orgId || ! in_array($orgId, $knownOrgIds, true)) {
                $orgId = $fallbackOrgId;
            }

            if (! $orgId) {
                continue;
            }

            $rawDate = $conv['created_at'] ?? $conv['session_started_at'] ?? $conv['_create_time'] ?? now()->toDateString();
            try {
                $date = Carbon::parse($rawDate)->toDateString();
            } catch (\Exception $e) {
                $date = Carbon::today()->toDateString();
            }

            $aiQueries = max((int) ($conv['ai_query_count'] ?? 0), 0);
            if ($aiQueries === 0 && ($conv['mode'] ?? '') === 'ai') {
                $aiQueries = 1;
            }

            $promptTokens = $aiQueries * 350;
            $completionTokens = $aiQueries * 450;
            $tokens = $promptTokens + $completionTokens;
            if ($tokens === 0) {
                $tokens = 200;
                $promptTokens = 100;
                $completionTokens = 100;
            }

            $key = "{$orgId}_{$date}";
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'organization_id' => $orgId,
                    'usage_date' => $date,
                    'conversations_count' => 0,
                    'queries_count' => 0,
                    'prompt_tokens' => 0,
                    'completion_tokens' => 0,
                    'total_tokens' => 0,
                    'cost_estimate' => 0.0,
                ];
            }

            $grouped[$key]['conversations_count'] += 1;
            $grouped[$key]['queries_count'] += max(1, $aiQueries);
            $grouped[$key]['prompt_tokens'] += $promptTokens;
            $grouped[$key]['completion_tokens'] += $completionTokens;
            $grouped[$key]['total_tokens'] += $tokens;
            $grouped[$key]['cost_estimate'] += round(($tokens / 1000) * 0.0005, 4);

            $totalAiQueries += $aiQueries;
            $totalTokens += $tokens;
        }

        // Upsert into organization_chat_usages
        foreach ($grouped as $entry) {
            OrganizationChatUsage::updateOrCreate(
                [
                    'organization_id' => $entry['organization_id'],
                    'usage_date' => $entry['usage_date'],
                ],
                [
                    'queries_count' => $entry['queries_count'],
                    'prompt_tokens' => $entry['prompt_tokens'],
                    'completion_tokens' => $entry['completion_tokens'],
                    'total_tokens' => $entry['total_tokens'],
                    'cost_estimate' => $entry['cost_estimate'],
                ]
            );
            $syncedDays++;
        }

        // Update total counters on OrganizationSettings
        $orgTotals = OrganizationChatUsage::query()
            ->selectRaw('organization_id, SUM(queries_count) as total_q, SUM(total_tokens) as total_tok, SUM(cost_estimate) as total_cost')
            ->groupBy('organization_id')
            ->get();

        foreach ($orgTotals as $row) {
            $settings = OrganizationSetting::firstOrCreate(['organization_id' => $row->organization_id]);
            $update = [
                'usage_queries_count' => (int) $row->total_q,
            ];
            if (Schema::hasColumn('organization_settings', 'total_tokens_used')) {
                $update['total_tokens_used'] = (int) $row->total_tok;
            }
            if (Schema::hasColumn('organization_settings', 'usage_amount_due')) {
                $update['usage_amount_due'] = (float) $row->total_cost;
            }
            $settings->update($update);
        }

        // Bridge Firestore conversations to Firebase Realtime Database for aprilo-agent
        $rtdbSynced = $this->syncToRealtimeDatabase($conversations, $messages);

        // Also mirror Firestore `leads` into MySQL `marketing_leads`
        try {
            $this->syncLeadsToDatabase(true);
        } catch (\Throwable $e) {
            Log::info('FirebaseSyncService leads DB sync note: ' . $e->getMessage());
        }

        $result = [
            'total_conversations' => $totalConvs,
            'total_customers' => count($customers),
            'total_messages' => count($messages),
            'total_leads' => count($leads),
            'total_bookings' => count($bookings),
            'total_mail' => count($mail),
            'total_ai_queries' => $totalAiQueries,
            'total_tokens' => $totalTokens,
            'synced_daily_records' => $syncedDays,
            'rtdb_synced' => $rtdbSynced,
            'last_synced_at' => now()->toIso8601String(),
        ];

        Cache::put($cacheKey, $result, 60);

        return $result;
    }

    /**
     * Bridge Firestore conversations to Realtime Database so desktop/native agent receives them live.
     */
    public function syncToRealtimeDatabase(array $conversations, array $messages = []): bool
    {
        if (empty($this->rtdbBaseUrl)) {
            return false;
        }

        try {
            $groupedConvs = [];
            foreach ($conversations as $conv) {
                $orgId = $conv['organization_id'] ?? null;
                $cid = $conv['id'] ?? null;
                if (! $cid || ! $orgId) {
                    continue;
                }

                $groupedConvs[$orgId][$cid] = [
                    'id' => $cid,
                    'conversation_id' => $cid,
                    'organization_id' => $orgId,
                    'customer_id' => $conv['customer_id'] ?? 'cust_unknown',
                    'customer_name' => $conv['customer_name'] ?? 'Website Visitor',
                    'channel' => $conv['channel'] ?? 'website',
                    'mode' => $conv['mode'] ?? 'ai',
                    'status' => $conv['status'] ?? 'open',
                    'page_title' => $conv['page_title'] ?? '',
                    'page_url' => $conv['page_url'] ?? '',
                    'assigned_agent_id' => $conv['assigned_agent_id'] ?? null,
                    'assigned_agent_name' => $conv['assigned_agent_name'] ?? null,
                    'last_message_preview' => $conv['last_message_preview'] ?? '',
                    'created_at' => $conv['created_at'] ?? $conv['session_started_at'] ?? now()->toIso8601String(),
                    'last_message_at' => $conv['last_message_at'] ?? now()->toIso8601String(),
                    'human_requested_at' => $conv['human_requested_at'] ?? null,
                    'ai_resolved' => (bool) ($conv['ai_resolved'] ?? false),
                    'ai_query_count' => (int) ($conv['ai_query_count'] ?? 0),
                    'wait_time_seconds' => (int) ($conv['wait_time_seconds'] ?? 0),
                    'is_typing' => false,
                ];
            }

            foreach ($groupedConvs as $orgId => $convList) {
                // Write to primary tenant UUID
                Http::withoutVerifying()->timeout(10)->patch(
                    "{$this->rtdbBaseUrl}/tenants/{$orgId}/conversations.json",
                    $convList
                );

                // Also write to org_aprilo_infotech alias for agent app compatibility
                if ($orgId === '01a0ca0a-90e0-7257-a23c-4d5c723aff99') {
                    Http::withoutVerifying()->timeout(10)->patch(
                        "{$this->rtdbBaseUrl}/tenants/org_aprilo_infotech/conversations.json",
                        $convList
                    );
                }

                // If any conversation is human_pending, push human requested alert event
                foreach ($convList as $c) {
                    if (($c['mode'] ?? '') === 'human_pending' || ($c['status'] ?? '') === 'waiting') {
                        $eventId = 'evt_' . preg_replace('/[^a-zA-Z0-9_]/', '', $c['id']);
                        $eventData = [
                            'id' => $eventId,
                            'type' => 'HUMAN_REQUESTED',
                            'event' => 'HUMAN_REQUESTED',
                            'conversation_id' => $c['id'],
                            'customer_name' => $c['customer_name'] ?? 'Website Visitor',
                            'status' => 'pending',
                            'created_at' => $c['human_requested_at'] ?? now()->toIso8601String(),
                        ];
                        Http::withoutVerifying()->timeout(5)->patch(
                            "{$this->rtdbBaseUrl}/tenants/{$orgId}/events/{$eventId}.json",
                            $eventData
                        );
                        if ($orgId === '01a0ca0a-90e0-7257-a23c-4d5c723aff99') {
                            Http::withoutVerifying()->timeout(5)->patch(
                                "{$this->rtdbBaseUrl}/tenants/org_aprilo_infotech/events/{$eventId}.json",
                                $eventData
                            );
                        }
                    }
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('FirebaseSyncService: Error mirroring conversations to RTDB', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Hit Cloud Firestore and Firebase Realtime Database to trigger Live Agent escalation for a tenant.
     */
    public function escalateToLiveAgent(
        string $orgId,
        string $conversationId,
        string $customerName,
        string $reason,
        string $customerEmail = "",
        ?string $assignedAgentId = null,
        ?string $assignedAgentName = null
    ): bool {
        $now = now()->toIso8601String();
        $cleanCid = preg_replace('/[^a-zA-Z0-9_-]/', '', $conversationId);
        $emailPart = !empty($customerEmail) ? " ({$customerEmail})" : "";
        $messageText = "Live Agent requested by {$customerName}{$emailPart}. Reason: {$reason}";

        // 1. Write message to Cloud Firestore
        if (!empty($this->firestoreBaseUrl) && !empty($this->apiKey)) {
            try {
                Http::withoutVerifying()->timeout(8)->post(
                    "{$this->firestoreBaseUrl}/messages?key={$this->apiKey}",
                    [
                        'fields' => [
                            'conversation_id' => ['stringValue' => $cleanCid],
                            'organization_id' => ['stringValue' => $orgId],
                            'sender_type' => ['stringValue' => 'user'],
                            'sender_name' => ['stringValue' => $customerName],
                            'message_type' => ['stringValue' => 'human_request'],
                            'content' => ['stringValue' => $messageText],
                            'reason' => ['stringValue' => $reason],
                            'customer_email' => ['stringValue' => $customerEmail],
                            'status' => ['stringValue' => 'pending'],
                            'created_at' => ['stringValue' => $now],
                        ]
                    ]
                );

                // Ensure the conversation document exists and is updated in Firestore
                $convFields = [
                    'id' => ['stringValue' => $cleanCid],
                    'conversation_id' => ['stringValue' => $cleanCid],
                    'organization_id' => ['stringValue' => $orgId],
                    'customer_name' => ['stringValue' => $customerName],
                    'customer_email' => ['stringValue' => $customerEmail],
                    'mode' => ['stringValue' => 'human_pending'],
                    'status' => ['stringValue' => 'waiting'],
                    'last_message_preview' => ['stringValue' => $messageText],
                    'human_requested_at' => ['stringValue' => $now],
                    'last_message_at' => ['stringValue' => $now],
                    'updated_at' => ['stringValue' => $now],
                ];
                if (!empty($assignedAgentId)) {
                    $convFields['assigned_agent_id'] = ['stringValue' => $assignedAgentId];
                }
                if (!empty($assignedAgentName)) {
                    $convFields['assigned_agent_name'] = ['stringValue' => $assignedAgentName];
                }

                Http::withoutVerifying()->timeout(8)->patch(
                    "{$this->firestoreBaseUrl}/conversations/{$cleanCid}?key={$this->apiKey}",
                    ['fields' => $convFields]
                );
            } catch (\Throwable $e) {
                Log::warning('FirebaseSyncService: Error updating live agent escalation in Firestore: ' . $e->getMessage());
            }
        }

        // 2. Write to Firebase Realtime Database scoped strictly to this tenant organization
        if (!empty($this->rtdbBaseUrl)) {
            try {
                // Update conversation mode to human_pending
                $convPatch = [
                    'id' => $cleanCid,
                    'conversation_id' => $cleanCid,
                    'organization_id' => $orgId,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'mode' => 'human_pending',
                    'status' => 'waiting',
                    'last_message_preview' => $messageText,
                    'human_requested_at' => $now,
                    'last_message_at' => $now,
                ];
                if (!empty($assignedAgentId)) {
                    $convPatch['assigned_agent_id'] = $assignedAgentId;
                }
                if (!empty($assignedAgentName)) {
                    $convPatch['assigned_agent_name'] = $assignedAgentName;
                }

                Http::withoutVerifying()->timeout(8)->patch(
                    "{$this->rtdbBaseUrl}/tenants/{$orgId}/conversations/{$cleanCid}.json",
                    $convPatch
                );

                // Push human requested event for tenant agent notification
                $eventId = 'evt_' . $cleanCid;
                $eventData = [
                    'id' => $eventId,
                    'type' => 'HUMAN_REQUESTED',
                    'event' => 'HUMAN_REQUESTED',
                    'conversation_id' => $cleanCid,
                    'customer_name' => $customerName,
                    'reason' => $reason,
                    'status' => 'pending',
                    'created_at' => $now,
                ];
                if (!empty($assignedAgentId)) {
                    $eventData['assigned_agent_id'] = $assignedAgentId;
                }
                if (!empty($assignedAgentName)) {
                    $eventData['assigned_agent_name'] = $assignedAgentName;
                }

                Http::withoutVerifying()->timeout(5)->patch(
                    "{$this->rtdbBaseUrl}/tenants/{$orgId}/events/{$eventId}.json",
                    $eventData
                );

                // Push message to tenant conversation messages thread
                $msgKey = 'msg_' . time() . '_' . substr(md5(uniqid()), 0, 6);
                Http::withoutVerifying()->timeout(5)->put(
                    "{$this->rtdbBaseUrl}/tenants/{$orgId}/messages/{$cleanCid}/{$msgKey}.json",
                    [
                        'id' => $msgKey,
                        'conversation_id' => $cleanCid,
                        'sender_type' => 'user',
                        'sender_name' => $customerName,
                        'message_type' => 'human_request',
                        'content' => $messageText,
                        'created_at' => $now,
                        'status' => 'delivered',
                    ]
                );

                return true;
            } catch (\Throwable $e) {
                Log::warning('FirebaseSyncService: Error posting live agent escalation to RTDB: ' . $e->getMessage());
            }
        }

        return false;
    }

    /**
     * Push user message directly to Firebase Realtime Database for active human chats.
     */
    public function pushUserMessageToRealtime(
        string $orgId,
        string $conversationId,
        string $message,
        string $senderName = 'Website Visitor'
    ): bool {
        if (empty($this->rtdbBaseUrl)) {
            return false;
        }

        $now = now()->toIso8601String();
        $cleanCid = preg_replace('/[^a-zA-Z0-9_-]/', '', $conversationId);
        $msgKey = 'msg_' . time() . '_' . substr(md5(uniqid()), 0, 6);

        try {
            Http::withoutVerifying()->timeout(5)->put(
                "{$this->rtdbBaseUrl}/tenants/{$orgId}/messages/{$cleanCid}/{$msgKey}.json",
                [
                    'id' => $msgKey,
                    'conversation_id' => $cleanCid,
                    'sender_type' => 'user',
                    'sender_name' => $senderName,
                    'message_type' => 'text',
                    'content' => $message,
                    'created_at' => $now,
                    'status' => 'delivered',
                ]
            );

            Http::withoutVerifying()->timeout(5)->patch(
                "{$this->rtdbBaseUrl}/tenants/{$orgId}/conversations/{$cleanCid}.json",
                [
                    'last_message_preview' => $message,
                    'last_message_at' => $now,
                ]
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('FirebaseSyncService: Error pushing user message to RTDB: ' . $e->getMessage());
            return false;
        }
    }
}

