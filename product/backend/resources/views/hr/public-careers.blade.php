<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Careers at {{ $brand?->company_display_name ?: $organization->name }}</title>
    <style>
        body { margin: 0; font-family: 'Inter', system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; }
        .hero { background: #ffffff; border-bottom: 1px solid #e2e8f0; border-top: 5px solid {{ $brand?->primary_color ?: '#059669' }}; padding: 32px 20px; }
        .container { max-width: 960px; margin: 0 auto; }
        .hero-row { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
        .hero h1 { margin: 0; font-size: 26px; color: {{ $brand?->secondary_color ?: '#0f172a' }}; }
        .hero p { margin: 6px 0 0; color: #475569; font-size: 14px; }
        .main { padding: 28px 20px 60px; }
        .job-grid { display: flex; flex-direction: column; gap: 16px; }
        .job-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; }
        .job-card.featured { border-color: {{ $brand?->primary_color ?: '#059669' }}; box-shadow: 0 4px 18px rgba(5, 150, 105, 0.08); }
        .job-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; }
        .job-top h2 { margin: 0; font-size: 18px; }
        .meta { font-size: 13px; color: #64748b; margin-top: 4px; }
        .chips { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
        .chip { background: #f1f5f9; color: #334155; font-size: 11.5px; font-weight: 600; padding: 3px 9px; border-radius: 999px; }
        .desc { font-size: 13.5px; color: #334155; line-height: 1.6; margin-top: 12px; white-space: pre-line; }
        .btn { background: {{ $brand?->primary_color ?: '#059669' }}; color: #ffffff; border: 0; border-radius: 8px; padding: 9px 16px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
        .apply-form { margin-top: 16px; padding-top: 16px; border-top: 1px solid #f1f5f9; display: none; }
        .apply-form.open { display: block; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media (max-width: 680px) { .grid-2 { grid-template-columns: 1fr; } }
        label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 4px; }
        input[type="text"], input[type="email"], input[type="number"], input[type="file"] { width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 10px; font-size: 13px; background: #fff; }
        .field { margin-bottom: 10px; }
        .msg { margin-top: 10px; padding: 10px 12px; border-radius: 8px; font-size: 13px; display: none; }
        .msg.ok { display: block; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .msg.err { display: block; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .empty { text-align: center; padding: 48px 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; color: #64748b; }
        .popup-bg { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.62); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; padding: 20px; z-index: 9999; }
        .popup-bg.open { display: flex; }
        .popup-card { width: min(480px, 100%); background: #ffffff; border-radius: 16px; padding: 28px; text-align: center; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.3); }
        .popup-check { width: 56px; height: 56px; border-radius: 999px; background: #d1fae5; color: #059669; font-size: 28px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 14px; }
        .popup-card h2 { margin: 0 0 8px; font-size: 21px; color: #0f172a; }
        .popup-card p { margin: 0 0 14px; font-size: 14px; color: #475569; line-height: 1.6; }
        .popup-ref { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; font-size: 12.5px; color: #334155; margin-bottom: 18px; }
    </style>
</head>
<body>
    <header class="hero">
        <div class="container hero-row">
            <div>
                <h1>Careers at {{ $brand?->company_display_name ?: $organization->name }}</h1>
                <p>{{ $brand?->company_tagline ?: 'Explore open roles and apply directly to our hiring team.' }}</p>
            </div>
            <div style="font-size: 12.5px; color: #64748b;">
                {{ $jobs->count() }} open position(s) · Powered by Aprilo HR
            </div>
        </div>
    </header>

    <main class="main">
        <div class="container">
            @if ($jobs->isEmpty())
                <div class="empty">No open vacancies published right now. Please check back soon.</div>
            @else
                <div class="job-grid">
                    @foreach ($jobs as $job)
                        @php $isFocused = $selectedJobSlug && $selectedJobSlug === $job->slug; @endphp
                        <article class="job-card {{ $isFocused ? 'featured' : '' }}" id="job-{{ $job->slug }}">
                            <div class="job-top">
                                <div>
                                    <h2>{{ $job->title }}</h2>
                                    <div class="meta">
                                        {{ $job->department?->name ?? 'General' }} · {{ $job->location ?: 'India' }} · {{ ucfirst(str_replace('_', ' ', $job->employment_type ?? 'full_time')) }} · {{ $job->openings_count ?? 1 }} opening(s)
                                    </div>
                                </div>
                                <button type="button" class="btn" onclick="document.getElementById('form-{{ $job->id }}').classList.toggle('open')">
                                    Apply Now
                                </button>
                            </div>

                            @if (!empty($job->skills_required))
                                <div class="chips">
                                    @foreach ($job->skills_required as $sk)
                                        <span class="chip">{{ $sk }}</span>
                                    @endforeach
                                </div>
                            @endif

                            @if ($job->description)
                                <div class="desc">{{ $job->description }}</div>
                            @endif

                            <form
                                id="form-{{ $job->id }}"
                                class="apply-form {{ $isFocused ? 'open' : '' }}"
                                onsubmit="submitApplication(event, '{{ url('/api/v1/hr/public/careers/' . $orgSlug . '/jobs/' . $job->id . '/apply') }}', '{{ $job->id }}')"
                            >
                                <div class="grid-2">
                                    <div class="field"><label>Full Name *</label><input name="name" type="text" required placeholder="Your full name"></div>
                                    <div class="field"><label>Email Address *</label><input name="email" type="email" required placeholder="you@example.com"></div>
                                </div>
                                <div class="grid-2">
                                    <div class="field"><label>Phone</label><input name="phone" type="text" placeholder="+91-98XXXXXXXX"></div>
                                    <div class="field"><label>Current Location</label><input name="location" type="text" placeholder="Hyderabad"></div>
                                </div>
                                <div class="grid-2">
                                    <div class="field"><label>Total Experience (Years)</label><input name="experience_years" type="number" step="0.5" min="0" placeholder="4.5"></div>
                                    <div class="field"><label>Upload Resume (PDF / DOCX / TXT)</label><input name="resume" type="file" accept=".pdf,.doc,.docx,.txt"></div>
                                </div>
                                <div class="field">
                                    <label style="display: flex; align-items: center; gap: 6px; font-weight: 400;">
                                        <input type="checkbox" name="consent_given" value="1" required>
                                        I consent to {{ $brand?->company_display_name ?: $organization->name }} processing my application for recruitment purposes.
                                    </label>
                                </div>
                                <button type="submit" class="btn">Submit Application</button>
                                <div id="msg-{{ $job->id }}" class="msg"></div>
                            </form>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </main>

    <!-- Congratulations Confirmation Popup Modal -->
    <div id="success-popup" class="popup-bg" onclick="if(event.target === this) closeSuccessPopup()">
        <div class="popup-card">
            <div class="popup-check">✓</div>
            <h2>Congratulations! Application Received</h2>
            <p id="popup-message">Thank you for applying. Our HR team has received your profile and will contact you soon.</p>
            <div id="popup-ref" class="popup-ref"></div>
            <button type="button" class="btn" onclick="closeSuccessPopup()">Done</button>
        </div>
    </div>

    <script>
        function closeSuccessPopup() {
            document.getElementById('success-popup').classList.remove('open');
        }

        async function submitApplication(e, url, jobId) {
            e.preventDefault();
            const form = e.target;
            const msgEl = document.getElementById('msg-' + jobId);
            msgEl.className = 'msg';
            msgEl.textContent = '';

            const fd = new FormData(form);
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: fd,
                });
                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                    throw new Error(firstErr || payload.message || 'Application failed.');
                }
                const d = payload.data || {};
                form.reset();
                form.classList.remove('open');
                document.getElementById('popup-message').textContent =
                    `Thank you for applying for ${d.job_title || 'this role'} at ${d.company_name || 'our company'}. Our hiring team will review your profile and contact you soon.`;
                document.getElementById('popup-ref').innerHTML =
                    `<strong>Confirmation sent to:</strong> ${d.candidate_email || 'your email'}<br><strong>Tracking Reference:</strong> <code>${d.tracking_token || 'Recorded'}</code>`;
                document.getElementById('success-popup').classList.add('open');
            } catch (err) {
                msgEl.className = 'msg err';
                msgEl.textContent = err.message;
            }
        }
    </script>
</body>
</html>
