<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    hrBase: { type: String, default: '/admin/hr' },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const errorBanner = ref('');

const requirements = ref([]);
const reqMeta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
const reqSearch = ref('');
const reqStatusFilter = ref('all');
let reqSearchTimer = null;

const sources = ref([]);
const availableWorkflows = ref([]);
const selectedRequirement = ref(null);
const workflowTimeline = ref(null);

// Slide-Over Drawer for Creating a New Hiring Requirement (No permanent inline form!)
const createDrawerOpen = ref(false);
const promptText = ref('');
const selectedWorkflowId = ref('');
const analysisPreview = ref(null);
const analyzing = ref(false);

// Editable skills & clarifications
const editableSkills = ref([]);
const newSkill = ref({ skill_name: '', category: 'mandatory', weight: 20, min_years: 2 });
const clarificationAnswers = ref({});
const approvalNotes = ref('');

// Selected source connections
const selectedSourceIds = ref([]);
const showDuplicates = ref(false);

const apiFetch = async (path, options = {}) => {
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': props.csrfToken,
            ...(options.headers || {}),
        },
        ...options,
    });
    const payload = await res.json().catch(() => ({}));
    if (!res.ok) {
        const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
        throw new Error(firstErr || payload.message || `Request failed (${res.status})`);
    }
    return payload;
};

const loadWorkspace = async (keepSelectedId = null, page = 1) => {
    loading.value = true;
    errorBanner.value = '';
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: '15',
            status: reqStatusFilter.value,
        });
        if (reqSearch.value.trim()) params.set('search', reqSearch.value.trim());

        const [reqRes, srcRes, wfRes] = await Promise.all([
            apiFetch(`/requirements?${params.toString()}`),
            apiFetch('/sources'),
            apiFetch('/workflows-studio?category=recruitment&status=active&per_page=50'),
        ]);
        requirements.value = reqRes.data || [];
        reqMeta.value = reqRes.meta || reqMeta.value;
        sources.value = srcRes.data || [];
        availableWorkflows.value = wfRes.data || [];

        if (!selectedWorkflowId.value && availableWorkflows.value.length > 0) {
            selectedWorkflowId.value = availableWorkflows.value[0].id;
        }

        if (selectedSourceIds.value.length === 0) {
            selectedSourceIds.value = sources.value
                .filter((s) => s.status === 'active')
                .map((s) => s.id);
        }

        const targetId = keepSelectedId || selectedRequirement.value?.id || requirements.value[0]?.id;
        if (targetId) {
            await openRequirement(targetId);
        }
    } catch (e) {
        errorBanner.value = e.message;
    } finally {
        loading.value = false;
    }
};

const onSearchReq = () => {
    clearTimeout(reqSearchTimer);
    reqSearchTimer = setTimeout(() => loadWorkspace(null, 1), 250);
};

const openRequirement = async (id) => {
    try {
        const res = await apiFetch(`/requirements/${id}`);
        selectedRequirement.value = res.data;
        workflowTimeline.value = res.workflow;
        editableSkills.value = (res.data.skills || []).map((s) => ({
            skill_name: s.skill_name,
            category: s.category,
            weight: s.weight,
            min_years: s.min_years,
            synonyms: s.synonyms || [],
        }));
        clarificationAnswers.value = { ...(res.data.clarification_answers || {}) };
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    }
};

const openCreateDrawer = () => {
    analysisPreview.value = null;
    promptText.value = '';
    if (!selectedWorkflowId.value && availableWorkflows.value.length > 0) {
        selectedWorkflowId.value = availableWorkflows.value[0].id;
    }
    createDrawerOpen.value = true;
};

const loadGuidedExample = () => {
    promptText.value = 'I need four Java developers with 4-7 years of experience in Hyderabad, with Spring Boot and Microservices.';
};

const selectedWorkflowObj = computed(() => {
    return availableWorkflows.value.find((w) => w.id === selectedWorkflowId.value) || null;
});

const analyzePrompt = async () => {
    if (!promptText.value.trim()) return;
    analyzing.value = true;
    errorBanner.value = '';
    try {
        const res = await apiFetch('/requirements/analyze', {
            method: 'POST',
            body: JSON.stringify({ prompt: promptText.value }),
        });
        analysisPreview.value = res.data;
        emit('notify', { text: 'Requirement Analyst extracted structured criteria and clarifying questions.', type: 'success' });
    } catch (e) {
        errorBanner.value = e.message;
    } finally {
        analyzing.value = false;
    }
};

