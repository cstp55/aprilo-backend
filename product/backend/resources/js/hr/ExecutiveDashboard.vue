<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    hrBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
    bootstrapData: { type: Object, required: true },
});

const loading = ref(true);
const workflowSummary = ref({ total: 0, active: 0, draft: 0, by_category: [] });
const topWorkflows = ref([]);
const empAnalytics = ref({ total: 0, active: 0, by_department: [], by_work_mode: [] });
const requirements = ref([]);
const mailSummary = ref({ today_total: 0, all_time_total: 0, unread_count: 0, urgent_today: 0, breakdown: [] });

// Right-Side Live Database-Backed AI HR Co-Pilot State
const copilotInput = ref('');
const copilotBusy = ref(false);
const copilotMessages = ref([
    {
        role: 'assistant',
        text: 'I am connected to your live Aprilo HR database. Ask me for today\'s HR mail summary, top candidates, onboarding blockers, asset/PO status, or tell me to create a new hiring requirement.',
    },
]);

const apiFetch = async (path, options = {}) => {
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': props.csrfToken,
        },
        ...options,
    });
    if (!res.ok) return {};
    return res.json();
};

const loadOverview = async () => {
    loading.value = true;
    try {
        const [wfRes, empRes, reqRes, mailRes] = await Promise.all([
            apiFetch('/workflows-studio?per_page=5'),
            apiFetch('/employees-directory?per_page=10'),
            apiFetch('/requirements?per_page=5'),
            apiFetch('/mail?range=today&per_page=10'),
        ]);
        workflowSummary.value = wfRes.summary || workflowSummary.value;
        topWorkflows.value = wfRes.data || [];
        empAnalytics.value = empRes.analytics || empAnalytics.value;
        requirements.value = reqRes.data || [];
        mailSummary.value = mailRes.summary || mailSummary.value;
    } finally {
        loading.value = false;
    }
};

const sendCopilot = async (preset = null) => {
    const text = (preset || copilotInput.value).trim();
    if (!text || copilotBusy.value) return;

    copilotMessages.value.push({ role: 'user', text });
    if (!preset) copilotInput.value = '';
    copilotBusy.value = true;

    try {
        const res = await apiFetch('/copilot', {
            method: 'POST',
            body: JSON.stringify({ prompt: text }),
        });
        const payload = res.data || {};
        copilotMessages.value.push({
            role: 'assistant',
            text: payload.answer || 'No response received.',
            action: payload.action_taken || null,
        });
        if (payload.action_taken?.type === 'requirement_created') {
            await loadOverview();
        }
    } finally {
        copilotBusy.value = false;
    }
};

// SVG Funnel Graphics Data
const funnelSteps = computed(() => {
    const f = props.bootstrapData.funnel || {};
    const maxVal = Math.max(1, f.applied || 0, f.screened || 0, f.shortlisted || 0, f.interviewed || 0, f.offered || 0, f.hired || 0);
    return [
        { label: 'Applied', count: f.applied || 0, pct: Math.round(((f.applied || 0) / maxVal) * 100), color: '#059669' },
        { label: 'Screened', count: f.screened || 0, pct: Math.round(((f.screened || 0) / maxVal) * 100), color: '#10b981' },
        { label: 'Shortlisted', count: f.shortlisted || 0, pct: Math.round(((f.shortlisted || 0) / maxVal) * 100), color: '#0d9488' },
        { label: 'Interviewed', count: f.interviewed || 0, pct: Math.round(((f.interviewed || 0) / maxVal) * 100), color: '#0284c7' },
        { label: 'Offered', count: f.offered || 0, pct: Math.round(((f.offered || 0) / maxVal) * 100), color: '#2563eb' },
        { label: 'Hired', count: f.hired || 0, pct: Math.round(((f.hired || 0) / maxVal) * 100), color: '#0f172a' },
    ];
});

