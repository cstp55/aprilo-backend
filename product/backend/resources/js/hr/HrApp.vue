<script setup>
import { ref, computed, onMounted } from 'vue';
import ExecutiveDashboard from './ExecutiveDashboard.vue';
import RequirementSourcingPanel from './RequirementSourcingPanel.vue';
import WorkflowStudioPanel from './WorkflowStudioPanel.vue';
import EmployeeDirectoryPanel from './EmployeeDirectoryPanel.vue';
import HrSettingsPanel from './HrSettingsPanel.vue';
import AssetManagementPanel from './AssetManagementPanel.vue';
import ProcurementPanel from './ProcurementPanel.vue';
import ResourceIntelligencePanel from './ResourceIntelligencePanel.vue';
import OnboardingPipelinePanel from './OnboardingPipelinePanel.vue';
import HrMailInboxPanel from './HrMailInboxPanel.vue';
import PayrollBenefitsPanel from './PayrollBenefitsPanel.vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    hrBase: { type: String, default: '/admin/hr' },
    csrfToken: { type: String, required: true },
    initialTab: { type: String, default: 'overview' },
});

const activeTab = ref(props.initialTab);
const loading = ref(true);
const busy = ref(false);
const toast = ref({ text: '', type: 'success' });
const searchQuery = ref('');
const pipelineSearch = ref('');
const selectedJobFilter = ref('all');
const pipelineView = ref('active'); // active | best_fit | rejected

// Manual Add Candidate + Resume AI Evaluation Drawer
const candidateDrawerOpen = ref(false);
const candidateResumeFile = ref(null);
const candidateForm = ref({
    job_posting_id: '',
    name: '',
    email: '',
    phone: '',
    location: 'Hyderabad',
    current_company: '',
    experience_years: 4,
    expected_ctc: '',
    source: 'hr_mail',
    skills_csv: '',
    resume_text: '',
});

const openCandidateDrawer = () => {
    if (!candidateForm.value.job_posting_id && data.value.jobs.length > 0) {
        candidateForm.value.job_posting_id = data.value.jobs[0].id;
    }
    candidateResumeFile.value = null;
    candidateDrawerOpen.value = true;
};

const onCandidateResumeSelected = (e) => {
    candidateResumeFile.value = e.target.files?.[0] || null;
};

const submitCandidateIntake = async () => {
    busy.value = true;
    try {
        const fd = new FormData();
        Object.entries(candidateForm.value).forEach(([k, v]) => {
            if (v !== null && v !== undefined && String(v).trim() !== '') {
                fd.append(k, String(v));
            }
        });
        if (candidateResumeFile.value) {
            fd.append('resume_file', candidateResumeFile.value);
        }
        const res = await fetch(`${props.apiBase}/candidates/evaluate-intake`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': props.csrfToken },
            body: fd,
        });
        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
            throw new Error(firstErr || payload.message || 'Candidate evaluation failed.');
        }
        candidateDrawerOpen.value = false;
        candidateForm.value = { job_posting_id: data.value.jobs[0]?.id || '', name: '', email: '', phone: '', location: 'Hyderabad', current_company: '', experience_years: 4, expected_ctc: '', source: 'hr_mail', skills_csv: '', resume_text: '' };
        candidateResumeFile.value = null;
        showToast(payload.message || 'Candidate added and evaluated by AI.');
        await loadWorkspace();
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        busy.value = false;
    }
};

const fitCategoryLabel = (cat) => ({
    best_fit: 'Best Fit',
    strong_fit: 'Strong Fit',
    potential_fit: 'Potential Fit',
    low_fit: 'Low Fit',
}[cat] || 'Evaluated');

const restoreRejectedCandidate = async (app) => {
    app.stage = 'screening';
    await changeAppStage(app);
};

const generateCandidatePortalPassword = async (app) => {
    const candidateId = app.candidate_id || app.id;
    busy.value = true;
    try {
        const res = await fetch(`${props.apiBase}/candidates/${candidateId}/generate-password`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrfToken },
            body: JSON.stringify({}),
        });
        const payload = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(payload.message || 'Could not generate candidate password.');
        const pwd = payload.data?.temporary_password;
        const email = payload.data?.candidate_email || app.email;
        try { await navigator.clipboard.writeText(`Email: ${email} | Password: ${pwd}`); } catch {}
        showToast(`Portal password for ${email}: ${pwd} (copied to clipboard)`);
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        busy.value = false;
    }
};

// AI Co-Pilot state
const aiPrompt = ref('');
const aiAnswer = ref('');
const aiLoading = ref(false);

// ID Card Studio state
const idCardTheme = ref('emerald');
const selectedIdEmployeeId = ref('');

// Onboarding evidence notes map
const evidenceInputs = ref({});
const kycForm = ref({ checklist_id: '', verification_type: 'aadhaar', document_number: '' });

// Interview & Offer quick modals
const INTERVIEW_ROUND_TYPES = [
    { key: 'ai_round', label: 'AI-Round', mode: 'video', color: 'violet', defaultName: 'AI Screening Round' },
    { key: 'f2f_round', label: 'F2F-Round', mode: 'in_person', color: 'amber', defaultName: 'Face-to-Face Round' },
    { key: 'virtual_round', label: 'Virtual Round', mode: 'video', color: 'blue', defaultName: 'Virtual Video Round' },
    { key: 'managerial_round', label: 'Managerial-Round', mode: 'video', color: 'teal', defaultName: 'Managerial Assessment Round' },
    { key: 'hr_round', label: 'HR-Round', mode: 'video', color: 'emerald', defaultName: 'HR Culture & Offer Round' },
    { key: 'technical_round', label: 'Technical-Round', mode: 'video', color: 'slate', defaultName: 'Technical Deep-Dive Round' },
];

const roundTypeMeta = (key) => INTERVIEW_ROUND_TYPES.find((r) => r.key === key) || INTERVIEW_ROUND_TYPES[5];

const interviewModal = ref(null);
const interviewerSearch = ref('');
const interviewForm = ref({
    application_id: '',
    round_type: 'technical_round',
    round_name: 'Technical Deep-Dive Round',
    mode: 'video',
    meeting_link: 'https://meet.google.com/aprilo-hr',
    location: '',
    duration_minutes: 45,
    scheduled_at: '',
    interviewer_ids: [],
});
const offerModal = ref(null);
const offerForm = ref({ designation: '', total_ctc: 1500000, currency: 'INR', joining_date: '' });

const data = ref({
    organization: { name: '', slug: '' },
    hrSettings: { is_demo_expired: false, primary_color: '#059669', secondary_color: '#0f172a', activation_request_status: 'none', super_admin_response_message: null },
    actor: { name: '', role: '', is_manager: false },
    metrics: {},
    funnel: { applied: 0, screened: 0, shortlisted: 0, interviewed: 0, offered: 0, hired: 0 },
    topMissingSkills: [],
    aiRecommendations: [],
    departments: [],
    employees: [],
    leaves: [],
    wfhRequests: [],
    specialRequests: [],
    checklists: [],
    resignations: [],
    templates: [],
    issuedDocuments: [],
    jobs: [],
    applications: [],
    candidateStages: {},
    interviews: [],
    offers: [],
    workflows: [],
    workflowExecutions: [],
    portals: [],
});

const jobForm = ref({
    title: 'Java Developer (Spring Boot & Microservices)',
    department_id: '',
    employment_type: 'full_time',
    work_mode: 'hybrid',
    location: 'Bengaluru / Remote India',
    experience_range: '3-6 years',
    salary_range: '₹12L - ₹18L LPA',
    skills_csv: 'Java, Spring Boot, Microservices, MySQL, Kubernetes, Kafka',
    description: '',
    openings_count: 3,
});
const syncJobId = ref('');
const docForm = ref({ user_id: '', template_id: '' });

const tabs = [
    { id: 'overview', label: 'AI Command Center' },
    { id: 'requirements', label: 'Requirements & AI Sourcing' },
    { id: 'hiring', label: 'Hiring & Pipeline' },
    { id: 'interviews', label: 'Interviews & Offers' },
    { id: 'onboarding', label: 'Onboarding & eKYC' },
    { id: 'workflows', label: 'Workflows & Portals' },
    { id: 'studio', label: 'ID & Letter Studio' },
    { id: 'approvals', label: 'Approvals & People' },
];