const createFromPrompt = async () => {
    if (!promptText.value.trim()) return;
    busy.value = true;
    try {
        const res = await apiFetch('/requirements', {
            method: 'POST',
            body: JSON.stringify({
                raw_prompt: promptText.value,
                workflow_definition_id: selectedWorkflowId.value || null,
                ...(analysisPreview.value?.extracted || {}),
            }),
        });
        createDrawerOpen.value = false;
        analysisPreview.value = null;
        promptText.value = '';
        emit('notify', { text: `Created ${res.data.requirement_code} with selected workflow pipeline.`, type: 'success' });
        await loadWorkspace(res.data.id, 1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const addEditableSkill = () => {
    if (!newSkill.value.skill_name.trim()) return;
    editableSkills.value.push({
        skill_name: newSkill.value.skill_name.trim(),
        category: newSkill.value.category,
        weight: Number(newSkill.value.weight) || 15,
        min_years: newSkill.value.min_years ? Number(newSkill.value.min_years) : null,
        synonyms: [],
    });
    newSkill.value.skill_name = '';
};

const removeEditableSkill = (idx) => {
    editableSkills.value.splice(idx, 1);
};

const saveSkills = async () => {
    if (!selectedRequirement.value) return;
    busy.value = true;
    try {
        await apiFetch(`/requirements/${selectedRequirement.value.id}/skills`, {
            method: 'PUT',
            body: JSON.stringify({ skills: editableSkills.value }),
        });
        emit('notify', { text: 'Requirement skills & weights saved.', type: 'success' });
        await openRequirement(selectedRequirement.value.id);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const saveClarifications = async () => {
    if (!selectedRequirement.value) return;
    busy.value = true;
    try {
        await apiFetch(`/requirements/${selectedRequirement.value.id}/clarify`, {
            method: 'POST',
            body: JSON.stringify({ answers: clarificationAnswers.value }),
        });
        emit('notify', { text: 'Clarifications saved. Requirement is ready for HR approval.', type: 'success' });
        await loadWorkspace(selectedRequirement.value.id, reqMeta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const approveRequirement = async () => {
    if (!selectedRequirement.value) return;
    busy.value = true;
    try {
        await apiFetch(`/requirements/${selectedRequirement.value.id}/approve`, {
            method: 'POST',
            body: JSON.stringify({ approval_notes: approvalNotes.value || 'Approved by HR for candidate sourcing.' }),
        });
        approvalNotes.value = '';
        emit('notify', { text: 'Requirement approved! You can now execute candidate sourcing.', type: 'success' });
        await loadWorkspace(selectedRequirement.value.id, reqMeta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const testSource = async (conn) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/sources/${conn.id}/test`, { method: 'POST' });
        emit('notify', { text: res.data.message, type: res.data.ok ? 'success' : 'error' });
        await loadWorkspace(selectedRequirement.value?.id, reqMeta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const runSourcing = async () => {
    if (!selectedRequirement.value) return;
    busy.value = true;
    try {
        const res = await apiFetch(`/requirements/${selectedRequirement.value.id}/source`, {
            method: 'POST',
            body: JSON.stringify({ source_connection_ids: selectedSourceIds.value }),
        });
        emit('notify', {
            text: `Sourcing complete: ${res.data.total_normalized} unique candidates ranked (${res.data.duplicates_merged} duplicate merged).`,
            type: 'success',
        });
        await loadWorkspace(selectedRequirement.value.id, reqMeta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const updateSelection = async (result, status) => {
    if (!selectedRequirement.value) return;
    busy.value = true;
    try {
        await apiFetch(`/requirements/${selectedRequirement.value.id}/selections`, {
            method: 'POST',
            body: JSON.stringify({ result_id: result.id, hr_selection_status: status }),
        });
        emit('notify', { text: `${result.candidate_name} marked as ${status}.`, type: 'success' });
        await openRequirement(selectedRequirement.value.id);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const visibleResults = computed(() => {
    const all = selectedRequirement.value?.sourcing_results || [];
    if (showDuplicates.value) return all;
    return all.filter((r) => !r.is_duplicate);
});

const duplicateCount = computed(() => {
    return (selectedRequirement.value?.sourcing_results || []).filter((r) => r.is_duplicate).length;
});

const attachedSteps = computed(() => {
    const snap = selectedRequirement.value?.workflow_steps_snapshot;
    if (Array.isArray(snap) && snap.length > 0) return snap;
    return selectedRequirement.value?.workflow_definition?.steps_json || [];
});

const isApproved = computed(() => Boolean(selectedRequirement.value?.approved_at));
const statusLabel = (s) => (s || '').replaceAll('_', ' ');

onMounted(() => loadWorkspace());
</script>

<template>
    <div class="req-v3">
        <!-- Page Header (Zero inline form clutter — Drawer triggered by primary button) -->
        <header class="page-head">
            <div>
                <h1>Hiring Requirements &amp; AI Sourcing</h1>
                <p class="req-sub">Create structured requirements, attach a multi-step Workflow Pipeline, approve skills, and run verified candidate sourcing.</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <a :href="`${hrBase}/workflows`" class="req-btn outline" style="text-decoration: none;">Manage Workflows</a>
                <button type="button" class="req-btn primary" @click="openCreateDrawer">+ New Hiring Requirement</button>
            </div>
        </header>

        <div v-if="errorBanner" class="req-alert error">
            <strong>Action Required:</strong> {{ errorBanner }}
        </div>

        <div v-if="loading" class="req-empty">Loading hiring requirements and source connections...</div>

        <div v-else class="req-layout">
            <!-- LEFT RAIL: SEARCHABLE, PAGINATED REQUIREMENTS -->
            <aside class="req-sidebar">
                <div class="req-card">
                    <div class="req-card-head" style="flex-direction: column; gap: 8px;">
                        <div style="display: flex; justify-content: space-between; width: 100%; align-items: center;">
                            <h3>Requirements ({{ reqMeta.total }})</h3>
                        </div>
                        <input v-model="reqSearch" type="search" class="req-input sm" placeholder="Search code, title, city..." @input="onSearchReq">
                        <select v-model="reqStatusFilter" class="req-input sm" @change="loadWorkspace(null, 1)">
                            <option value="all">All Statuses</option>
                            <option value="clarification">Clarification</option>
                            <option value="awaiting_approval">Awaiting Approval</option>
                            <option value="ready_to_source">Ready to Source</option>
                            <option value="candidate_review">Candidate Review</option>
                        </select>
                    </div>
                    <div v-if="requirements.length === 0" class="req-empty">
                        No requirements found. Click "+ New Hiring Requirement".
                    </div>
                    <div v-else class="req-list">
                        <button
                            v-for="req in requirements"
                            :key="req.id"
                            type="button"
                            :class="['req-item', { active: selectedRequirement?.id === req.id }]"
                            @click="openRequirement(req.id)"
                        >
                            <div class="req-item-top">
                                <code>{{ req.requirement_code }}</code>
                                <span :class="['req-tag', req.approved_at ? 'emerald' : 'amber']">{{ statusLabel(req.status) }}</span>
                            </div>
                            <div class="req-item-title">{{ req.title }}</div>
                            <div class="req-item-meta">
                                {{ req.headcount }} openings · {{ req.location || 'Any city' }} · {{ req.unique_candidates_count || 0 }} sourced
                            </div>
                            <div v-if="req.workflow_definition" class="req-muted-xs" style="margin-top: 3px; color: #059669;">
                                Pipeline: {{ req.workflow_definition.name }}
                            </div>
                        </button>
                    </div>
                    <div v-if="reqMeta.last_page > 1" class="req-rail-pager">
                        <button type="button" class="req-btn outline sm" :disabled="reqMeta.current_page <= 1" @click="loadWorkspace(null, reqMeta.current_page - 1)">Prev</button>
                        <span class="req-muted-xs">{{ reqMeta.current_page }} / {{ reqMeta.last_page }}</span>
                        <button type="button" class="req-btn outline sm" :disabled="reqMeta.current_page >= reqMeta.last_page" @click="loadWorkspace(null, reqMeta.current_page + 1)">Next</button>
                    </div>
                </div>
            </aside>

            <!-- MAIN WORKSPACE -->
            <div v-if="selectedRequirement" class="req-main">
                <!-- REQUIREMENT HEADER & ATTACHED WORKFLOW PIPELINE -->
                <section class="req-card">
                    <div class="req-card-head">
                        <div>
                            <div class="req-item-top" style="justify-content: flex-start; gap: 10px;">
                                <code>{{ selectedRequirement.requirement_code }}</code>
                                <span :class="['req-tag', isApproved ? 'emerald' : 'amber']">{{ statusLabel(selectedRequirement.status) }}</span>
                                <span v-if="selectedRequirement.workflow_definition" class="req-tag slate">
                                    Workflow: {{ selectedRequirement.workflow_definition.name }}
                                </span>
                            </div>
                            <h2 style="margin-top: 6px;">{{ selectedRequirement.title }}</h2>
                            <p class="req-sub">{{ selectedRequirement.summary }}</p>
                        </div>
                        <div class="req-meta-box">
                            <div><strong>{{ selectedRequirement.headcount }}</strong> openings</div>
                            <div>{{ selectedRequirement.min_experience_years ?? '0' }}–{{ selectedRequirement.max_experience_years ?? 'Any' }} yrs</div>
                            <div>{{ selectedRequirement.location || 'Location TBD' }} ({{ selectedRequirement.work_mode }})</div>
                        </div>
                    </div>

                    <!-- Attached Custom Workflow Steps (if attached) or Default State Track -->
                    <div v-if="attachedSteps.length > 0" class="req-wf-track">
                        <div v-for="(step, idx) in attachedSteps" :key="idx" class="req-wf-step">
                            <span class="wf-num">{{ idx + 1 }}</span>
                            <div>
                                <strong>{{ step.title }}</strong>
                                <div class="req-muted-xs">
                                    {{ step.owner_type?.replaceAll('_', ' ') }}<template v-if="step.requires_approval"> · Gate</template>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="req-stepper">
                        <span
                            v-for="stage in ['draft', 'clarification', 'awaiting_approval', 'ready_to_source', 'sourcing', 'candidate_review', 'engagement', 'interviewing', 'offer', 'filled']"
                            :key="stage"
                            :class="['req-step', { current: selectedRequirement.status === stage }]"
                        >
                            {{ statusLabel(stage) }}
                        </span>
                    </div>
                </section>

                <!-- CLARIFICATIONS + EDITABLE SKILLS + HR APPROVAL GATE -->
                <div class="req-two-col">
                    <section class="req-card">
                        <div class="req-card-head">
                            <h3>Editable Skills &amp; Weights</h3>
                            <button type="button" class="req-btn outline sm" :disabled="busy" @click="saveSkills">Save Skills</button>
                        </div>
                        <div class="req-card-body">
                            <table class="req-table">
                                <thead>
                                    <tr><th>Skill</th><th>Category</th><th>Weight</th><th></th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(sk, idx) in editableSkills" :key="idx">
                                        <td>
                                            <strong>{{ sk.skill_name }}</strong>
                                            <div v-if="sk.synonyms?.length" class="req-muted-xs">Synonyms: {{ sk.synonyms.join(', ') }}</div>
                                        </td>
                                        <td>
                                            <select v-model="sk.category" class="req-input sm">
                                                <option value="mandatory">Mandatory</option>
                                                <option value="preferred">Preferred</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input v-model.number="sk.weight" type="number" min="1" max="100" class="req-input sm" style="width: 64px;">
                                        </td>
                                        <td>
                                            <button type="button" class="req-link-danger" @click="removeEditableSkill(idx)">Remove</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="req-add-skill">
                                <input v-model="newSkill.skill_name" placeholder="Add skill (e.g. Kafka)" class="req-input sm">
                                <select v-model="newSkill.category" class="req-input sm">
                                    <option value="mandatory">Mandatory</option>
                                    <option value="preferred">Preferred</option>
                                </select>
                                <input v-model.number="newSkill.weight" type="number" min="1" max="100" class="req-input sm" style="width: 64px;">
                                <button type="button" class="req-btn outline sm" @click="addEditableSkill">Add</button>
                            </div>
                        </div>
                    </section>

                    <section class="req-card">
                        <div class="req-card-head">
                            <h3>Clarifications &amp; HR Approval Gate</h3>
                        </div>
                        <div class="req-card-body">
                            <div v-if="selectedRequirement.clarifying_questions?.length" class="req-clarify-list">
                                <div v-for="q in selectedRequirement.clarifying_questions" :key="q.key" class="req-clarify-item">
                                    <label>{{ q.question }}</label>
                                    <input
                                        v-model="clarificationAnswers[q.key]"
                                        :placeholder="(q.suggested_options || []).join(' / ')"
                                        class="req-input"
                                    >
                                </div>
                                <button type="button" class="req-btn outline sm" :disabled="busy" @click="saveClarifications">
                                    Save Clarifications
                                </button>
                            </div>

                            <div class="req-approval-box">
                                <div v-if="isApproved" class="req-approved-banner">
                                    <strong>Approved for Sourcing</strong> by {{ selectedRequirement.approver?.name || 'HR Admin' }}
                                    <div v-if="selectedRequirement.approval_notes" class="req-muted-xs">{{ selectedRequirement.approval_notes }}</div>
                                </div>
                                <div v-else>
                                    <p class="req-sub" style="margin-bottom: 8px;">
                                        Sourcing connectors remain locked until HR explicitly approves this requirement.
                                    </p>
                                    <input v-model="approvalNotes" placeholder="Approval note (optional)" class="req-input" style="margin-bottom: 8px;">
                                    <button type="button" class="req-btn primary" :disabled="busy" @click="approveRequirement">
                                        Approve Requirement for Sourcing
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- SOURCE CONNECTIONS -->
                <section class="req-card">
                    <div class="req-card-head">
                        <div>
                            <h3>Recruitment Source Connectors</h3>
                            <p class="req-sub">Only verified active connectors can execute. Demo datasets are explicitly badged; unconnected external portals require API credentials.</p>
                        </div>
                        <button
                            type="button"
                            class="req-btn primary"
                            :disabled="busy || !isApproved || selectedSourceIds.length === 0"
                            @click="runSourcing"
                        >
                            {{ busy ? 'Running Sourcing...' : 'Run Candidate Sourcing' }}
                        </button>
                    </div>
                    <div class="req-card-body req-sources-grid">
                        <div v-for="conn in sources" :key="conn.id" :class="['req-source-card', { disabled: conn.status !== 'active' }]">
                            <div class="req-source-top">
                                <label class="req-checkbox-label">
                                    <input v-model="selectedSourceIds" type="checkbox" :value="conn.id" :disabled="conn.status !== 'active'">
                                    <strong>{{ conn.display_name }}</strong>
                                </label>
                                <div style="display: flex; gap: 6px;">
                                    <span v-if="conn.is_demo" class="req-tag amber">DEMO</span>
                                    <span :class="['req-tag', conn.status === 'active' ? 'emerald' : 'slate']">{{ statusLabel(conn.status) }}</span>
                                </div>
                            </div>
                            <div class="req-muted-xs">Type: {{ conn.provider_type }} · Capabilities: {{ (conn.capabilities || []).join(', ') }}</div>
                            <div v-if="conn.last_error" class="req-error-xs">{{ conn.last_error }}</div>
                            <div style="margin-top: 8px;">
                                <button type="button" class="req-btn outline sm" :disabled="busy" @click="testSource(conn)">Test Connection</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- CANDIDATE DISCOVERY POOL -->
                <section class="req-card">
                    <div class="req-card-head">
                        <div>
                            <h3>Candidate Discovery Pool ({{ visibleResults.length }} unique)</h3>
                            <p class="req-sub">Explainable weighted matching. Missing candidate attributes are disclosed neutrally and never penalized.</p>
                        </div>
                        <label v-if="duplicateCount > 0" class="req-checkbox-label req-muted-xs">
                            <input v-model="showDuplicates" type="checkbox">
                            Show {{ duplicateCount }} merged duplicate(s)
                        </label>
                    </div>
                    <div class="req-card-body">
                        <div v-if="visibleResults.length === 0" class="req-empty">
                            No candidates sourced yet. Approve the requirement and click "Run Candidate Sourcing".
                        </div>
                        <div v-else class="req-candidates">
                            <article v-for="cand in visibleResults" :key="cand.id" :class="['req-cand-card', { duplicate: cand.is_duplicate }]">
                                <div class="req-cand-head">
                                    <div>
                                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                            <strong>{{ cand.candidate_name }}</strong>
                                            <span class="req-tag slate">{{ cand.current_title || 'Role unspecified' }}</span>
                                            <span v-if="cand.normalized_profile?.is_demo_record" class="req-tag amber">DEMO PROFILE</span>
                                            <span v-if="cand.is_duplicate" class="req-tag red">DUPLICATE MERGED</span>
                                            <span :class="['req-tag', cand.hr_selection_status === 'selected' || cand.hr_selection_status === 'shortlisted' ? 'emerald' : cand.hr_selection_status === 'rejected' ? 'red' : 'neutral']">
                                                {{ statusLabel(cand.hr_selection_status) }}
                                            </span>
                                        </div>
                                        <div class="req-muted-xs" style="margin-top: 4px;">
                                            {{ cand.current_company || 'Company unspecified' }} · {{ cand.location || 'Location unspecified' }} ·
                                            {{ cand.experience_years !== null ? `${cand.experience_years} yrs` : 'Exp unspecified' }} ·
                                            Notice: {{ cand.notice_period || 'Not disclosed' }} ·
                                            Source: {{ cand.source_connection?.display_name || 'Connector' }}
                                        </div>
                                    </div>
                                    <div class="req-score-box">
                                        <div class="req-score-num">{{ cand.match_score }}%</div>
                                        <div class="req-muted-xs">Mandatory {{ cand.mandatory_coverage }}% · Pref {{ cand.preferred_coverage }}%</div>
                                    </div>
                                </div>

                                <div class="req-cand-explain">
                                    <div v-if="cand.match_explanation?.matched_mandatory?.length" class="req-explain-row">
                                        <span class="req-muted-xs">Matched Mandatory:</span>
                                        <span v-for="m in cand.match_explanation.matched_mandatory" :key="m.skill" class="req-tag emerald">
                                            {{ m.skill }}<template v-if="m.matched_via !== m.skill.toLowerCase()"> (via {{ m.matched_via }})</template>
                                        </span>
                                    </div>
                                    <div v-if="cand.match_explanation?.missing_mandatory?.length" class="req-explain-row">
                                        <span class="req-muted-xs">Missing Mandatory:</span>
                                        <span v-for="m in cand.match_explanation.missing_mandatory" :key="m" class="req-tag red">{{ m }}</span>
                                    </div>
                                    <div v-if="cand.missing_fields?.length" class="req-explain-row">
                                        <span class="req-muted-xs">Not Disclosed (Neutral):</span>
                                        <span v-for="mf in cand.missing_fields" :key="mf" class="req-tag neutral">{{ statusLabel(mf) }}</span>
                                    </div>
                                </div>

                                <div v-if="!cand.is_duplicate" class="req-cand-actions">
                                    <button type="button" class="req-btn primary sm" :disabled="busy" @click="updateSelection(cand, 'selected')">Select for Outreach</button>
                                    <button type="button" class="req-btn outline sm" :disabled="busy" @click="updateSelection(cand, 'shortlisted')">Shortlist</button>
                                    <button type="button" class="req-btn danger sm" :disabled="busy" @click="updateSelection(cand, 'rejected')">Reject</button>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>

                <!-- LIVE WORKFLOW & AI AGENT ACTIVITY TIMELINE -->
                <section class="req-card">
                    <div class="req-card-head"><h3>Live Workflow &amp; AI Agent Activity Timeline</h3></div>
                    <div class="req-card-body">
                        <div v-if="!workflowTimeline?.activity_timeline?.length" class="req-empty">No agent activity recorded yet.</div>
                        <ol v-else class="req-timeline">
                            <li v-for="ev in workflowTimeline.activity_timeline" :key="ev.id" class="req-timeline-item">
                                <div class="req-timeline-top">
                                    <strong>{{ ev.agent_name }}</strong>
                                    <span class="req-tag neutral">{{ ev.execution_mode }}</span>
                                    <span class="req-muted-xs">{{ ev.duration_ms }} ms · {{ ev.actor?.name || 'System' }}</span>
                                </div>
                                <div class="req-timeline-body">{{ ev.output_summary }}</div>
                            </li>
                        </ol>
                    </div>
                </section>
            </div>
        </div>

        <!-- SLIDE-OVER DRAWER: NEW HIRING REQUIREMENT WITH WORKFLOW SELECTION -->
        <div v-if="createDrawerOpen" class="drawer-backdrop" @click.self="createDrawerOpen = false">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>New Hiring Requirement</h2>
                        <p class="req-sub">Describe the role in plain language and select which Workflow Pipeline it should follow.</p>
                    </div>
                    <button type="button" class="req-btn outline sm" @click="createDrawerOpen = false">Close</button>
                </div>

                <div class="drawer-body">
                    <div class="drawer-field">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <label>1. Hiring Requirement Prompt</label>
                            <button type="button" class="req-link-emerald" @click="loadGuidedExample">Use 4 Java Developers example</button>
                        </div>
                        <textarea
                            v-model="promptText"
                            rows="3"
                            class="req-textarea"
                            placeholder="Example: I need four Java developers with 4-7 years of experience in Hyderabad, with Spring Boot and Microservices."
                        />
                        <div style="display: flex; justify-content: flex-end;">
                            <button type="button" class="req-btn outline sm" :disabled="analyzing || !promptText.trim()" @click="analyzePrompt">
                                {{ analyzing ? 'Analyzing...' : 'Preview AI Extraction' }}
                            </button>
                        </div>
                    </div>

                    <div v-if="analysisPreview" class="req-preview">
                        <div class="req-preview-head">
                            <strong>{{ analysisPreview.extracted.title }}</strong>
                            <span class="req-tag neutral">{{ analysisPreview.agent_execution.execution_mode }}</span>
                        </div>
                        <div class="req-meta-strip">
                            <span>Openings: <strong>{{ analysisPreview.extracted.headcount }}</strong></span>
                            <span>Exp: <strong>{{ analysisPreview.extracted.min_experience_years ?? 'Any' }}–{{ analysisPreview.extracted.max_experience_years ?? 'Any' }} yrs</strong></span>
                            <span>City: <strong>{{ analysisPreview.extracted.location || 'Unspecified' }}</strong></span>
                        </div>
                        <div class="req-skill-chips">
                            <span v-for="sk in analysisPreview.extracted.skills" :key="sk.skill_name" :class="['req-tag', sk.category === 'mandatory' ? 'emerald' : 'slate']">
                                {{ sk.skill_name }} ({{ sk.category }})
                            </span>
                        </div>
                    </div>

                    <div class="drawer-field">
                        <label>2. Select Workflow / Hiring Pipeline</label>
                        <select v-model="selectedWorkflowId" class="req-input">
                            <option value="">Default Standard Requirement Lifecycle</option>
                            <option v-for="wf in availableWorkflows" :key="wf.id" :value="wf.id">
                                {{ wf.name }} ({{ (wf.steps_json || []).length }} steps)
                            </option>
                        </select>

                        <div v-if="selectedWorkflowObj?.steps_json?.length" class="drawer-wf-preview">
                            <div class="req-muted-xs" style="margin-bottom: 6px; font-weight: 600;">Selected Pipeline Steps:</div>
                            <ol class="drawer-step-list">
                                <li v-for="(s, i) in selectedWorkflowObj.steps_json" :key="i">
                                    <strong>{{ i + 1 }}. {{ s.title }}</strong>
                                    <span class="req-muted-xs"> — {{ s.owner_type?.replaceAll('_', ' ') }}<template v-if="s.requires_approval"> (Approval Gate)</template></span>
                                </li>
                            </ol>
                        </div>
                    </div>

                    <div class="drawer-foot">
                        <button type="button" class="req-btn outline" @click="createDrawerOpen = false">Cancel</button>
                        <button type="button" class="req-btn primary" :disabled="busy || !promptText.trim()" @click="createFromPrompt">
                            {{ busy ? 'Creating...' : 'Create Requirement' }}
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.req-v3 { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.req-alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; font-size: 13px; }
.req-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.req-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding: 14px 18px; border-bottom: 1px solid #f1f5f9; }
.req-card-head h2 { margin: 0; font-size: 16px; font-weight: 700; }
.req-card-head h3 { margin: 0; font-size: 14px; font-weight: 700; }
.req-sub { margin: 4px 0 0; font-size: 12.5px; color: #475569; }
.req-card-body { padding: 16px 18px; }
.req-textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font-size: 13.5px; font-family: inherit; resize: vertical; }
.req-btn { border: 1px solid transparent; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; }
.req-btn.sm { padding: 5px 10px; font-size: 12px; }
.req-btn.primary { background: #059669; color: #ffffff; }
.req-btn.primary:disabled { opacity: 0.5; cursor: not-allowed; }
.req-btn.outline { background: #ffffff; border-color: #cbd5e1; color: #1e293b; }
.req-btn.danger { background: #fff1f2; border-color: #fecdd3; color: #be123c; }
.req-link-emerald { background: none; border: 0; color: #059669; font-size: 12px; font-weight: 600; cursor: pointer; }
.req-preview { padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; }
.req-preview-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px; font-size: 13px; }
.req-meta-strip { display: flex; gap: 16px; flex-wrap: wrap; font-size: 12.5px; color: #334155; margin-bottom: 8px; }
.req-skill-chips { display: flex; gap: 6px; flex-wrap: wrap; }
.req-tag { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.req-tag.emerald { background: #d1fae5; color: #065f46; }
.req-tag.amber { background: #fef3c7; color: #92400e; }
.req-tag.red { background: #fee2e2; color: #991b1b; }
.req-tag.slate { background: #e2e8f0; color: #334155; }
.req-tag.neutral { background: #f1f5f9; color: #475569; }
.req-layout { display: grid; grid-template-columns: 290px 1fr; gap: 16px; align-items: start; }
@media (max-width: 960px) { .req-layout { grid-template-columns: 1fr; } }
.req-list { display: flex; flex-direction: column; }
.req-item { text-align: left; background: #ffffff; border: 0; border-bottom: 1px solid #f1f5f9; padding: 12px 14px; cursor: pointer; }
.req-item.active { background: #ecfdf5; border-left: 3px solid #059669; }
.req-item-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; }
.req-item-title { font-size: 13.5px; font-weight: 600; color: #0f172a; margin-top: 4px; }
.req-item-meta { font-size: 11.5px; color: #64748b; margin-top: 3px; }
.req-rail-pager { display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; border-top: 1px solid #f1f5f9; }
.req-main { display: flex; flex-direction: column; gap: 16px; }
.req-meta-box { text-align: right; font-size: 12.5px; color: #334155; line-height: 1.5; }
.req-wf-track { display: flex; gap: 10px; overflow-x: auto; padding: 12px 18px; background: #f8fafc; border-top: 1px solid #f1f5f9; }
.req-wf-step { display: flex; align-items: center; gap: 8px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 7px 11px; min-width: 175px; font-size: 12px; }
.wf-num { width: 20px; height: 20px; border-radius: 999px; background: #059669; color: #ffffff; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.req-stepper { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 18px; background: #f8fafc; border-top: 1px solid #f1f5f9; }
.req-step { font-size: 11px; padding: 3px 9px; border-radius: 6px; background: #e2e8f0; color: #475569; text-transform: capitalize; }
.req-step.current { background: #059669; color: #ffffff; font-weight: 700; }
.req-two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 960px) { .req-two-col { grid-template-columns: 1fr; } }
.req-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.req-table th, .req-table td { text-align: left; padding: 7px 6px; border-bottom: 1px solid #f1f5f9; }
.req-input { width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px 8px; font-size: 12.5px; background: #ffffff; }
.req-input.sm { padding: 5px 7px; font-size: 12px; }
.req-add-skill { display: flex; gap: 8px; margin-top: 10px; }
.req-link-danger { background: none; border: 0; color: #dc2626; font-size: 12px; cursor: pointer; }
.req-clarify-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }
.req-clarify-item label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 4px; }
.req-approval-box { padding-top: 12px; border-top: 1px solid #f1f5f9; }
.req-approved-banner { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 10px 12px; border-radius: 8px; font-size: 12.5px; }
.req-sources-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }
.req-source-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; background: #ffffff; }
.req-source-card.disabled { background: #f8fafc; opacity: 0.85; }
.req-source-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
.req-checkbox-label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer; }
.req-muted-xs { font-size: 11.5px; color: #64748b; }
.req-error-xs { font-size: 11.5px; color: #b91c1c; margin-top: 4px; }
.req-candidates { display: flex; flex-direction: column; gap: 12px; }
.req-cand-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; background: #ffffff; }
.req-cand-card.duplicate { background: #fafafa; opacity: 0.75; }
.req-cand-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.req-score-box { text-align: right; min-width: 110px; }
.req-score-num { font-size: 20px; font-weight: 800; color: #059669; }
.req-cand-explain { margin-top: 10px; padding-top: 10px; border-top: 1px solid #f1f5f9; display: flex; flex-direction: column; gap: 6px; }
.req-explain-row { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.req-cand-actions { margin-top: 10px; display: flex; gap: 8px; }
.req-timeline { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px; }
.req-timeline-item { border-left: 2px solid #10b981; padding-left: 12px; }
.req-timeline-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12.5px; }
.req-timeline-body { font-size: 12.5px; color: #334155; margin-top: 3px; }
.req-empty { padding: 24px; text-align: center; color: #64748b; font-size: 13px; }

.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(560px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; box-shadow: -8px 0 28px rgba(15, 23, 42, 0.16); }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 16px; }
.drawer-field { display: flex; flex-direction: column; gap: 7px; }
.drawer-field label { font-size: 12.5px; font-weight: 700; color: #0f172a; }
.drawer-wf-preview { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; margin-top: 4px; }
.drawer-step-list { margin: 0; padding-left: 16px; display: flex; flex-direction: column; gap: 5px; font-size: 12.5px; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
