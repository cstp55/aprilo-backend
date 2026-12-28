<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HrHiringRequirement;
use App\Models\HrRequirementSkill;
use App\Models\HrSourceConnection;
use App\Services\Hr\CandidateDeduplicationService;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HrSourceSettingsController extends Controller
{
    public function __construct(
        private readonly RecruitmentConnectorRegistry $registry,
        private readonly CandidateDeduplicationService $deduplicator,
    ) {}

    public function index(Request $request): View
    {
        $org = $request->user()->organization;
        abort_unless($org, 403, 'Organization context is required to manage HR sourcing plugins.');

        $connections = $this->registry
            ->ensureDefaultConnections($org)
            ->map(fn (HrSourceConnection $c): array => $this->registry->sanitizeForClient($c))
            ->values();

        return view('admin.hr.sources', compact('connections', 'org'));
    }

    public function update(Request $request, HrSourceConnection $sourceConnection): RedirectResponse
    {
        abort_unless(
            $sourceConnection->organization_id === $request->user()->organization_id,
            403,
            'Forbidden cross-organization access.'
        );

        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:120'],
            'plugin_endpoint_url' => ['nullable', 'url', 'max:500'],
            'test_endpoint_url' => ['nullable', 'url', 'max:500'],
            'auth_type' => ['nullable', 'in:bearer,api_key_header,none'],
            'auth_header' => ['nullable', 'string', 'max:80'],
            'auth_prefix' => ['nullable', 'string', 'max:40'],
            'http_method' => ['nullable', 'in:GET,POST'],
            'response_items_path' => ['nullable', 'string', 'max:120'],
            'client_id' => ['nullable', 'string', 'max:160'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'access_token' => ['nullable', 'string', 'max:1000'],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'recruiter_org_urn' => ['nullable', 'string', 'max:200'],
            'recruiter_id' => ['nullable', 'string', 'max:160'],
            'account_id' => ['nullable', 'string', 'max:160'],
            'engine' => ['nullable', 'in:serpapi,google_cse,tavily,brave'],
            'cse_id' => ['nullable', 'string', 'max:160'],
            'target_domains' => ['nullable', 'string', 'max:500'],
            'max_results' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $this->registry->saveConfig($sourceConnection, array_merge($validated, ['activate' => true]));

        return redirect()
            ->route('admin.hr.sources')
            ->with('status', "Saved encrypted configuration for {$sourceConnection->display_name}.");
    }

    public function storePlugin(Request $request): RedirectResponse
    {
        $org = $request->user()->organization;
        abort_unless($org, 403);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'provider_key' => ['nullable', 'string', 'max:64'],
            'plugin_endpoint_url' => ['required', 'url', 'max:500'],
            'http_method' => ['required', 'in:GET,POST'],
            'auth_type' => ['required', 'in:bearer,api_key_header,none'],
            'auth_header' => ['nullable', 'string', 'max:80'],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'response_items_path' => ['nullable', 'string', 'max:120'],
            'field_map_json' => ['nullable', 'string'],
        ]);

        $fieldMap = null;
        if (! empty($validated['field_map_json'])) {
            $decoded = json_decode($validated['field_map_json'], true);
            if (is_array($decoded)) {
                $fieldMap = $decoded;
            }
        }

        $connection = $this->registry->registerCustomPlugin($org, [
            ...$validated,
            'field_map' => $fieldMap,
        ], $request->user()->id);

        return redirect()
            ->route('admin.hr.sources')
            ->with('status', "Registered new sourcing plugin '{$connection->display_name}' ({$connection->provider_key}).");
    }

    public function test(Request $request, HrSourceConnection $sourceConnection): RedirectResponse
    {
        abort_unless(
            $sourceConnection->organization_id === $request->user()->organization_id,
            403
        );

        $result = $this->registry->testConnection($sourceConnection);

        return redirect()
            ->route('admin.hr.sources')
            ->with('status', ($result['ok'] ? 'PASS: ' : 'CHECK: ').$result['message']);
    }

    public function destroy(Request $request, HrSourceConnection $sourceConnection): RedirectResponse
    {
        abort_unless(
            $sourceConnection->organization_id === $request->user()->organization_id && $sourceConnection->provider_type === 'custom_plugin',
            403
        );

        $name = $sourceConnection->display_name;
        $sourceConnection->delete();

        return redirect()
            ->route('admin.hr.sources')
            ->with('status', "Removed custom sourcing plugin '{$name}'.");
    }

    public function runWebSearch(Request $request): RedirectResponse
    {
        $org = $request->user()->organization;
        abort_unless($org, 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'skills' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'auto_import' => ['nullable'],
        ]);

        $webConn = $this->registry->ensureDefaultConnections($org)->firstWhere('provider_key', 'web_search');
        if (! $webConn || $webConn->status !== HrSourceConnection::STATUS_ACTIVE) {
            return redirect()
                ->route('admin.hr.sources')
                ->with('status', 'CHECK: Configure your Web Search API Key (SerpAPI, Google CSE, Tavily, or Brave) and save before running X-Ray search.');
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

        if ($request->boolean('auto_import') && count($profiles) > 0) {
            $importSummary = $this->deduplicator->upsertBatch($org, $profiles, 'web_search');
        }

        $msg = $importSummary
            ? sprintf(
                'Web Search X-Ray found %d profile(s): %d new candidate(s) created, %d duplicate(s) merged.',
                count($profiles),
                $importSummary['created'],
                $importSummary['merged']
            )
            : sprintf('Web Search X-Ray found %d public profile(s).', count($profiles));

        return redirect()
            ->route('admin.hr.sources')
            ->with('status', $msg)
            ->with('xray_results', $profiles);
    }
}
