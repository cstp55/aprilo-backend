<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrHiringRequirement;
use App\Models\HrRequirementSkill;
use App\Models\HrSourceConnection;
use App\Services\Hr\CandidateDeduplicationService;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SourceConnectionController extends Controller
{
    public function __construct(
        private readonly RecruitmentConnectorRegistry $registry,
        private readonly CandidateDeduplicationService $deduplicator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $connections = $this->registry
            ->ensureDefaultConnections($request->user()->organization)
            ->map(fn (HrSourceConnection $c): array => $this->registry->sanitizeForClient($c))
            ->values();

        return response()->json([
            'data' => $connections,
        ]);
    }

    public function update(Request $request, HrSourceConnection $sourceConnection): JsonResponse
    {
        if ($sourceConnection->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: source connection belongs to another organization.');
        }

        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:120'],
            'plugin_endpoint_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'test_endpoint_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'auth_type' => ['sometimes', 'in:bearer,api_key_header,none'],
            'auth_header' => ['sometimes', 'nullable', 'string', 'max:80'],
            'auth_prefix' => ['sometimes', 'nullable', 'string', 'max:40'],
            'http_method' => ['sometimes', 'in:GET,POST'],
            'response_items_path' => ['sometimes', 'nullable', 'string', 'max:120'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:160'],
            'client_secret' => ['sometimes', 'nullable', 'string', 'max:500'],
            'access_token' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'api_key' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'recruiter_org_urn' => ['sometimes', 'nullable', 'string', 'max:200'],
            'recruiter_id' => ['sometimes', 'nullable', 'string', 'max:160'],
            'account_id' => ['sometimes', 'nullable', 'string', 'max:160'],
            'engine' => ['sometimes', 'in:serpapi,google_cse,tavily,brave'],
            'cse_id' => ['sometimes', 'nullable', 'string', 'max:160'],
            'target_domains' => ['sometimes', 'nullable', 'string', 'max:500'],
            'max_results' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'field_map' => ['sometimes', 'nullable', 'array'],
            'activate' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->registry->saveConfig($sourceConnection, $validated);

        return response()->json([
            'data' => $this->registry->sanitizeForClient($updated),
        ]);
    }

    public function storePlugin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'provider_key' => ['nullable', 'string', 'max:64'],
            'plugin_endpoint_url' => ['required', 'url', 'max:500'],
            'test_endpoint_url' => ['nullable', 'url', 'max:500'],
            'http_method' => ['sometimes', 'in:GET,POST'],
            'auth_type' => ['sometimes', 'in:bearer,api_key_header,none'],
            'auth_header' => ['nullable', 'string', 'max:80'],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'response_items_path' => ['nullable', 'string', 'max:120'],
            'field_map' => ['nullable', 'array'],
        ]);

        $connection = $this->registry->registerCustomPlugin(
            $request->user()->organization,
            $validated,
            $request->user()->id
        );

        return response()->json([
            'data' => $this->registry->sanitizeForClient($connection),
        ], 201);
    }

    public function test(Request $request, HrSourceConnection $sourceConnection): JsonResponse
    {
        if ($sourceConnection->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: source connection belongs to another organization.');
        }

        $result = $this->registry->testConnection($sourceConnection);

        return response()->json([
            'data' => $result,
            'connection' => $this->registry->sanitizeForClient($sourceConnection->fresh()),
        ]);
    }

    /**
     * Ingest candidates pushed from a LinkedIn/Naukri/Custom plugin or Web Search
     * with strict zero-duplicate guarantee on `hr_candidates`.
     */
    public function ingest(Request $request, HrSourceConnection $sourceConnection): JsonResponse
    {
        if ($sourceConnection->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: source connection belongs to another organization.');
        }

        $validated = $request->validate([
            'candidates' => ['required', 'array', 'min:1', 'max:200'],
            'candidates.*.name' => ['required', 'string', 'max:160'],
            'candidates.*.email' => ['nullable', 'email', 'max:160'],
            'candidates.*.phone' => ['nullable', 'string', 'max:40'],
            'candidates.*.profile_url' => ['nullable', 'string', 'max:500'],
            'candidates.*.external_ref' => ['nullable', 'string', 'max:160'],
            'candidates.*.current_company' => ['nullable', 'string', 'max:160'],
            'candidates.*.current_title' => ['nullable', 'string', 'max:160'],
            'candidates.*.location' => ['nullable', 'string', 'max:160'],
            'candidates.*.experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'candidates.*.skills' => ['nullable', 'array'],
            'candidates.*.profile_summary' => ['nullable', 'string', 'max:2000'],
        ]);

        $summary = $this->deduplicator->upsertBatch(
            $request->user()->organization,
            $validated['candidates'],
            $sourceConnection->provider_key
        );

        return response()->json(['data' => $summary]);
    }

    public function destroy(Request $request, HrSourceConnection $sourceConnection): JsonResponse
    {
        if ($sourceConnection->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: source connection belongs to another organization.');
        }
        if ($sourceConnection->provider_type !== 'custom_plugin') {
            return response()->json(['message' => 'Built-in connectors cannot be deleted; disable them instead.'], 422);
        }

        $sourceConnection->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * Run a live Boolean X-Ray Web Search (LinkedIn / GitHub / Naukri) and optionally
     * auto-import all results into `hr_candidates` with zero-duplicate merging.
     */
    public function runWebSearch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'skills' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'auto_import' => ['sometimes', 'boolean'],
        ]);

        $org = $request->user()->organization;
        $connections = $this->registry->ensureDefaultConnections($org);
        $webConn = $connections->firstWhere('provider_key', 'web_search');

        if (! $webConn || $webConn->status !== HrSourceConnection::STATUS_ACTIVE) {
            return response()->json([
                'message' => 'Configure and activate Web Search Sourcing first (SerpAPI, Google CSE, Tavily, or Brave).',
            ], 422);
        }

        $connector = $this->registry->resolve('web_search', $webConn);
        $requirement = new HrHiringRequirement([
            'title' => $validated['title'],
            'location' => $validated['location'] ?? null,
        ]);

        $skillModels = collect(array_filter(array_map('trim', explode(',', (string) ($validated['skills'] ?? '')))))
            ->map(fn (string $name): HrRequirementSkill => new HrRequirementSkill(['skill_name' => $name]));

        $profiles = $connector ? $connector->search($webConn, $requirement, $skillModels) : [];

        $importSummary = null;
        if (! empty($validated['auto_import']) && count($profiles) > 0) {
            $importSummary = $this->deduplicator->upsertBatch($org, $profiles, 'web_search');
        }

        return response()->json([
            'data' => [
                'found' => count($profiles),
                'profiles' => $profiles,
                'import_summary' => $importSummary,
            ],
        ]);
    }
}
