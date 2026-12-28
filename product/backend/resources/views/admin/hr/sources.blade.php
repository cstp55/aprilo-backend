@extends('admin.layout')

@section('title', 'HR Sourcing Plugins & Web Search Configuration')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow" style="color: #16A765;">Aprilo HR · Pluggable Sourcing Architecture</div>
            <h1>LinkedIn, Naukri.com, Web Search &amp; Custom Plugins</h1>
            <p class="help">
                Configure your LinkedIn &amp; Naukri.com plugins, enable Web Search X-ray sourcing, or add any future job-portal plugin with zero code changes.
                All ingested candidates pass through <strong>Zero-Duplicate Deduplication</strong> (email, phone, LinkedIn/profile URL &amp; external ID) before entering <code>hr_candidates</code>.
            </p>
        </div>
    </div>

    @if (session('status'))
        <div class="card" style="margin-bottom: 18px; border-left: 4px solid #16A765; background: #F0FDF4;">
            <strong>{{ session('status') }}</strong>
        </div>
    @endif

    @if ($errors->any())
        <div class="card" style="margin-bottom: 18px; border-left: 4px solid #C2410C; background: #FFF7ED;">
            <strong>Please fix the following errors:</strong>
            <ul style="margin: 6px 0 0 18px; font-size: 13px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Existing & Built-in Connectors -->
    <div class="grid grid-2" style="gap: 20px; margin-bottom: 28px;">
        @foreach ($connections as $conn)
            @if (in_array($conn['provider_key'], ['internal_pool', 'demo_talent_pool'], true))
                @continue
            @endif
            @php
                $cfg = $conn['config'] ?? [];
                $statusColor = $conn['status'] === 'active' ? '#16A765' : ($conn['status'] === 'error' ? '#C2410C' : '#64748B');
            @endphp

            <div class="card" style="border-top: 4px solid {{ $statusColor }};">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;">
                    <div>
                        <h2 style="font-size: 16px; font-weight: 700; margin: 0;">{{ $conn['display_name'] }}</h2>
                        <div style="font-size: 11px; color: var(--muted); margin-top: 3px;">
                            Key: <code>{{ $conn['provider_key'] }}</code> · Type: <strong>{{ $conn['provider_type'] }}</strong>
                        </div>
                    </div>
                    <span class="pill" style="font-size: 11px; background: {{ $conn['status'] === 'active' ? '#DCFCE7' : '#F1F5F9' }}; color: {{ $statusColor }}; text-transform: uppercase;">
                        {{ str_replace('_', ' ', $conn['status']) }}
                    </span>
                </div>

                @if (! empty($conn['last_error']))
                    <div style="font-size: 12px; color: #C2410C; background: #FFF7ED; padding: 8px 10px; border-radius: 6px; margin-bottom: 12px;">
                        {{ $conn['last_error'] }}
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.hr.sources.update', $conn['id']) }}" style="display: flex; flex-direction: column; gap: 10px;">
                    @csrf
                    @method('PUT')

                    @if ($conn['provider_key'] === 'linkedin_recruiter')
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">LinkedIn Plugin / Partner API Endpoint URL</label>
                            <input type="url" name="plugin_endpoint_url" value="{{ $cfg['plugin_endpoint_url'] ?? '' }}" placeholder="https://your-linkedin-plugin.example.com/api/search" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Client ID</label>
                                <input type="text" name="client_id" value="{{ $cfg['client_id'] ?? '' }}" placeholder="Optional OAuth Client ID" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Recruiter Org URN</label>
                                <input type="text" name="recruiter_org_urn" value="{{ $cfg['recruiter_org_urn'] ?? '' }}" placeholder="urn:li:organization:12345" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                            </div>
                        </div>
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">Access Token / Plugin API Key {{ $conn['has_access_token'] || $conn['has_api_key'] ? '(Saved — leave blank to keep)' : '' }}</label>
                            <input type="password" name="access_token" placeholder="Encrypted at rest via Laravel Crypt" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                    @elseif ($conn['provider_key'] === 'naukri_rms')
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">Naukri.com Plugin / RMS Endpoint URL</label>
                            <input type="url" name="plugin_endpoint_url" value="{{ $cfg['plugin_endpoint_url'] ?? '' }}" placeholder="https://your-naukri-plugin.example.com/api/candidates" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Recruiter ID</label>
                                <input type="text" name="recruiter_id" value="{{ $cfg['recruiter_id'] ?? '' }}" placeholder="Naukri Recruiter ID" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Account ID</label>
                                <input type="text" name="account_id" value="{{ $cfg['account_id'] ?? '' }}" placeholder="Naukri Account ID" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                            </div>
                        </div>
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">API Key / Partner Token {{ $conn['has_api_key'] ? '(Saved — leave blank to keep)' : '' }}</label>
                            <input type="password" name="api_key" placeholder="Encrypted at rest via Laravel Crypt" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                    @elseif ($conn['provider_key'] === 'web_search')
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Search Engine</label>
                                <select name="engine" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                                    @foreach (['serpapi' => 'SerpAPI (Google)', 'google_cse' => 'Google Custom Search (CSE)', 'tavily' => 'Tavily AI Search', 'brave' => 'Brave Search API'] as $engKey => $engLabel)
                                        <option value="{{ $engKey }}" {{ ($cfg['engine'] ?? 'serpapi') === $engKey ? 'selected' : '' }}>{{ $engLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size: 12px; font-weight: 600;">Google CSE ID (if Google CSE)</label>
                                <input type="text" name="cse_id" value="{{ $cfg['cse_id'] ?? '' }}" placeholder="Optional cx ID" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                            </div>
                        </div>
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">Target Domains (comma-separated)</label>
                            <input type="text" name="target_domains" value="{{ $cfg['target_domains'] ?? 'linkedin.com/in, github.com, naukri.com' }}" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">Search API Key {{ $conn['has_api_key'] ? '(Saved — leave blank to keep)' : '' }}</label>
                            <input type="password" name="api_key" placeholder="Encrypted at rest" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                    @else
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">Plugin Endpoint URL</label>
                            <input type="url" name="plugin_endpoint_url" value="{{ $cfg['plugin_endpoint_url'] ?? '' }}" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                        <div>
                            <label style="font-size: 12px; font-weight: 600;">API Key / Bearer Token {{ $conn['has_api_key'] ? '(Saved — leave blank to keep)' : '' }}</label>
                            <input type="password" name="api_key" placeholder="Leave blank to keep existing key" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        </div>
                    @endif

                    <div style="font-size: 11px; color: var(--muted); background: #f8fafc; padding: 8px; border-radius: 6px;">
                        Zero-Duplicate Push API: <code>POST {{ url('/api/v1/hr/sources/' . $conn['id'] . '/ingest') }}</code>
                    </div>

                    <div style="display: flex; gap: 8px; margin-top: 4px;">
                        <button type="submit" class="button" style="width: auto; padding: 8px 14px; background: #16A765;">Save Configuration</button>
                    </div>
                </form>

                <div style="display: flex; gap: 8px; margin-top: 10px; border-top: 1px solid #f1f5f9; padding-top: 10px;">
                    <form method="POST" action="{{ route('admin.hr.sources.test', $conn['id']) }}">
                        @csrf
                        <button type="submit" class="button" style="width: auto; padding: 6px 12px; background: #141923; font-size: 12px;">Test Connection</button>
                    </form>
                    @if ($conn['provider_type'] === 'custom_plugin')
                        <form method="POST" action="{{ route('admin.hr.sources.destroy', $conn['id']) }}" onsubmit="return confirm('Remove this custom plugin?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button" style="width: auto; padding: 6px 12px; background: #C2410C; font-size: 12px;">Remove Plugin</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <!-- Add Any Future Custom Plugin -->
    <div class="card" style="border-left: 4px solid #0F52BA;">
        <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 6px 0;">+ Register Future Sourcing Plugin (Zero-Code Adapter)</h2>
        <p class="help" style="margin-bottom: 16px;">
            Connect any future job board, ATS, or Chrome extension plugin (Indeed, Foundit, Wellfound, Instahyre, Hirist, etc.) by providing its API endpoint, auth header, and JSON field map.
        </p>

        <form method="POST" action="{{ route('admin.hr.sources.plugins.store') }}" class="grid grid-2" style="gap: 14px;">
            @csrf
            <div>
                <label style="font-size: 12px; font-weight: 600;">Plugin Display Name</label>
                <input type="text" name="display_name" required placeholder="e.g. Foundit Talent Plugin" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">Plugin Endpoint URL</label>
                <input type="url" name="plugin_endpoint_url" required placeholder="https://api.example.com/v1/candidates/search" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">HTTP Method &amp; Auth Type</label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <select name="http_method" style="padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        <option value="POST">POST</option>
                        <option value="GET">GET</option>
                    </select>
                    <select name="auth_type" style="padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
                        <option value="bearer">Bearer Token</option>
                        <option value="api_key_header">Custom Header Key</option>
                        <option value="none">None</option>
                    </select>
                </div>
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">API Key / Bearer Secret</label>
                <input type="password" name="api_key" placeholder="Encrypted at rest" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">Response Items Path (dot notation)</label>
                <input type="text" name="response_items_path" value="data" placeholder="data or candidates" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">Custom Field Map JSON (optional)</label>
                <input type="text" name="field_map_json" placeholder='{"name":"full_name","email":"contact.email","phone":"mobile","skills":"skill_list"}' style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
            </div>
            <div style="grid-column: span 2;">
                <button type="submit" class="button" style="width: auto; padding: 10px 18px; background: #0F52BA;">Register Custom Plugin</button>
            </div>
        </form>
    </div>

    <!-- Live Boolean X-Ray Web Search Runner -->
    <div class="card" style="margin-top: 24px; border-left: 4px solid #16A765;">
        <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 6px 0;">Live LinkedIn / Web X-Ray Candidate Search</h2>
        <p class="help" style="margin-bottom: 14px;">
            Search publicly indexed <code>linkedin.com/in</code> and <code>github.com</code> profiles using your configured Web Search API and import directly into <code>hr_candidates</code> with zero duplicates.
        </p>

        <form method="POST" action="{{ route('admin.hr.sources.web-search') }}" class="grid grid-3" style="gap: 12px; align-items: end;">
            @csrf
            <div>
                <label style="font-size: 12px; font-weight: 600;">Target Role / Title</label>
                <input type="text" name="title" required placeholder="e.g. Senior Java Backend Engineer" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">Skills (comma-separated)</label>
                <input type="text" name="skills" placeholder="Java, Spring Boot, Microservices" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div>
                <label style="font-size: 12px; font-weight: 600;">Location</label>
                <input type="text" name="location" placeholder="Bangalore" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;">
            </div>
            <div style="grid-column: span 2; display: flex; align-items: center; gap: 8px;">
                <input id="autoImportCheck" type="checkbox" name="auto_import" value="1" checked>
                <label for="autoImportCheck" style="font-size: 12px;">Auto-import found profiles into Candidate DB (Zero Duplicates — merges existing email/phone/URL)</label>
            </div>
            <div style="text-align: right;">
                <button type="submit" class="button" style="width: auto; padding: 9px 16px; background: #16A765;">Run Web X-Ray Search</button>
            </div>
        </form>

        @if (session('xray_results') && count(session('xray_results')) > 0)
            <div style="margin-top: 16px; border-top: 1px solid #e2e8f0; padding-top: 12px;">
                <h3 style="font-size: 14px; font-weight: 700; margin: 0 0 8px 0;">Discovered Public Profiles</h3>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    @foreach (session('xray_results') as $prof)
                        <div style="padding: 10px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; font-size: 12px;">
                            <strong>{{ $prof['candidate_name'] ?? 'Candidate' }}</strong>
                            @if (! empty($prof['profile_url']))
                                · <a href="{{ $prof['profile_url'] }}" target="_blank" style="color: #0F52BA; text-decoration: underline;">View Profile</a>
                            @endif
                            <div style="color: var(--muted); margin-top: 3px;">{{ $prof['profile_summary'] ?? $prof['current_title'] ?? '' }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <!-- 1-Click Recruiter Chrome Extension Guide -->
    <div class="card" style="margin-top: 24px; border-left: 4px solid #141923;">
        <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 6px 0;">1-Click Recruiter Chrome Extension (LinkedIn &amp; Naukri)</h2>
        <p class="help" style="margin-bottom: 10px;">
            Recruiters browsing LinkedIn or Naukri.com can save any visible candidate profile to Aprilo HR in 1 click with automatic zero-duplicate detection.
        </p>
        <ol style="margin: 0 0 0 18px; font-size: 13px; line-height: 1.7;">
            <li>Open <code>chrome://extensions</code> and enable <strong>Developer mode</strong>.</li>
            <li>Click <strong>Load unpacked</strong> and select <code>extensions/aprilo-hr-sourcer</code> inside your Aprilo backend folder.</li>
            <li>Sign in with your Aprilo HR email &amp; password using Backend URL <code>{{ url('/') }}</code>.</li>
            <li>Visit any LinkedIn or Naukri profile and click <strong>Save to Aprilo HR (Zero Duplicates)</strong>.</li>
        </ol>
    </div>
@endsection