// SVG Donut Chart Slices for Department Workforce Distribution
const deptColors = ['#059669', '#0284c7', '#4f46e5', '#d97706', '#0f172a', '#64748b'];
const donutSlices = computed(() => {
    const list = (empAnalytics.value.by_department || []).slice(0, 6);
    const total = Math.max(1, list.reduce((acc, d) => acc + Number(d.count || 0), 0));
    const circumference = 2 * Math.PI * 42;
    let offset = 0;
    return list.map((d, idx) => {
        const val = Number(d.count || 0);
        const len = (val / total) * circumference;
        const slice = {
            label: d.label,
            count: val,
            pct: Math.round((val / total) * 100),
            color: deptColors[idx % deptColors.length],
            dashArray: `${len} ${circumference - len}`,
            dashOffset: -offset,
        };
        offset += len;
        return slice;
    });
});

const maxMailCat = computed(() => Math.max(1, ...(mailSummary.value.breakdown || []).map((b) => Math.max(b.today_count || 0, b.total_count || 0))));

const pendingApprovalsCount = computed(() => {
    const m = props.bootstrapData.metrics || {};
    return (m.pending_leaves || 0) + (m.pending_wfh || 0) + (m.open_special_requests || 0);
});

const copiedUrl = ref('');
const hoveredFunnelIdx = ref(null);
const hoveredDeptIdx = ref(null);
const hoveredMailCat = ref(null);

const activeDeptCenter = computed(() => {
    if (hoveredDeptIdx.value !== null && donutSlices.value[hoveredDeptIdx.value]) {
        const s = donutSlices.value[hoveredDeptIdx.value];
        return { value: s.count, label: s.label.length > 12 ? `${s.label.slice(0, 11)}…` : s.label, pct: `${s.pct}%` };
    }
    return { value: empAnalytics.value.total, label: 'Employees', pct: '' };
});
const copyPublicLink = async (url) => {
    try {
        await navigator.clipboard.writeText(url);
    } catch {
        // fallback ignored
    }
    copiedUrl.value = url;
    setTimeout(() => {
        if (copiedUrl.value === url) copiedUrl.value = '';
    }, 2200);
};

const awaitingReqApprovals = computed(() => requirements.value.filter((r) => !r.approved_at).length);

onMounted(loadOverview);
</script>