const showToast = (text, type = 'success') => {
    toast.value = { text, type };
    setTimeout(() => {
        if (toast.value.text === text) toast.value = { text: '', type: 'success' };
    }, 4500);
};

async function apiFetch(path, method = 'GET', body = null) {
    const opts = {
        method,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': props.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    };
    if (body !== null) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }
    const res = await fetch(`${props.apiBase}${path}`, opts);
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
        const firstErr = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        throw new Error(firstErr || json.message || 'Action failed.');
    }
    return json;
}

async function loadWorkspace() {
    loading.value = true;
    try {
        data.value = await apiFetch('/bootstrap');
        if (!syncJobId.value && data.value.jobs.length > 0) syncJobId.value = data.value.jobs[0].id;
        if (!docForm.value.template_id && data.value.templates.length > 0) docForm.value.template_id = data.value.templates[0].id;
        if (!docForm.value.user_id && data.value.employees.length > 0) docForm.value.user_id = data.value.employees[0].id;
        if (!selectedIdEmployeeId.value && data.value.employees.length > 0) selectedIdEmployeeId.value = data.value.employees[0].id;
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        loading.value = false;
    }
}

async function runAction(fn, fallbackMsg = 'Saved') {
    busy.value = true;
    try {
        const res = await fn();
        showToast(res?.message || fallbackMsg, 'success');
        await loadWorkspace();
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

// Computed views
const activePipelineCount = computed(() => data.value.applications.filter((a) => a.stage !== 'rejected').length);
const careerPortalCount = computed(() => data.value.applications.filter((a) => a.stage !== 'rejected' && a.source === 'career_page').length);
const bestFitCount = computed(() => data.value.applications.filter((a) => a.stage !== 'rejected' && (a.ai_fit_category === 'best_fit' || a.ai_match_score >= 80)).length);
const rejectedCount = computed(() => data.value.applications.filter((a) => a.stage === 'rejected').length);

const filteredApplications = computed(() => {
    const q = pipelineSearch.value.trim().toLowerCase();
    return data.value.applications.filter((a) => {
        if (pipelineView.value === 'active' && a.stage === 'rejected') return false;
        if (pipelineView.value === 'career_page' && (a.stage === 'rejected' || a.source !== 'career_page')) return false;
        if (pipelineView.value === 'best_fit' && (a.stage === 'rejected' || (a.ai_fit_category !== 'best_fit' && (a.ai_match_score || 0) < 80))) return false;
        if (pipelineView.value === 'rejected' && a.stage !== 'rejected') return false;
        const jobOk = selectedJobFilter.value === 'all' || a.job_posting_id === selectedJobFilter.value;
        const textOk = !q || [a.name, a.job_title, a.location, a.source, a.stage, a.ai_fit_category].some((v) => String(v || '').toLowerCase().includes(q));
        return jobOk && textOk;
    });
});

const onboardingChecklists = computed(() => data.value.checklists.filter((c) => c.type === 'onboarding'));
const pendingApprovalsCount = computed(() =>
    data.value.leaves.filter((l) => l.status === 'pending').length +
    data.value.wfhRequests.filter((w) => w.status === 'pending').length +
    data.value.specialRequests.filter((r) => ['open', 'in_review'].includes(r.status)).length
);

const selectedIdEmployee = computed(() =>
    data.value.employees.find((e) => e.id === selectedIdEmployeeId.value) || data.value.employees[0] || null
);

const funnelSteps = computed(() => {
    const f = data.value.funnel || {};
    const maxVal = Math.max(1, f.applied || 1);
    return [
        { label: 'Applied', count: f.applied || 0, pct: 100, color: '#2563eb' },
        { label: 'AI Screened', count: f.screened || 0, pct: Math.round(((f.screened || 0) / maxVal) * 100), color: '#0284c7' },
        { label: 'Shortlisted', count: f.shortlisted || 0, pct: Math.round(((f.shortlisted || 0) / maxVal) * 100), color: '#0d9488' },
        { label: 'Interviewed', count: f.interviewed || 0, pct: Math.round(((f.interviewed || 0) / maxVal) * 100), color: '#059669' },
        { label: 'Offers', count: f.offered || 0, pct: Math.round(((f.offered || 0) / maxVal) * 100), color: '#16a34a' },
        { label: 'Hired', count: f.hired || 0, pct: Math.round(((f.hired || 0) / maxVal) * 100), color: '#065f46' },
    ];
});

// AI Co-Pilot
async function askAi(preset = null) {
    const query = preset ?? aiPrompt.value;
    if (!query.trim()) return;
    aiPrompt.value = query;
    aiLoading.value = true;
    try {
        const res = await apiFetch('/ai-assistant', 'POST', { query });
        aiAnswer.value = res.answer;
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        aiLoading.value = false;
    }
}

async function generateAiJd() {
    busy.value = true;
    try {
        const skills = jobForm.value.skills_csv.split(',').map((s) => s.trim()).filter(Boolean);
        const res = await apiFetch('/generate-jd', 'POST', {
            title: jobForm.value.title,
            experience_range: jobForm.value.experience_range,
            skills_required: skills,
        });
        const jd = res.data;
        jobForm.value.description = `${jd.job_overview}\n\nResponsibilities:\n- ${jd.responsibilities.join('\n- ')}\n\nScreening Questions:\n- ${jd.screening_questions.join('\n- ')}`;
        showToast('AI Job Description generated — review & click Publish Job.', 'success');
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

// Actions
const submitJob = () => runAction(() => apiFetch('/jobs', 'POST', jobForm.value));
const syncPortal = (portal) => runAction(() => apiFetch('/portals/sync', 'POST', { portal, job_posting_id: syncJobId.value }));
const changeAppStage = (app) => runAction(() => apiFetch(`/applications/${app.id}/stage`, 'PATCH', { stage: app.stage }));
const hireApp = (app) => runAction(() => apiFetch(`/candidates/${app.candidate_id}/hire`, 'POST'));

const filteredInterviewers = computed(() => {
    const q = interviewerSearch.value.trim().toLowerCase();
    const list = data.value.employees || [];
    if (!q) return list;
    return list.filter((e) =>
        `${e.name || ''} ${e.designation || ''} ${e.department || ''} ${e.email || ''}`.toLowerCase().includes(q)
    );
});

const selectRoundType = (rtKey) => {
    const meta = roundTypeMeta(rtKey);
    interviewForm.value.round_type = meta.key;
    interviewForm.value.mode = meta.mode;
    interviewForm.value.round_name = meta.defaultName;
    if (meta.key === 'f2f_round' && !interviewForm.value.location) {
        interviewForm.value.location = 'HQ Conference Room / Office';
    }
};

const toggleInterviewer = (empId) => {
    const idx = interviewForm.value.interviewer_ids.indexOf(empId);
    if (idx >= 0) {
        interviewForm.value.interviewer_ids.splice(idx, 1);
    } else {
        interviewForm.value.interviewer_ids.push(empId);
    }
};

const openInterviewModal = (app = null) => {
    const targetApp = app || (data.value.applications || [])[0] || null;
    interviewModal.value = targetApp || { id: '', name: 'Select Candidate' };
    interviewerSearch.value = '';
    const tomorrow = new Date(Date.now() + 86400000);
    const defaultInterviewer = (data.value.employees || [])[0]?.id;
    interviewForm.value = {
        application_id: targetApp?.id || targetApp?.application_id || '',
        round_type: 'technical_round',
        round_name: 'Technical Deep-Dive Round',
        mode: 'video',
        meeting_link: 'https://meet.google.com/aprilo-hr',
        location: '',
        duration_minutes: 45,
        scheduled_at: `${tomorrow.toISOString().slice(0, 10)} 11:00:00`,
        interviewer_ids: defaultInterviewer ? [defaultInterviewer] : [],
    };
};

const confirmScheduleInterview = () => {
    if (!interviewForm.value.application_id) {
        showToast('Please select a candidate application first.', 'error');
        return;
    }
    if (!interviewForm.value.interviewer_ids || interviewForm.value.interviewer_ids.length === 0) {
        showToast('Please assign at least one in-house employee interviewer to attend this interview.', 'error');
        return;
    }
    return runAction(async () => {
        const res = await apiFetch('/interviews', 'POST', {
            ...interviewForm.value,
        });
        interviewModal.value = null;
        return res;
    });
};

const openOfferModal = (app) => {
    offerModal.value = app;
    offerForm.value.designation = app.job_title || 'Senior Developer';
    offerForm.value.joining_date = new Date(Date.now() + 25 * 86400000).toISOString().slice(0, 10);
};
const confirmCreateOffer = () => runAction(async () => {
    const res = await apiFetch('/offers', 'POST', {
        application_id: offerModal.value.id,
        ...offerForm.value,
    });
    offerModal.value = null;
    return res;
});
const approveSendOffer = (offer) => runAction(() => apiFetch(`/offers/${offer.id}/approve-send`, 'POST'));
const quickScorecard = (iv) => runAction(() => apiFetch(`/interviews/${iv.id}/feedback`, 'POST', { overall_rating: 5, recommendation: 'strong_yes', strengths: 'Verified strong technical depth & architecture skills.' }));

// Verifiable Onboarding & eKYC
const verifyOnboardingStep = (item) => runAction(() =>
    apiFetch(`/checklist-items/${item.id}`, 'PATCH', { evidence_notes: evidenceInputs.value[item.id] || '' })
);
const submitKyc = (checklistId) => runAction(async () => {
    const res = await apiFetch(`/onboarding/${checklistId}/kyc`, 'POST', {
        verification_type: kycForm.value.verification_type,
        document_number: kycForm.value.document_number,
    });
    kycForm.value.document_number = '';
    return res;
});
const reviewKyc = (verif, decision) => runAction(() =>
    apiFetch(`/verifications/${verif.id}/review`, 'POST', { decision, feedback_notes: decision === 'verified' ? 'Verified by HR reviewer' : 'Mismatch detected' })
);

const issueDoc = () => runAction(() => apiFetch('/documents/issue', 'POST', docForm.value));
const decideLeave = (id, status) => runAction(() => apiFetch(`/leaves/${id}`, 'PATCH', { status }));
const decideWfh = (id, status) => runAction(() => apiFetch(`/wfh/${id}`, 'PATCH', { status }));
const saveSpecialReq = (r) => runAction(() => apiFetch(`/requests/${r.id}`, 'PATCH', { status: r.status, resolution_notes: r.resolution_notes }));

const stars = (score) => Math.max(1, Math.min(5, Math.round((score || 60) / 20)));

// Demo Expired Activation Request state
const activationNote = ref('');
const submittingActivation = ref(false);
const submitActivationRequest = async () => {
    if (!activationNote.value.trim()) return;
    submittingActivation.value = true;
    try {
        const res = await apiFetch('/settings/activation-request', 'POST', { note: activationNote.value });
        data.value.hrSettings = res.data;
        activationNote.value = '';
        showToast('Activation request sent to Aprilo Infotech Super Admin.');
    } catch (e) {
        showToast(e.message, 'error');
    } finally {
        submittingActivation.value = false;
    }
};

onMounted(loadWorkspace);
</script>

<template>
    <div class="hrx">
        <!-- GLOBAL BLOCKING DEMO / SUBSCRIPTION EXPIRY OVERLAY ACROSS ALL HR NAVIGATIONS -->
        <div v-if="!loading && data.hrSettings?.is_demo_expired" class="demo-expired-overlay">
            <div class="demo-expired-card">
                <div class="demo-badge">Demo / Subscription Expired</div>
                <h2>HR Operations Access Paused for {{ data.organization.name }}</h2>
                <p class="demo-sub">
                    Your Aprilo HR demo period has expired. Submit an activation request below to Aprilo Infotech Super Admin to restore full access.
                </p>

                <div v-if="data.hrSettings?.super_admin_response_message" class="demo-sa-msg">
                    <strong>Message from Aprilo Infotech Super Admin:</strong>
                    <p>{{ data.hrSettings.super_admin_response_message }}</p>
                </div>

                <div v-if="data.hrSettings?.activation_request_status === 'pending'" class="demo-pending-box">
                    <strong>Activation Request Submitted</strong>
                    <p>Your request is currently under review by Aprilo Infotech Super Admin. Submitted note: "{{ data.hrSettings.activation_request_note }}"</p>
                </div>

                <form v-else class="demo-form" @submit.prevent="submitActivationRequest">
                    <label>Request Activation / Describe Your Plan Requirements</label>
                    <textarea
                        v-model="activationNote"
                        rows="3"
                        required
                        minlength="10"
                        placeholder="Tell Aprilo Infotech Super Admin your team size, required modules, or billing contact to activate your workspace..."
                    ></textarea>
                    <button type="submit" class="btn-primary" :disabled="submittingActivation">
                        {{ submittingActivation ? 'Sending Request...' : 'Send Activation Request to Super Admin' }}
                    </button>
                </form>
            </div>
        </div>

        <div v-if="toast.text" :class="['hrx-toast', toast.type]">{{ toast.text }}</div>
        <div v-if="loading" class="hrx-loading">Loading Aprilo HR workspace...</div>

        <template v-else>
            <!-- ======================== 1. EXECUTIVE DASHBOARD (OVERVIEW ONLY) ======================== -->
            <section v-if="activeTab === 'overview'" class="hrx-stack">
                <ExecutiveDashboard
                    :api-base="apiBase"
                    :hr-base="hrBase"
                    :csrf-token="csrfToken"
                    :bootstrap-data="data"
                />
            </section>

            <!-- ======================== 1B. REQUIREMENTS & AUTONOMOUS SOURCING ======================== -->
            <section v-if="activeTab === 'requirements'" class="hrx-stack">
                <RequirementSourcingPanel
                    :api-base="apiBase"
                    :hr-base="hrBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1C. BIG-DATA EMPLOYEES DIRECTORY (5,000+ SCALE) ======================== -->
            <section v-if="activeTab === 'employees'" class="hrx-stack">
                <EmployeeDirectoryPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1D. ADMIN & WORKPLACE: ASSET MANAGEMENT ======================== -->
            <section v-if="activeTab === 'assets'" class="hrx-stack">
                <AssetManagementPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <section v-if="activeTab === 'payroll'" class="hrx-stack">
                <PayrollBenefitsPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1E. ADMIN & WORKPLACE: PROCUREMENT & POs ======================== -->
            <section v-if="activeTab === 'procurement'" class="hrx-stack">
                <ProcurementPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1F. WORKFORCE & RESOURCE INTELLIGENCE ======================== -->
            <section v-if="activeTab === 'intelligence'" class="hrx-stack">
                <ResourceIntelligencePanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1G. SECURED HR MAIL INBOX & AI TRIAGE ======================== -->
            <section v-if="activeTab === 'mail'" class="hrx-stack">
                <HrMailInboxPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 1H. HR SETTINGS, BRANDING & ROLES ======================== -->
            <section v-if="activeTab === 'settings'" class="hrx-stack">
                <HrSettingsPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                    @updated="(s) => { data.hrSettings = s; }"
                />
            </section>

            <section v-if="activeTab === 'hiring'" class="hrx-stack">
                <!-- Honest Connector & Manual Resume Intake Header -->
                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Candidate Pipeline &amp; AI Resume Evaluation</h2>
                            <p class="small muted">Add candidates manually or from HR Mail, upload resumes for instant AI evaluation, save Best Fit profiles, and keep rejected candidates archived separately.</p>
                        </div>
                        <div class="btn-row">
                            <button type="button" class="btn-outline" @click="activeTab = 'mail'">From HR Mail</button>
                            <button type="button" class="btn-primary" @click="openCandidateDrawer">+ Add Candidate &amp; Evaluate Resume</button>
                        </div>
                    </div>
                </div>

                <!-- Pipeline Table + AI Recommendations Sidebar -->
                <div class="cmd-grid">
                    <div class="panel">
                        <div class="panel-head" style="flex-wrap: wrap; gap: 10px;">
                            <div class="btn-row">
                                <button type="button" :class="['btn-xs', pipelineView === 'active' ? 'dark' : 'outline']" @click="pipelineView = 'active'">
                                    Active Pipeline ({{ activePipelineCount }})
                                </button>
                                <button type="button" :class="['btn-xs', pipelineView === 'career_page' ? 'blue' : 'outline']" @click="pipelineView = 'career_page'">
                                    Career Portal ({{ careerPortalCount }})
                                </button>
                                <button type="button" :class="['btn-xs', pipelineView === 'best_fit' ? 'green' : 'outline']" @click="pipelineView = 'best_fit'">
                                    Best Fit Pool ({{ bestFitCount }})
                                </button>
                                <button type="button" :class="['btn-xs', pipelineView === 'rejected' ? 'red' : 'outline']" @click="pipelineView = 'rejected'">
                                    Rejected Archive ({{ rejectedCount }})
                                </button>
                            </div>
                            <div class="btn-row">
                                <input v-model="pipelineSearch" class="compact-input" placeholder="Search candidate, role, source..." />
                                <select v-model="selectedJobFilter" class="compact-select">
                                    <option value="all">All Roles</option>
                                    <option v-for="j in data.jobs" :key="j.id" :value="j.id">{{ j.title }}</option>
                                </select>
                            </div>
                        </div>

                        <div v-if="filteredApplications.length === 0" class="empty">
                            {{ pipelineView === 'rejected' ? 'No rejected candidates.' : (pipelineView === 'best_fit' ? 'No Best Fit (AI >= 80%) candidates yet.' : 'No active candidates match your filter.') }}
                        </div>

                        <div v-else class="table-wrap">
                            <table class="hr-table">
                                <thead>
                                    <tr>
                                        <th>Candidate</th>
                                        <th>Role &amp; Source</th>
                                        <th>AI Match &amp; Category</th>
                                        <th>Stage</th>
                                        <th class="right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="a in filteredApplications" :key="a.id">
                                        <td>
                                            <strong>{{ a.name }}</strong>
                                            <div class="small muted">{{ a.current_company || 'Candidate' }} · {{ a.experience_years ?? 0 }} yrs · {{ a.location }}</div>
                                        </td>
                                        <td>
                                            <div class="small"><strong>{{ a.job_title }}</strong></div>
                                            <span class="src-pill">{{ a.source }}</span>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                <span :class="['score-pill', a.ai_match_score >= 80 ? 'hi' : (a.ai_match_score >= 60 ? 'mid' : 'low')]">
                                                    {{ a.ai_match_score }}%
                                                </span>
                                                <span :class="['pill', a.ai_fit_category === 'best_fit' ? 'green' : (a.ai_fit_category === 'strong_fit' ? 'blue' : 'warn')]">
                                                    {{ fitCategoryLabel(a.ai_fit_category) }}
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <select v-model="a.stage" class="stage-select" @change="changeAppStage(a)">
                                                <option v-for="(lbl, key) in data.candidateStages" :key="key" :value="key">{{ lbl }}</option>
                                            </select>
                                        </td>
                                        <td class="right">
                                            <div v-if="a.stage === 'rejected'" class="btn-row">
                                                <button type="button" class="btn-xs outline" :disabled="busy" @click="restoreRejectedCandidate(a)">Restore to Screening</button>
                                            </div>
                                            <div v-else class="btn-row">
                                                <button type="button" class="btn-xs outline" :disabled="busy" title="Generate Candidate Portal Login Password" @click="generateCandidatePortalPassword(a)">Portal Pass</button>
                                                <button type="button" class="btn-xs blue" @click="openInterviewModal(a)">Interview</button>
                                                <button type="button" class="btn-xs dark" @click="openOfferModal(a)">Offer</button>
                                                <button v-if="a.stage !== 'hired'" type="button" class="btn-xs green" :disabled="busy" @click="hireApp(a)">Hire</button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Right-hand Smart AI Recommendations -->
                    <aside class="panel">
                        <div class="panel-head">
                            <h2>AI Top Recommendations</h2>
                        </div>
                        <div class="rec-list">
                            <div v-for="rec in data.aiRecommendations" :key="rec.application_id" class="rec-card">
                                <div class="rec-top">
                                    <strong>{{ rec.name }}</strong>
                                    <span class="pill green">{{ rec.score }}% Match</span>
                                </div>
                                <div class="small muted">{{ rec.role }}</div>
                                <div class="chip-row" style="margin-top: 8px;">
                                    <span v-for="sk in (rec.matched_skills || []).slice(0, 4)" :key="sk" class="skill-chip">{{ sk }}</span>
                                </div>
                                <button type="button" class="btn-full-blue" @click="openInterviewModal({ id: rec.application_id, name: rec.name, job_title: rec.role })">
                                    Schedule Interview
                                </button>
                            </div>
                        </div>
                    </aside>
                </div>

                <!-- Create New Job with AI JD Generator -->
                <div class="panel">
                    <div class="panel-head">
                        <h2>Create New Job Requisition with AI JD Generator</h2>
                        <button type="button" class="btn-portal linkedin" :disabled="busy" @click="generateAiJd">Auto-Generate JD with AI</button>
                    </div>
                    <form class="form-grid" @submit.prevent="submitJob">
                        <label>Job Title<input v-model="jobForm.title" required /></label>
                        <label>Openings<input v-model="jobForm.openings_count" type="number" min="1" /></label>
                        <label>Experience<input v-model="jobForm.experience_range" /></label>
                        <label>Salary Range<input v-model="jobForm.salary_range" /></label>
                        <label class="span-2">Required Skills (for AI weighted matching)<input v-model="jobForm.skills_csv" /></label>
                        <label class="span-4">Job Description &amp; Screening Questions<textarea v-model="jobForm.description" rows="4" required placeholder="Click 'Auto-Generate JD with AI' above or write custom JD..."></textarea></label>
                        <button type="submit" class="btn-primary" :disabled="busy">Publish Job to Career Portal</button>
                    </form>
                </div>
            </section>

            <!-- ======================== 3. INTERVIEWS & OFFERS ======================== -->
            <section v-if="activeTab === 'interviews'" class="hrx-stack">
                <div class="two-col">
                    <div class="panel">
                        <div class="panel-head" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; gap: 9px;">
                                <span class="ap-icon-badge sm blue">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                </span>
                                <h2>Scheduled Interviews &amp; Scorecards ({{ data.interviews.length }})</h2>
                            </div>
                            <button
                                type="button"
                                class="btn-xs green"
                                :disabled="busy || data.applications.length === 0"
                                @click="openInterviewModal(null)"
                            >
                                + Schedule Interview
                            </button>
                        </div>
                        <div v-if="data.interviews.length === 0" class="empty">No interviews scheduled yet. Click "+ Schedule Interview" to pick a round type and assign in-house interviewers.</div>
                        <table v-else class="hr-table">
                            <thead>
                                <tr>
                                    <th>Candidate &amp; Round</th>
                                    <th>In-House Interviewers</th>
                                    <th>Schedule</th>
                                    <th>Status / Score</th>
                                    <th class="right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="iv in data.interviews" :key="iv.id">
                                    <td>
                                        <strong>{{ iv.candidate_name }}</strong>
                                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 3px;">
                                            <span :class="['round-pill', 'rt-' + roundTypeMeta(iv.round_type).color]">
                                                {{ iv.round_type_label || roundTypeMeta(iv.round_type).label }}
                                            </span>
                                            <span class="small muted">{{ iv.round_name }}</span>
                                        </div>
                                        <div class="small muted">{{ iv.job_title }}</div>
                                    </td>
                                    <td>
                                        <div v-if="(iv.interviewer_details || []).length > 0" class="iv-panel-chips">
                                            <span
                                                v-for="emp in iv.interviewer_details"
                                                :key="emp.id"
                                                class="iv-emp-chip"
                                                :title="`${emp.designation} · ${emp.department}`"
                                            >
                                                <span class="iv-emp-dot">{{ (emp.name || 'E').slice(0, 1).toUpperCase() }}</span>
                                                <span>{{ emp.name }}</span>
                                                <span v-if="emp.role === 'lead'" class="iv-lead-tag">Lead</span>
                                            </span>
                                        </div>
                                        <span v-else-if="(iv.interviewers || []).length > 0" class="small">{{ iv.interviewers.join(', ') }}</span>
                                        <span v-else class="small muted">No panel assigned</span>
                                    </td>
                                    <td class="small">
                                        {{ iv.scheduled_at }}
                                        <div v-if="iv.location" class="muted">{{ iv.location }}</div>
                                        <div v-if="iv.meeting_link"><a :href="iv.meeting_link" target="_blank" class="link">Join Video Link</a></div>
                                    </td>
                                    <td>
                                        <span :class="['pill', iv.status === 'completed' ? 'green' : 'blue']">{{ iv.status }}</span>
                                        <div v-if="iv.avg_rating" class="stars">{{ '★'.repeat(Math.round(iv.avg_rating)) }} ({{ iv.avg_rating }}/5)</div>
                                    </td>
                                    <td class="right">
                                        <button v-if="iv.status !== 'completed'" type="button" class="btn-xs green" :disabled="busy" @click="quickScorecard(iv)">Submit 5★ Pass</button>
                                        <span v-else class="small muted">{{ iv.outcome }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="panel">
                        <div class="panel-head">
                            <div style="display: flex; align-items: center; gap: 9px;">
                                <span class="ap-icon-badge sm">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="m9 15 2 2 4-4"/></svg>
                                </span>
                                <h2>Offers &amp; Multi-Design PDF Letters ({{ data.offers.length }})</h2>
                            </div>
                        </div>
                        <div v-if="data.offers.length === 0" class="empty">No offers created yet.</div>
                        <table v-else class="hr-table">
                            <thead>
                                <tr><th>Offer &amp; Candidate</th><th>CTC &amp; Status</th><th class="right">Approve / PDF Themes</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="o in data.offers" :key="o.id">
                                    <td>
                                        <code>{{ o.offer_number }}</code> <strong>{{ o.candidate_name }}</strong>
                                        <div class="small muted">{{ o.designation }} · Join {{ o.joining_date }}</div>
                                    </td>
                                    <td>
                                        <div class="small"><strong>{{ Number(o.compensation?.total_ctc || 0).toLocaleString() }} {{ o.currency }}</strong></div>
                                        <span :class="['pill', o.status === 'accepted' || o.status === 'sent' ? 'green' : 'warn']">{{ o.status }}</span>
                                    </td>
                                    <td class="right">
                                        <div class="btn-row">
                                            <button v-if="['draft', 'pending_approval', 'approved'].includes(o.status)" type="button" class="btn-xs green" :disabled="busy" @click="approveSendOffer(o)">Approve &amp; Send</button>
                                            <a :href="`${o.print_url}?theme=emerald`" target="_blank" class="btn-xs dark">Emerald PDF</a>
                                            <a :href="`${o.print_url}?theme=midnight`" target="_blank" class="btn-xs blue">Midnight PDF</a>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ======================== 4. VERIFIABLE ONBOARDING & eKYC (100k+ SCALE TABLE + DRAWER) ======================== -->
            <section v-if="activeTab === 'onboarding'" class="hrx-stack">
                <OnboardingPipelinePanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 5. WORKFLOWS & PIPELINES STUDIO ======================== -->
            <section v-if="activeTab === 'workflows'" class="hrx-stack">
                <WorkflowStudioPanel
                    :api-base="apiBase"
                    :csrf-token="csrfToken"
                    @notify="(n) => showToast(n.text, n.type)"
                />
            </section>

            <!-- ======================== 6. ID CARD & LETTER DESIGN STUDIO ======================== -->
            <section v-if="activeTab === 'studio'" class="hrx-stack">
                <div class="two-col">
                    <!-- Multi-Design Digital Employee ID Card Studio -->
                    <div class="panel">
                        <div class="panel-head">
                            <h2>Digital Employee ID Card Studio (3 Designs)</h2>
                            <div class="btn-row">
                                <button type="button" :class="['btn-xs', idCardTheme === 'emerald' ? 'green' : 'outline']" @click="idCardTheme = 'emerald'">Emerald</button>
                                <button type="button" :class="['btn-xs', idCardTheme === 'midnight' ? 'blue' : 'outline']" @click="idCardTheme = 'midnight'">Midnight</button>
                                <button type="button" :class="['btn-xs', idCardTheme === 'minimal' ? 'dark' : 'outline']" @click="idCardTheme = 'minimal'">Minimal</button>
                            </div>
                        </div>
                        <div class="panel-body">
                            <select v-model="selectedIdEmployeeId" class="compact-select" style="width: 100%; margin-bottom: 18px;">
                                <option v-for="e in data.employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.employee_id || e.email }})</option>
                            </select>

                            <div v-if="selectedIdEmployee" :class="['id-preview', `id-${idCardTheme}`]">
                                <div class="id-top">
                                    <div>
                                        <div class="id-org">{{ data.organization.name }}</div>
                                        <div class="id-sub">VERIFIED CORPORATE IDENTITY</div>
                                    </div>
                                    <span class="id-chip">{{ (selectedIdEmployee.id_card?.status || 'ACTIVE').toUpperCase() }}</span>
                                </div>
                                <div class="id-mid">
                                    <div class="id-avatar">{{ selectedIdEmployee.name.slice(0, 2).toUpperCase() }}</div>
                                    <div>
                                        <div class="id-name">{{ selectedIdEmployee.name }}</div>
                                        <div class="id-role">{{ selectedIdEmployee.designation }}</div>
                                        <div class="id-dept">{{ selectedIdEmployee.department }} · {{ selectedIdEmployee.work_location }}</div>
                                    </div>
                                </div>
                                <div class="id-foot">
                                    <div><span>EMP ID</span><strong>{{ selectedIdEmployee.employee_id || 'APR-001' }}</strong></div>
                                    <div><span>CARD NO</span><strong>{{ selectedIdEmployee.id_card?.card_number || 'ID-PENDING' }}</strong></div>
                                    <div><span>VALID THRU</span><strong>{{ selectedIdEmployee.id_card?.expiry_date || '2028-12-31' }}</strong></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Official Letter Generator -->
                    <div class="panel">
                        <div class="panel-head"><h2>Official HR Letter Generator (PDF Ready)</h2></div>
                        <div class="panel-body">
                            <form class="hrx-stack" style="gap: 10px;" @submit.prevent="issueDoc">
                                <select v-model="docForm.user_id" class="compact-select" required>
                                    <option v-for="e in data.employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.employee_id }})</option>
                                </select>
                                <select v-model="docForm.template_id" class="compact-select" required>
                                    <option v-for="t in data.templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                                </select>
                                <button type="submit" class="btn-primary" :disabled="busy">Generate &amp; Issue Letter</button>
                            </form>

                            <div style="margin-top: 18px;">
                                <h3 class="sub-h">Issued Letters</h3>
                                <div v-for="doc in data.issuedDocuments" :key="doc.id" class="kyc-row">
                                    <div>
                                        <code>{{ doc.reference_number }}</code> <strong>{{ doc.employee_name }}</strong>
                                        <div class="small muted">{{ doc.title }}</div>
                                    </div>
                                    <a :href="doc.print_url" target="_blank" class="btn-xs dark">Print PDF</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================== 7. APPROVALS & PEOPLE ======================== -->
            <section v-if="activeTab === 'approvals'" class="hrx-stack">
                <div class="two-col">
                    <div class="panel">
                        <div class="panel-head"><h2>Leave &amp; WFH Approvals</h2></div>
                        <table class="hr-table">
                            <thead><tr><th>Employee</th><th>Dates</th><th>Status</th><th class="right">Action</th></tr></thead>
                            <tbody>
                                <tr v-for="l in data.leaves" :key="l.id">
                                    <td><strong>{{ l.employee_name }}</strong><div class="small muted">{{ l.leave_type }} ({{ l.days_count }}d)</div></td>
                                    <td class="small">{{ l.start_date }} – {{ l.end_date }}</td>
                                    <td><span :class="['pill', l.status === 'approved' ? 'green' : 'warn']">{{ l.status }}</span></td>
                                    <td class="right">
                                        <div v-if="l.status === 'pending'" class="btn-row">
                                            <button type="button" class="btn-xs green" @click="decideLeave(l.id, 'approved')">Approve</button>
                                            <button type="button" class="btn-xs red" @click="decideLeave(l.id, 'rejected')">Reject</button>
                                        </div>
                                        <span v-else class="small muted">Done</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="panel">
                        <div class="panel-head"><h2>Special HR Requests</h2></div>
                        <table class="hr-table">
                            <thead><tr><th>Ref &amp; Employee</th><th>Status</th><th class="right">Save</th></tr></thead>
                            <tbody>
                                <tr v-for="r in data.specialRequests" :key="r.id">
                                    <td><code>{{ r.request_number }}</code> <strong>{{ r.employee_name }}</strong><div class="small muted">{{ r.subject }}</div></td>
                                    <td>
                                        <select v-model="r.status" class="stage-select">
                                            <option value="open">Open</option>
                                            <option value="in_review">In Review</option>
                                            <option value="approved">Approved</option>
                                            <option value="completed">Completed</option>
                                        </select>
                                    </td>
                                    <td class="right"><button type="button" class="btn-xs green" @click="saveSpecialReq(r)">Save</button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </template>

        <!-- Add Candidate & AI Resume Evaluation Modal / Drawer -->
        <div v-if="candidateDrawerOpen" class="modal-bg" @click.self="candidateDrawerOpen = false">
            <div class="modal-box" style="max-width: 560px; max-height: 90vh; overflow-y: auto;">
                <h3>Add Candidate &amp; Evaluate Resume with AI</h3>
                <form class="hrx-stack" style="gap: 10px;" @submit.prevent="submitCandidateIntake">
                    <label>Target Job Role
                        <select v-model="candidateForm.job_posting_id" required class="compact-select">
                            <option v-for="j in data.jobs" :key="j.id" :value="j.id">{{ j.title }}</option>
                        </select>
                    </label>
                    <div class="two-col" style="gap: 10px;">
                        <label>Full Name<input v-model="candidateForm.name" required placeholder="e.g. Vikram Sharma" /></label>
                        <label>Email<input v-model="candidateForm.email" type="email" placeholder="vikram@example.com" /></label>
                    </div>
                    <div class="two-col" style="gap: 10px;">
                        <label>Source
                            <select v-model="candidateForm.source" class="compact-select">
                                <option value="hr_mail">HR Mail (Email Application)</option>
                                <option value="manual">Manual HR Entry</option>
                                <option value="referral">Employee Referral</option>
                                <option value="walk_in">Walk-in</option>
                                <option value="career_page">Career Page</option>
                            </select>
                        </label>
                        <label>Experience (Years)<input v-model.number="candidateForm.experience_years" type="number" step="0.5" min="0" /></label>
                    </div>
                    <div class="two-col" style="gap: 10px;">
                        <label>Current Company<input v-model="candidateForm.current_company" placeholder="e.g. Infosys" /></label>
                        <label>Location<input v-model="candidateForm.location" placeholder="Hyderabad" /></label>
                    </div>
                    <label>Upload Resume (PDF, DOCX, or TXT)
                        <input type="file" accept=".pdf,.doc,.docx,.txt" @change="onCandidateResumeSelected" />
                    </label>
                    <label>Or Paste Resume / Email Summary (AI extracts skills &amp; computes Best Fit category)
                        <textarea v-model="candidateForm.resume_text" rows="3" style="width: 100%; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px;" placeholder="Paste candidate resume highlights: Java, Spring Boot, Microservices, 5 years experience..."></textarea>
                    </label>
                    <div class="btn-row">
                        <button type="submit" class="btn-primary" :disabled="busy">{{ busy ? 'Evaluating Resume...' : 'Add &amp; Run AI Evaluation' }}</button>
                        <button type="button" class="btn-outline" @click="candidateDrawerOpen = false">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Schedule Interview Modal -->
        <div v-if="interviewModal" class="modal-bg" @click.self="interviewModal = null">
            <div class="modal-box modal-box-lg">
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px;">
                    <span class="ap-icon-badge sm blue">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </span>
                    <h3 style="margin: 0;">Schedule Interview{{ interviewModal.name && interviewModal.name !== 'Select Candidate' ? ' — ' + interviewModal.name : '' }}</h3>
                </div>
                <form class="hrx-stack" style="gap: 12px;" @submit.prevent="confirmScheduleInterview">
                    <label v-if="!interviewModal.id">
                        Candidate Application
                        <select v-model="interviewForm.application_id" required>
                            <option value="" disabled>Select candidate application...</option>
                            <option v-for="a in data.applications" :key="a.id" :value="a.id">
                                {{ a.name }} — {{ a.job_title }} ({{ a.stage }})
                            </option>
                        </select>
                    </label>

                    <div>
                        <div class="modal-field-lbl">Interview Round Type (HR decides round)</div>
                        <div class="round-type-grid">
                            <button
                                v-for="rt in INTERVIEW_ROUND_TYPES"
                                :key="rt.key"
                                type="button"
                                class="rt-btn"
                                :class="[{ active: interviewForm.round_type === rt.key }, 'rt-' + rt.color]"
                                @click="selectRoundType(rt.key)"
                            >
                                {{ rt.label }}
                            </button>
                        </div>
                    </div>

                    <div class="modal-two-col">
                        <label>
                            Round Name
                            <input v-model="interviewForm.round_name" required />
                        </label>
                        <label>
                            Date &amp; Time (IST)
                            <input v-model="interviewForm.scheduled_at" required placeholder="YYYY-MM-DD HH:MM:SS" />
                        </label>
                    </div>

                    <div class="modal-two-col">
                        <label v-if="interviewForm.round_type === 'f2f_round'">
                            Office / Interview Location
                            <input v-model="interviewForm.location" placeholder="e.g. Bengaluru HQ - Room 2" />
                        </label>
                        <label v-else>
                            Meeting / AI Room Link
                            <input v-model="interviewForm.meeting_link" placeholder="https://meet.google.com/..." />
                        </label>
                        <label>
                            Duration (Minutes)
                            <input v-model.number="interviewForm.duration_minutes" type="number" min="15" max="240" />
                        </label>
                    </div>

                    <!-- In-House Employee Interviewers Picker -->
                    <div class="iv-picker-box">
                        <div class="iv-picker-head">
                            <div>
                                <div class="modal-field-lbl" style="margin: 0;">In-House Employee Interviewers ({{ interviewForm.interviewer_ids.length }} selected)</div>
                                <div class="small muted">First selected employee is assigned as Lead Interviewer; additional attendees join as Panel.</div>
                            </div>
                        </div>
                        <input
                            v-model="interviewerSearch"
                            type="text"
                            class="iv-picker-search"
                            placeholder="Search company employees by name, role, or department..."
                        />
                        <div class="iv-picker-list">
                            <div v-if="filteredInterviewers.length === 0" class="small muted" style="padding: 8px;">No matching in-house employees found.</div>
                            <label
                                v-for="emp in filteredInterviewers"
                                :key="emp.id"
                                class="iv-picker-row"
                                :class="{ selected: interviewForm.interviewer_ids.includes(emp.id) }"
                            >
                                <input
                                    type="checkbox"
                                    :checked="interviewForm.interviewer_ids.includes(emp.id)"
                                    @change="toggleInterviewer(emp.id)"
                                />
                                <div class="iv-picker-info">
                                    <strong>{{ emp.name }}</strong>
                                    <span class="small muted">{{ emp.designation }} · {{ emp.department }}</span>
                                </div>
                                <span
                                    v-if="interviewForm.interviewer_ids[0] === emp.id"
                                    class="iv-lead-tag"
                                >Lead</span>
                                <span
                                    v-else-if="interviewForm.interviewer_ids.includes(emp.id)"
                                    class="iv-panel-tag"
                                >Panel</span>
                            </label>
                        </div>
                    </div>

                    <div class="btn-row">
                        <button type="submit" class="btn-primary" :disabled="busy || interviewForm.interviewer_ids.length === 0">Confirm Schedule</button>
                        <button type="button" class="btn-outline-sm" @click="interviewModal = null">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Draft Offer Modal -->
        <div v-if="offerModal" class="modal-bg" @click.self="offerModal = null">
            <div class="modal-box">
                <h3>Create Offer — {{ offerModal.name }}</h3>
                <form class="hrx-stack" style="gap: 10px;" @submit.prevent="confirmCreateOffer">
                    <label>Designation<input v-model="offerForm.designation" required /></label>
                    <label>Total Annual CTC ({{ offerForm.currency }})<input v-model="offerForm.total_ctc" type="number" required /></label>
                    <label>Joining Date<input v-model="offerForm.joining_date" type="date" required /></label>
                    <div class="btn-row">
                        <button type="submit" class="btn-primary" :disabled="busy">Draft &amp; Submit for Approval</button>
                        <button type="button" class="btn-outline-sm" @click="offerModal = null">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<style scoped>
.hrx { font-family: 'Inter', sans-serif; color: #0f172a; }
.hrx-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 22px; padding-bottom: 16px; border-bottom: 1px solid #e2e8f0; }
.hrx-title { font-family: 'Outfit', sans-serif; font-size: 25px; font-weight: 800; margin: 0; letter-spacing: -0.02em; }
.hrx-sub { margin: 4px 0 0; font-size: 13px; color: #64748b; }
.hrx-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
.hrx-tab { background: #fff; border: 1px solid #e2e8f0; color: #334155; padding: 8px 13px; border-radius: 9px; font-size: 12.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.hrx-tab.active { background: #0f172a; border-color: #0f172a; color: #fff; }
.dot-badge { background: #ef4444; color: #fff; font-size: 10px; padding: 1px 6px; border-radius: 999px; font-weight: 700; }
.hrx-toast { padding: 12px 16px; border-radius: 9px; margin-bottom: 16px; font-size: 13px; font-weight: 600; }
.hrx-toast.success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
.hrx-toast.error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.hrx-loading { padding: 48px; text-align: center; color: #64748b; }
.hrx-stack { display: grid; gap: 18px; }

/* KPI Sparkline Cards */
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; }
.kpi-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 18px; }
.kpi-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.kpi-lbl { font-size: 12px; font-weight: 600; color: #64748b; }
.trend { font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 999px; }
.trend.up { background: #ecfdf5; color: #059669; }
.trend.warn { background: #fffbeb; color: #b45309; }
.kpi-body { display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; }
.kpi-num { font-family: 'Outfit', sans-serif; font-size: 30px; font-weight: 800; line-height: 1; }
.kpi-num.accent { color: #059669; }
.kpi-meta { font-size: 11.5px; color: #64748b; margin-top: 6px; }
.spark { display: flex; align-items: flex-end; gap: 3px; height: 38px; }
.spark span { width: 6px; border-radius: 3px; background: #cbd5e1; }
.spark span.hi { background: #2563eb; }

/* Command Grid & Panels */
.cmd-grid { display: grid; grid-template-columns: 1.65fr 0.85fr; gap: 18px; align-items: start; }
@media (max-width: 1100px) { .cmd-grid { grid-template-columns: 1fr; } }
.two-col { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 18px; align-items: start; }
.panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; }
.panel-head { padding: 14px 18px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.panel-head h2 { margin: 0; font-family: 'Outfit', sans-serif; font-size: 15.5px; font-weight: 700; }
.panel-body { padding: 16px 18px; }
.sub-h { margin: 0 0 10px; font-size: 13.5px; font-weight: 700; color: #1e293b; }

/* Stepped Funnel Chart */
.funnel-bars { display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px; padding: 20px 18px; align-items: end; }
.funnel-col { display: flex; flex-direction: column; align-items: center; gap: 6px; }
.funnel-val { font-family: 'Outfit', sans-serif; font-weight: 800; font-size: 18px; }
.funnel-track { width: 100%; height: 120px; background: #f1f5f9; border-radius: 8px; display: flex; align-items: flex-end; overflow: hidden; }
.funnel-fill { width: 100%; border-radius: 8px 8px 0 0; transition: height .3s ease; }
.funnel-lbl { font-size: 11.5px; font-weight: 600; color: #334155; text-align: center; }
.funnel-pct { font-size: 11px; color: #64748b; }

/* Horizontal Match Bars & Missing Skills */
.bar-row { display: grid; grid-template-columns: 1.4fr 1.6fr 46px; gap: 12px; align-items: center; padding: 9px 0; border-bottom: 1px solid #f1f5f9; }
.bar-meta { display: flex; flex-direction: column; font-size: 13px; }
.h-track { height: 10px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
.h-fill { height: 100%; border-radius: 999px; }
.bar-score { text-align: right; font-size: 13px; }
.missing-box { margin-top: 14px; padding: 12px 14px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; }
.missing-title { font-size: 12px; font-weight: 700; color: #92400e; margin-bottom: 8px; }
.chip-row { display: flex; flex-wrap: wrap; gap: 6px; }
.warn-chip { background: #fef3c7; color: #92400e; font-size: 11.5px; font-weight: 600; padding: 3px 9px; border-radius: 999px; }
.skill-chip { background: #f1f5f9; color: #334155; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; }

/* AI Co-Pilot Sidebar */
.ai-panel { background: linear-gradient(160deg, #1d4ed8, #0f172a); color: #fff; border-radius: 14px; padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.ai-badge { align-self: flex-start; font-size: 11px; font-weight: 700; background: rgba(255,255,255,0.16); padding: 4px 10px; border-radius: 999px; }
.ai-panel h3 { margin: 0; font-family: 'Outfit', sans-serif; font-size: 19px; }
.ai-sub { margin: 0; font-size: 12.5px; opacity: .85; line-height: 1.5; }
.ai-prompts { display: grid; gap: 7px; }
.ai-prompts button { text-align: left; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px 12px; border-radius: 8px; font-size: 12px; cursor: pointer; }
.ai-prompts button:hover { background: rgba(255,255,255,0.22); }
.ai-reply { background: rgba(15,23,42,0.55); border: 1px solid rgba(255,255,255,0.16); border-radius: 10px; padding: 12px; }
.ai-reply-lbl { font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #93c5fd; margin-bottom: 6px; }
.ai-reply pre { margin: 0; white-space: pre-wrap; font-family: 'Inter', sans-serif; font-size: 12.5px; line-height: 1.55; }
.ai-input-row { display: flex; gap: 6px; margin-top: 4px; }
.ai-input-row input { flex: 1; background: rgba(255,255,255,0.95); color: #0f172a; border: none; border-radius: 8px; padding: 9px 12px; font-size: 12.5px; }
.ai-input-row button { background: #22c55e; color: #052e16; border: none; border-radius: 8px; padding: 0 14px; font-weight: 700; cursor: pointer; }

/* Tables, Badges & Buttons */
.table-wrap { overflow-x: auto; }
.hr-table { width: 100%; border-collapse: collapse; }
.hr-table th { text-align: left; font-size: 11px; font-weight: 700; color: #64748b; padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.hr-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; font-size: 13px; vertical-align: middle; }
.right { text-align: right; }
.small { font-size: 12px; }
.muted { color: #64748b; }
.danger-txt { color: #b91c1c; margin-top: 4px; }
.empty { padding: 28px; text-align: center; color: #64748b; font-size: 13px; }
.btn-row { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; }
.pill.green { background: #ecfdf5; color: #065f46; }
.pill.blue { background: #eff6ff; color: #1d4ed8; }
.pill.warn { background: #fffbeb; color: #b45309; }
.pill.red { background: #fef2f2; color: #b91c1c; }
.src-pill { display: inline-block; font-size: 10.5px; font-weight: 700; text-transform: uppercase; background: #e0f2fe; color: #0369a1; padding: 2px 7px; border-radius: 4px; margin-top: 3px; }
.score-pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 800; }
.score-pill.hi { background: #ecfdf5; color: #059669; }
.score-pill.mid { background: #fffbeb; color: #d97706; }
.score-pill.low { background: #fef2f2; color: #dc2626; }
.stars { color: #f59e0b; font-size: 12px; letter-spacing: 1px; }
.stars .dim { color: #cbd5e1; }
.btn-xs { padding: 5px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; border: none; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-xs.green { background: #16a34a; color: #fff; }
.btn-xs.blue { background: #2563eb; color: #fff; }
.btn-xs.dark { background: #0f172a; color: #fff; }
.btn-xs.red { background: #dc2626; color: #fff; }
.btn-xs.outline { background: #fff; color: #334155; border: 1px solid #cbd5e1; }
.btn-portal { padding: 8px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; border: none; color: #fff; cursor: pointer; }
.btn-portal.linkedin { background: #0a66c2; }
.btn-portal.naukri { background: #2563eb; }
.btn-portal.indeed { background: #1e3a8a; }
.btn-primary { background: #065f46; color: #fff; border: none; padding: 9px 18px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; justify-self: start; }
.btn-outline-sm { background: #fff; border: 1px solid #cbd5e1; color: #334155; padding: 7px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer; }
.btn-full-blue { width: 100%; margin-top: 10px; background: #2563eb; color: #fff; border: none; padding: 8px; border-radius: 7px; font-size: 12px; font-weight: 700; cursor: pointer; }
.compact-select, .compact-input, .stage-select { padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 12px; background: #fff; }
.rec-list { padding: 14px; display: grid; gap: 12px; }
.rec-card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; background: #f8fafc; }
.rec-top { display: flex; justify-content: space-between; align-items: center; }

/* Form Grid */
.form-grid { padding: 16px 18px; display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
.form-grid label { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: #334155; }
.form-grid input, .form-grid textarea { width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; }
.span-2 { grid-column: span 2; }
.span-4 { grid-column: span 4; }

/* Onboarding Stepper, Blockers, eKYC */
.stepper { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; padding: 14px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.step { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: #64748b; }
.step-dot { width: 24px; height: 24px; border-radius: 50%; background: #e2e8f0; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 11px; }
.step.done { color: #065f46; }
.step.done .step-dot { background: #16a34a; color: #fff; }
.step.active { color: #1d4ed8; }
.step.active .step-dot { background: #2563eb; color: #fff; }
.blocker-banner { margin: 14px 18px 0; padding: 11px 14px; border-radius: 9px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 12.5px; }
.gate-list, .kyc-list, .log-list { display: grid; gap: 10px; }
.gate-row { padding: 11px 13px; border-radius: 9px; border: 1px solid #e2e8f0; background: #fff; }
.gate-row.ok { background: #f0fdf4; border-color: #bbf7d0; }
.gate-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 13px; }
.gate-actions { display: flex; gap: 8px; margin-top: 8px; }
.gate-actions input { flex: 1; }
.kyc-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
.inline-kyc-form { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
.log-row { display: flex; align-items: center; gap: 8px; padding: 7px 10px; border-radius: 7px; background: #f8fafc; border: 1px solid #f1f5f9; }

/* Portals Grid */
.portal-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; padding: 16px 18px; }
.portal-card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; background: #f8fafc; }
.portal-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }

/* Multi-Design ID Card Studio */
.id-preview { border-radius: 16px; padding: 24px; box-shadow: 0 18px 36px rgba(15,23,42,0.14); }
.id-emerald { background: linear-gradient(135deg, #064e3b, #047857); color: #fff; }
.id-midnight { background: linear-gradient(135deg, #0f172a, #1e3a8a); color: #fff; }
.id-minimal { background: #fff; color: #0f172a; border: 2px solid #0f172a; }
.id-top { display: flex; justify-content: space-between; align-items: flex-start; }
.id-org { font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 800; }
.id-sub { font-size: 10px; letter-spacing: .12em; opacity: .75; margin-top: 2px; }
.id-chip { font-size: 10px; font-weight: 800; padding: 3px 9px; border-radius: 999px; background: rgba(255,255,255,0.2); }
.id-minimal .id-chip { background: #0f172a; color: #fff; }
.id-mid { display: flex; align-items: center; gap: 16px; margin: 22px 0; }
.id-avatar { width: 56px; height: 56px; border-radius: 14px; background: rgba(255,255,255,0.18); display: flex; align-items: center; justify-content: center; font-family: 'Outfit', sans-serif; font-size: 20px; font-weight: 800; }
.id-minimal .id-avatar { background: #e2e8f0; color: #0f172a; }
.id-name { font-size: 20px; font-weight: 800; }
.id-role { font-size: 13px; opacity: .9; }
.id-dept { font-size: 11.5px; opacity: .75; margin-top: 2px; }
.id-foot { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.2); font-size: 12px; }
.id-minimal .id-foot { border-top-color: #cbd5e1; }
.id-foot span { display: block; font-size: 9.5px; opacity: .7; }
.link { color: #2563eb; font-weight: 600; text-decoration: underline; }

/* Modals */
.modal-bg { position: fixed; inset: 0; background: rgba(15,23,42,0.5); backdrop-filter: blur(3px); display: flex; align-items: center; justify-content: center; z-index: 999; padding: 16px; }
.modal-box { background: #fff; border-radius: 14px; padding: 22px; width: 100%; max-width: 440px; max-height: 92vh; overflow-y: auto; box-shadow: 0 25px 50px rgba(0,0,0,0.2); animation: apRiseIn 220ms ease both; }
.modal-box.modal-box-lg { max-width: 600px; }
.modal-box h3 { margin: 0 0 14px; font-family: 'Outfit', sans-serif; }
.modal-box label { display: grid; gap: 5px; font-size: 12px; font-weight: 600; }
.modal-box input, .modal-box select { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; font-size: 13px; }
.modal-field-lbl { font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px; }
.modal-two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media (max-width: 560px) { .modal-two-col { grid-template-columns: 1fr; } }

/* Interview Round Type Badges & Picker */
.round-type-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 7px; }
.rt-btn { border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; padding: 8px 10px; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer; text-align: center; transition: all 150ms ease; }
.rt-btn:hover { border-color: #059669; background: #ecfdf5; color: #065f46; transform: translateY(-1px); }
.rt-btn.active { border-color: #059669; background: #059669; color: #fff; box-shadow: 0 4px 10px -4px rgba(5, 150, 105, 0.5); }
.round-pill { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 700; }
.round-pill.rt-violet { background: #f3e8ff; color: #6d28d9; }
.round-pill.rt-amber { background: #fef3c7; color: #b45309; }
.round-pill.rt-blue { background: #dbeafe; color: #1d4ed8; }
.round-pill.rt-teal { background: #ccfbf1; color: #0f766e; }
.round-pill.rt-emerald { background: #d1fae5; color: #065f46; }
.round-pill.rt-slate { background: #e2e8f0; color: #334155; }

/* In-House Interviewer Multi-Select & Table Chips */
.iv-picker-box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; background: #f8fafc; display: flex; flex-direction: column; gap: 8px; }
.iv-picker-search { width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 12.5px; background: #fff; }
.iv-picker-list { max-height: 168px; overflow-y: auto; display: flex; flex-direction: column; gap: 5px; }
.iv-picker-row { display: flex !important; align-items: center; gap: 9px; padding: 7px 9px; border-radius: 8px; background: #fff; border: 1px solid #e2e8f0; cursor: pointer; transition: border-color 150ms ease, background-color 150ms ease; }
.iv-picker-row:hover { border-color: #059669; }
.iv-picker-row.selected { border-color: #059669; background: #ecfdf5; }
.iv-picker-row input[type="checkbox"] { width: 15px; height: 15px; margin: 0; accent-color: #059669; }
.iv-picker-info { flex: 1; display: flex; flex-direction: column; line-height: 1.3; }
.iv-panel-chips { display: flex; flex-wrap: wrap; gap: 5px; }
.iv-emp-chip { display: inline-flex; align-items: center; gap: 5px; background: #f1f5f9; border: 1px solid #e2e8f0; padding: 2px 7px 2px 3px; border-radius: 999px; font-size: 11.5px; font-weight: 600; color: #1e293b; }
.iv-emp-dot { width: 18px; height: 18px; border-radius: 999px; background: #059669; color: #fff; font-size: 10px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
.iv-lead-tag { background: #059669; color: #fff; font-size: 9.5px; font-weight: 700; padding: 1px 6px; border-radius: 999px; }
.iv-panel-tag { background: #e2e8f0; color: #334155; font-size: 9.5px; font-weight: 700; padding: 1px 6px; border-radius: 999px; }

/* Global Blocking Demo Expired Overlay */
.demo-expired-overlay { position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.78); backdrop-filter: blur(5px); display: flex; align-items: center; justify-content: center; padding: 20px; }
.demo-expired-card { width: min(560px, 100%); background: #ffffff; border-radius: 14px; padding: 28px; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35); display: flex; flex-direction: column; gap: 14px; }
.demo-badge { align-self: flex-start; background: #fee2e2; color: #991b1b; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px; }
.demo-expired-card h2 { margin: 0; font-size: 20px; font-weight: 700; color: #0f172a; }
.demo-sub { margin: 0; font-size: 13.5px; color: #475569; line-height: 1.5; }
.demo-sa-msg { background: #fef3c7; border: 1px solid #fcd34d; color: #92400e; padding: 12px 14px; border-radius: 8px; font-size: 13px; }
.demo-sa-msg p { margin: 4px 0 0; }
.demo-pending-box { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px 14px; border-radius: 8px; font-size: 13px; }
.demo-pending-box p { margin: 4px 0 0; }
.demo-form { display: flex; flex-direction: column; gap: 10px; }
.demo-form label { font-size: 12.5px; font-weight: 600; color: #334155; }
.demo-form textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font-size: 13px; font-family: inherit; }
</style>