<template>
    <div class="exec-shell">
        <!-- LEFT / MAIN EXECUTIVE CANVAS -->
        <div class="exec-main">
            <header class="exec-head">
                <div>
                    <h1>HR Executive Overview</h1>
                    <p class="exec-sub">{{ bootstrapData.organization?.name }} · Live hiring, workforce, mail triage, and workflow intelligence.</p>
                </div>
                <div class="exec-actions">
                    <a :href="`${hrBase}/requirements`" class="btn-primary">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="margin-right: 6px;"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        New Requirement
                    </a>
                    <a :href="`${hrBase}/mail`" class="btn-outline">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 6px;"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        HR Mail Inbox
                    </a>
                </div>
            </header>

            <!-- KPI Strip -->
            <section class="kpi-row">
                <a :href="`${hrBase}/pipeline`" class="kpi-card anim-card" style="--stagger: 0;">
                    <div class="kpi-top">
                        <span class="kpi-label">New Applications Today</span>
                        <span class="ap-icon-badge sm">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ bootstrapData.metrics?.new_applications_today ?? 0 }}</strong>
                    <span class="kpi-foot">{{ bootstrapData.metrics?.new_portal_applications_today ?? 0 }} via Career Portal</span>
                </a>
                <a :href="`${hrBase}/requirements`" class="kpi-card anim-card" style="--stagger: 1;">
                    <div class="kpi-top">
                        <span class="kpi-label">Hiring Requirements</span>
                        <span class="ap-icon-badge sm blue">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ requirements.length }}</strong>
                    <span class="kpi-foot">{{ awaitingReqApprovals }} awaiting approval</span>
                </a>
                <a :href="`${hrBase}/mail`" class="kpi-card anim-card" style="--stagger: 2;">
                    <div class="kpi-top">
                        <span class="kpi-label">Today's HR Mails</span>
                        <span class="ap-icon-badge sm amber">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ mailSummary.today_total }}</strong>
                    <span class="kpi-foot">{{ mailSummary.unread_count }} unread · {{ mailSummary.urgent_today }} urgent</span>
                </a>
                <a :href="`${hrBase}/workflows`" class="kpi-card anim-card" style="--stagger: 3;">
                    <div class="kpi-top">
                        <span class="kpi-label">Active Workflows</span>
                        <span class="ap-icon-badge sm violet">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="6" r="3"/><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M6 9v6M18 9a9 9 0 0 1-9 9"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ workflowSummary.active }}</strong>
                    <span class="kpi-foot">{{ workflowSummary.total }} total pipelines</span>
                </a>
                <a :href="`${hrBase}/employees-directory`" class="kpi-card anim-card" style="--stagger: 4;">
                    <div class="kpi-top">
                        <span class="kpi-label">Total Workforce</span>
                        <span class="ap-icon-badge sm teal">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ empAnalytics.total }}</strong>
                    <span class="kpi-foot">{{ empAnalytics.active }} active employees</span>
                </a>
                <a :href="`${hrBase}/approvals`" class="kpi-card anim-card" style="--stagger: 5;">
                    <div class="kpi-top">
                        <span class="kpi-label">Pending Approvals</span>
                        <span class="ap-icon-badge sm rose">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </span>
                    </div>
                    <strong class="kpi-val">{{ pendingApprovalsCount }}</strong>
                    <span class="kpi-foot">Leaves &amp; WFH</span>
                </a>
            </section>

            <!-- Visual SVG Graphics Row -->
            <section class="charts-grid">
                <!-- Graphic 1: SVG Stepped Recruitment Funnel -->
                <div class="panel anim-panel" style="--stagger: 2;">
                    <div class="panel-head">
                        <div class="panel-title-wrap">
                            <span class="ap-icon-badge sm">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                            </span>
                            <div>
                                <h2>Recruitment Funnel</h2>
                                <p class="muted-sm">
                                    <template v-if="hoveredFunnelIdx !== null && funnelSteps[hoveredFunnelIdx]">
                                        Stage: <strong>{{ funnelSteps[hoveredFunnelIdx].label }}</strong> · {{ funnelSteps[hoveredFunnelIdx].count }} candidates ({{ funnelSteps[hoveredFunnelIdx].pct }}% of top)
                                    </template>
                                    <template v-else>Live stage conversion across active applications</template>
                                </p>
                            </div>
                        </div>
                        <a :href="`${hrBase}/pipeline`" class="panel-link">Open Pipeline</a>
                    </div>
                    <div class="panel-body">
                        <svg viewBox="0 0 360 175" class="svg-chart" role="img" aria-label="Recruitment funnel chart" @mouseleave="hoveredFunnelIdx = null">
                            <g
                                v-for="(step, idx) in funnelSteps"
                                :key="step.label"
                                :transform="`translate(${idx * 60 + 8}, 0)`"
                                class="funnel-col"
                                :class="{
                                    'is-hovered': hoveredFunnelIdx === idx,
                                    'is-dimmed': hoveredFunnelIdx !== null && hoveredFunnelIdx !== idx,
                                }"
                                @mouseenter="hoveredFunnelIdx = idx"
                            >
                                <text x="22" y="14" text-anchor="middle" font-size="11" font-weight="700" :fill="hoveredFunnelIdx === idx ? step.color : '#0f172a'" class="funnel-num">{{ step.count }}</text>
                                <rect x="6" y="22" width="32" height="118" rx="6" fill="#f1f5f9" class="funnel-track" />
                                <rect
                                    x="6"
                                    :y="22 + (118 - Math.max(step.count > 0 ? 10 : 0, Math.round(step.pct * 1.18)))"
                                    width="32"
                                    :height="Math.max(step.count > 0 ? 10 : 0, Math.round(step.pct * 1.18))"
                                    rx="6"
                                    :fill="step.color"
                                    class="funnel-bar"
                                    :style="{ animationDelay: `${idx * 55}ms` }"
                                />
                                <text x="22" y="158" text-anchor="middle" font-size="9.5" :font-weight="hoveredFunnelIdx === idx ? '700' : '500'" :fill="hoveredFunnelIdx === idx ? '#0f172a' : '#475569'">{{ step.label }}</text>
                            </g>
                        </svg>
                    </div>
                </div>

                <!-- Graphic 2: SVG Workforce Department Donut Chart -->
                <div class="panel anim-panel" style="--stagger: 3;">
                    <div class="panel-head">
                        <div class="panel-title-wrap">
                            <span class="ap-icon-badge sm teal">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>
                            </span>
                            <div>
                                <h2>Workforce by Department</h2>
                                <p class="muted-sm">SQL-aggregated headcount ({{ empAnalytics.total }} employees)</p>
                            </div>
                        </div>
                        <a :href="`${hrBase}/employees-directory`" class="panel-link">Directory</a>
                    </div>
                    <div class="panel-body donut-layout" @mouseleave="hoveredDeptIdx = null">
                        <svg viewBox="0 0 110 110" class="donut-svg" role="img" aria-label="Workforce by department chart">
                            <circle cx="55" cy="55" r="42" fill="none" stroke="#f1f5f9" stroke-width="14" />
                            <circle
                                v-for="(s, idx) in donutSlices"
                                :key="s.label"
                                cx="55"
                                cy="55"
                                r="42"
                                fill="none"
                                :stroke="s.color"
                                :stroke-width="hoveredDeptIdx === idx ? 17 : 14"
                                :stroke-dasharray="s.dashArray"
                                :stroke-dashoffset="s.dashOffset"
                                transform="rotate(-90 55 55)"
                                class="donut-slice"
                                :class="{ 'is-dimmed': hoveredDeptIdx !== null && hoveredDeptIdx !== idx }"
                                @mouseenter="hoveredDeptIdx = idx"
                            />
                            <text x="55" y="52" text-anchor="middle" font-size="16" font-weight="700" fill="#0f172a">{{ activeDeptCenter.value }}</text>
                            <text x="55" y="64" text-anchor="middle" font-size="7.8" fill="#64748b">{{ activeDeptCenter.label }}</text>
                            <text v-if="activeDeptCenter.pct" x="55" y="73" text-anchor="middle" font-size="7.5" font-weight="700" fill="#059669">{{ activeDeptCenter.pct }}</text>
                        </svg>
                        <div class="donut-legend">
                            <div v-if="donutSlices.length === 0" class="muted-sm">No department data yet.</div>
                            <div
                                v-for="(s, idx) in donutSlices"
                                :key="s.label"
                                class="legend-row"
                                :class="{ 'is-hovered': hoveredDeptIdx === idx }"
                                @mouseenter="hoveredDeptIdx = idx"
                            >
                                <span class="legend-dot" :style="{ background: s.color }"></span>
                                <span class="legend-lbl">{{ s.label }}</span>
                                <strong>{{ s.count }} ({{ s.pct }}%)</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Today's HR Mail Triage Graphic + Active Workflows -->
            <section class="charts-grid">
                <div class="panel anim-panel" style="--stagger: 4;">
                    <div class="panel-head">
                        <div class="panel-title-wrap">
                            <span class="ap-icon-badge sm amber">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                            </span>
                            <div>
                                <h2>HR Mail Categories (Today vs. Total)</h2>
                                <p class="muted-sm">Auto-categorized after HR Read Approval</p>
                            </div>
                        </div>
                        <a :href="`${hrBase}/mail`" class="panel-link">Open HR Mail</a>
                    </div>
                    <div class="panel-body">
                        <div class="bar-list">
                            <div
                                v-for="(b, idx) in mailSummary.breakdown"
                                :key="b.category"
                                class="bar-row"
                                :class="{ 'is-hovered': hoveredMailCat === b.category }"
                                @mouseenter="hoveredMailCat = b.category"
                                @mouseleave="hoveredMailCat = null"
                            >
                                <span class="bar-label">{{ b.label }}</span>
                                <div class="bar-track">
                                    <div
                                        class="bar-fill emerald"
                                        :style="{
                                            width: `${Math.max(b.total_count > 0 ? 5 : 0, Math.round((b.total_count / maxMailCat) * 100))}%`,
                                            animationDelay: `${idx * 45}ms`,
                                        }"
                                    ></div>
                                </div>
                                <strong class="bar-val">{{ b.today_count }} / {{ b.total_count }}</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel anim-panel" style="--stagger: 5;">
                    <div class="panel-head">
                        <div class="panel-title-wrap">
                            <span class="ap-icon-badge sm violet">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="6" r="3"/><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M6 9v6M18 9a9 9 0 0 1-9 9"/></svg>
                            </span>
                            <div>
                                <h2>Active Workflows &amp; Pipelines</h2>
                                <p class="muted-sm">Top {{ topWorkflows.length }} of {{ workflowSummary.total }} configured</p>
                            </div>
                        </div>
                        <a :href="`${hrBase}/workflows`" class="panel-link">All Workflows</a>
                    </div>
                    <div class="panel-body">
                        <div v-if="topWorkflows.length === 0" class="muted-sm">No workflows configured yet.</div>
                        <div v-else class="summary-list">
                            <a v-for="wf in topWorkflows" :key="wf.id" :href="`${hrBase}/workflows`" class="summary-item">
                                <div class="summary-left">
                                    <span class="summary-ico">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                                    </span>
                                    <div>
                                        <strong>{{ wf.name }}</strong>
                                        <div class="muted-sm">{{ wf.category }} · {{ (wf.steps_json || []).length }} steps · {{ wf.executions_count || 0 }} runs</div>
                                    </div>
                                </div>
                                <span :class="['pill', wf.is_active ? 'emerald' : 'slate']">{{ wf.is_active ? 'Active' : 'Draft' }}</span>
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Public Career Portal & Shareable Job Links (Moved to Bottom Section) -->
            <section v-if="bootstrapData.publicLinks?.career_portal_url" class="panel anim-panel" style="--stagger: 6;">
                <div class="panel-head">
                    <div class="panel-title-wrap">
                        <span class="ap-icon-badge sm blue">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        </span>
                        <div>
                            <h2>Public Career Portal &amp; Shareable Job Links</h2>
                            <p class="muted-sm">Share your public hiring page or direct job posting links with candidates on LinkedIn, WhatsApp, or email.</p>
                        </div>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn-outline sm" @click="copyPublicLink(bootstrapData.publicLinks.career_portal_url)">
                            {{ copiedUrl === bootstrapData.publicLinks.career_portal_url ? 'Copied!' : 'Copy Career Page' }}
                        </button>
                        <a :href="bootstrapData.publicLinks.career_portal_url" target="_blank" class="btn-primary sm">Open Public Page</a>
                    </div>
                </div>
                <div class="panel-body">
                    <div class="share-url-row">
                        <span class="muted-sm">Organization Career Page:</span>
                        <code class="share-code">{{ bootstrapData.publicLinks.career_portal_url }}</code>
                    </div>
                    <div v-if="(bootstrapData.publicLinks.job_links || []).length > 0" class="job-link-list">
                        <div v-for="jl in bootstrapData.publicLinks.job_links.slice(0, 6)" :key="jl.id" class="job-link-item">
                            <div>
                                <strong>{{ jl.title }}</strong>
                                <div class="muted-sm">{{ jl.location || 'India' }} · {{ jl.openings_count || 1 }} opening(s)</div>
                            </div>
                            <div style="display: flex; gap: 6px; align-items: center;">
                                <button type="button" class="btn-outline sm" @click="copyPublicLink(jl.url)">
                                    {{ copiedUrl === jl.url ? 'Copied!' : 'Copy Job Link' }}
                                </button>
                                <a :href="jl.url" target="_blank" class="panel-link">Open</a>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- RIGHT-SIDE LIVE DATABASE-BACKED AI HR CO-PILOT -->
        <aside class="copilot-dock">
            <div class="copilot-head">
                <div class="panel-title-wrap">
                    <span class="ap-icon-badge sm">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4M8 16h.01M16 16h.01"/></svg>
                    </span>
                    <div>
                        <h2>Aprilo AI HR Co-Pilot</h2>
                        <p class="muted-sm">Live database queries &amp; task execution</p>
                    </div>
                </div>
                <span class="pill emerald" style="gap: 5px; align-items: center;">
                    <span class="ap-live-dot"></span>
                    Live DB
                </span>
            </div>

            <div class="copilot-chips">
                <button type="button" @click="sendCopilot('Give me today\'s HR mail summary')">Today's HR mail summary</button>
                <button type="button" @click="sendCopilot('Show top Java candidates')">Top Java candidates</button>
                <button type="button" @click="sendCopilot('Show onboarding & eKYC blockers')">Onboarding &amp; eKYC blockers</button>
                <button type="button" @click="sendCopilot('Show asset & procurement status')">Asset &amp; PO status</button>
            </div>

            <div class="copilot-feed">
                <div v-for="(m, idx) in copilotMessages" :key="idx" :class="['cp-msg', m.role]">
                    <div class="cp-text">{{ m.text }}</div>
                    <a v-if="m.action?.url" :href="m.action.url" class="cp-action-link">Open {{ m.action.code }} →</a>
                </div>
                <div v-if="copilotBusy" class="cp-msg assistant">Querying live tenant database...</div>
            </div>

            <form class="copilot-form" @submit.prevent="sendCopilot()">
                <input
                    v-model="copilotInput"
                    class="cp-input"
                    placeholder="Ask anything or say 'Create requirement: 3 Java devs in Hyderabad'..."
                >
                <button type="submit" class="btn-primary sm" :disabled="copilotBusy || !copilotInput.trim()">Send</button>
            </form>
        </aside>
    </div>
</template>

<style scoped>
.exec-shell { display: grid; grid-template-columns: 1fr 340px; gap: 18px; align-items: start; color: #0f172a; }
@media (max-width: 1180px) { .exec-shell { grid-template-columns: 1fr; } }

.exec-main { display: flex; flex-direction: column; gap: 18px; min-width: 0; }
.exec-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; }
.exec-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.exec-sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.exec-actions { display: flex; gap: 8px; }
.btn-primary { display: inline-flex; align-items: center; background: #059669; color: #ffffff; border: 0; padding: 8px 14px; border-radius: 7px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
.btn-primary.sm { padding: 7px 12px; font-size: 12.5px; }
.btn-outline { display: inline-flex; align-items: center; background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; padding: 8px 14px; border-radius: 7px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
.btn-outline.sm { padding: 6px 11px; font-size: 12px; }
.share-url-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
.share-code { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 9px; font-size: 12px; color: #0f172a; word-break: break-all; }
.job-link-list { display: flex; flex-direction: column; gap: 8px; }
.job-link-item { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 9px 12px; background: #f8fafc; border: 1px solid #f1f5f9; border-radius: 8px; font-size: 12.5px; }

.kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.kpi-card { display: flex; flex-direction: column; gap: 6px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; text-decoration: none; color: inherit; }
.kpi-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.kpi-label { font-size: 12px; font-weight: 600; color: #475569; line-height: 1.3; }
.kpi-val { font-size: 25px; font-weight: 700; font-variant-numeric: tabular-nums; transition: color 180ms ease; }
.kpi-card:hover .kpi-val { color: #059669; }
.kpi-foot { font-size: 11.5px; color: #64748b; }

.anim-card, .anim-panel {
    animation: apRiseIn 340ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    animation-delay: calc(var(--stagger, 0) * 42ms);
}

.charts-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 900px) { .charts-grid { grid-template-columns: 1fr; } }

.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.panel-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; padding: 13px 16px; border-bottom: 1px solid #f1f5f9; }
.panel-title-wrap { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
.panel-head h2 { margin: 0; font-size: 14.5px; font-weight: 700; }
.panel-link { font-size: 12px; font-weight: 600; color: #059669; text-decoration: none; white-space: nowrap; transition: transform 160ms ease, color 160ms ease; }
.panel-link:hover { transform: translateX(2px); color: #047857; }
.panel-body { padding: 14px 16px; }
.muted-sm { font-size: 12px; color: #64748b; margin: 2px 0 0; }

.svg-chart { width: 100%; height: auto; display: block; }
.funnel-col { cursor: pointer; transition: opacity 180ms ease; }
.funnel-col.is-dimmed { opacity: 0.45; }
.funnel-bar {
    transform-box: fill-box;
    transform-origin: center bottom;
    animation: apBarGrowY 460ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    transition: filter 180ms ease, transform 200ms cubic-bezier(0.2, 0.8, 0.2, 1);
}
.funnel-col.is-hovered .funnel-bar {
    filter: brightness(1.08) drop-shadow(0 4px 8px rgba(5, 150, 105, 0.28));
    transform: scaleY(1.03);
}
.funnel-num { transition: fill 160ms ease; }

.donut-layout { display: flex; align-items: center; gap: 16px; }
.donut-svg { width: 132px; height: 132px; flex-shrink: 0; overflow: visible; }
.donut-slice {
    cursor: pointer;
    transition: stroke-width 180ms ease, opacity 180ms ease, filter 180ms ease;
}
.donut-slice.is-dimmed { opacity: 0.35; }
.donut-legend { flex: 1; display: flex; flex-direction: column; gap: 5px; font-size: 12px; }
.legend-row {
    display: flex; align-items: center; gap: 8px; padding: 4px 7px; border-radius: 7px;
    cursor: pointer; transition: background-color 150ms ease, transform 150ms ease;
}
.legend-row:hover, .legend-row.is-hovered { background: #f0fdf4; transform: translateX(3px); }
.legend-dot { width: 9px; height: 9px; border-radius: 999px; flex-shrink: 0; }
.legend-lbl { flex: 1; color: #334155; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.bar-list { display: flex; flex-direction: column; gap: 6px; }
.bar-row {
    display: grid; grid-template-columns: 125px 1fr 56px; align-items: center; gap: 10px;
    font-size: 12px; padding: 4px 6px; border-radius: 7px; transition: background-color 150ms ease, transform 150ms ease;
}
.bar-row.is-hovered { background: #f0fdf4; transform: translateX(2px); }
.bar-label { color: #334155; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bar-track { height: 9px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
.bar-fill.emerald {
    height: 100%; background: #059669; border-radius: 999px;
    transform-origin: left center;
    animation: apBarGrowX 440ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    transition: filter 160ms ease;
}
.bar-row.is-hovered .bar-fill.emerald { filter: brightness(1.12); }
.bar-val { text-align: right; font-variant-numeric: tabular-nums; }

.summary-list { display: flex; flex-direction: column; gap: 8px; }
.summary-item { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 9px 11px; border: 1px solid #f1f5f9; border-radius: 8px; background: #f8fafc; font-size: 12.5px; text-decoration: none; color: inherit; }
.summary-left { display: flex; align-items: center; gap: 9px; min-width: 0; }
.summary-ico { width: 26px; height: 26px; border-radius: 7px; background: #ecfdf5; color: #059669; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.slate { background: #e2e8f0; color: #334155; }

/* Right-Side Sticky Co-Pilot Dock */
.copilot-dock { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; display: flex; flex-direction: column; height: calc(100vh - 110px); min-height: 520px; position: sticky; top: 18px; overflow: hidden; transition: border-color 200ms ease, box-shadow 200ms ease; }
.copilot-dock:hover { border-color: rgba(22, 167, 101, 0.35); box-shadow: 0 12px 28px -16px rgba(23, 42, 53, 0.18); }
.copilot-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 14px 16px; border-bottom: 1px solid #f1f5f9; background: #f8fafc; }
.copilot-head h2 { margin: 0; font-size: 15px; font-weight: 700; }
.copilot-chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 14px; border-bottom: 1px solid #f1f5f9; }
.copilot-chips button { background: #f8fafc; border: 1px solid #cbd5e1; color: #1e293b; border-radius: 999px; padding: 4px 10px; font-size: 11.5px; font-weight: 500; cursor: pointer; transition: transform 150ms ease, border-color 150ms ease, background-color 150ms ease, color 150ms ease; }
.copilot-chips button:hover { border-color: #059669; background: #ecfdf5; color: #065f46; transform: translateY(-1px); }
.copilot-feed { flex: 1; overflow-y: auto; padding: 14px; display: flex; flex-direction: column; gap: 10px; }
.cp-msg { padding: 10px 12px; border-radius: 10px; font-size: 12.5px; line-height: 1.5; white-space: pre-wrap; }
.cp-msg.assistant { background: #f8fafc; border: 1px solid #e2e8f0; color: #0f172a; }
.cp-msg.user { background: #059669; color: #ffffff; align-self: flex-end; max-width: 88%; }
.cp-action-link { display: inline-block; margin-top: 6px; font-weight: 600; color: #059669; text-decoration: none; }
.copilot-form { display: flex; gap: 8px; padding: 12px; border-top: 1px solid #e2e8f0; background: #ffffff; }
.cp-input { flex: 1; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 10px; font-size: 12.5px; }
</style>
