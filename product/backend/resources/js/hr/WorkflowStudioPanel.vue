<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const workflows = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 12, total: 0, from: 0, to: 0 });
const summary = ref({ total: 0, active: 0, draft: 0, by_category: [] });

// Filters
const search = ref('');
const category = ref('all');
const status = ref('all');
const perPage = ref(12);
let searchTimer = null;

// Slide-Over Drawer for Creating / Editing a Workflow
const drawerOpen = ref(false);
const editingId = ref(null);
const form = ref({
    name: '',
    category: 'recruitment',
    description: '',
    trigger_event: 'requirement_created',
    is_active: true,
    steps_json: [],
});

const stepTypes = [
    { value: 'ai_extract', label: 'AI Requirement Extraction' },
    { value: 'hr_approval', label: 'HR Approval Gate' },
    { value: 'source_connectors', label: 'Multi-Source Connectors' },
    { value: 'ai_match', label: 'Explainable AI Matching' },
    { value: 'candidate_outreach', label: 'Candidate Outreach' },
    { value: 'interview_round', label: 'Interview Round' },
    { value: 'offer_approval', label: 'Offer Approval & Release' },
    { value: 'onboarding_kyc', label: 'Onboarding & eKYC Verification' },
    { value: 'custom', label: 'Custom Step' },
];

const ownerTypes = [
    { value: 'ai_agent', label: 'AI Agent' },
    { value: 'hr_admin', label: 'HR Admin' },
    { value: 'hiring_manager', label: 'Hiring Manager' },
    { value: 'candidate', label: 'Candidate / Employee' },
];

const apiFetch = async (path, options = {}) => {
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': props.csrfToken,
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

const loadWorkflows = async (page = 1) => {
    loading.value = true;
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: String(perPage.value),
            category: category.value,
            status: status.value,
        });
        if (search.value.trim()) params.set('search', search.value.trim());

        const res = await apiFetch(`/workflows-studio?${params.toString()}`);
        workflows.value = res.data || [];
        meta.value = res.meta || meta.value;
        summary.value = res.summary || summary.value;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadWorkflows(1), 250);
};

const openCreateDrawer = () => {
    editingId.value = null;
    form.value = {
        name: '',
        category: 'recruitment',
        description: '',
        trigger_event: 'requirement_created',
        is_active: true,
        steps_json: [
            { title: 'AI Requirement Extraction', step_type: 'ai_extract', owner_type: 'ai_agent', requires_approval: false },
            { title: 'HR Approval Gate', step_type: 'hr_approval', owner_type: 'hr_admin', requires_approval: true },
            { title: 'Multi-Source Candidate Discovery', step_type: 'source_connectors', owner_type: 'ai_agent', requires_approval: false },
            { title: 'Explainable Matching & Ranking', step_type: 'ai_match', owner_type: 'ai_agent', requires_approval: false },
        ],
    };
    drawerOpen.value = true;
};

const openEditDrawer = (wf) => {
    editingId.value = wf.id;
    form.value = {
        name: wf.name,
        category: wf.category || 'recruitment',
        description: wf.description || '',
        trigger_event: wf.trigger_event || 'requirement_created',
        is_active: Boolean(wf.is_active),
        steps_json: (wf.steps_json || []).map((s) => ({
            title: s.title,
            step_type: s.step_type || 'custom',
            owner_type: s.owner_type || 'hr_admin',
            requires_approval: Boolean(s.requires_approval),
        })),
    };
    if (form.value.steps_json.length === 0) {
        addStep();
    }
    drawerOpen.value = true;
};

const addStep = () => {
    form.value.steps_json.push({
        title: 'New Pipeline Step',
        step_type: 'interview_round',
        owner_type: 'hiring_manager',
        requires_approval: false,
    });
};

const moveStep = (idx, dir) => {
    const target = idx + dir;
    if (target < 0 || target >= form.value.steps_json.length) return;
    const arr = [...form.value.steps_json];
    [arr[idx], arr[target]] = [arr[target], arr[idx]];
    form.value.steps_json = arr;
};

const removeStep = (idx) => {
    if (form.value.steps_json.length <= 1) return;
    form.value.steps_json.splice(idx, 1);
};

const saveWorkflow = async () => {
    busy.value = true;
    try {
        if (editingId.value) {
            await apiFetch(`/workflows-studio/${editingId.value}`, {
                method: 'PUT',
                body: JSON.stringify(form.value),
            });
            emit('notify', { text: 'Workflow updated.', type: 'success' });
        } else {
            await apiFetch('/workflows-studio', {
                method: 'POST',
                body: JSON.stringify(form.value),
            });
            emit('notify', { text: 'New workflow created and ready to attach to hiring requirements.', type: 'success' });
        }
        drawerOpen.value = false;
        await loadWorkflows(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const toggleActive = async (wf) => {
    busy.value = true;
    try {
        await apiFetch(`/workflows-studio/${wf.id}`, {
            method: 'PUT',
            body: JSON.stringify({ is_active: !wf.is_active }),
        });
        emit('notify', { text: `${wf.name} marked ${!wf.is_active ? 'active' : 'draft'}.`, type: 'success' });
        await loadWorkflows(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

onMounted(() => loadWorkflows(1));
</script>

<template>
    <div class="wf-wrap">
        <header class="page-head">
            <div>
                <h1>Workflows &amp; Hiring Pipelines</h1>
                <p class="sub">Design reusable multi-step pipelines with approval gates and AI agents. Attach any workflow when creating a Hiring Requirement.</p>
            </div>
            <button type="button" class="btn-primary" @click="openCreateDrawer">+ Create Workflow</button>
        </header>

        <!-- Summary Metrics (Handles 100+ Workflows) -->
        <section class="stat-strip">
            <div class="stat-card"><span>Total Workflows</span><strong>{{ summary.total }}</strong></div>
            <div class="stat-card"><span>Active Pipelines</span><strong>{{ summary.active }}</strong></div>
            <div class="stat-card"><span>Drafts</span><strong>{{ summary.draft }}</strong></div>
            <div class="stat-card"><span>Categories</span><strong>{{ summary.by_category.length }}</strong></div>
        </section>

        <!-- Search & Multi-Facet Filter Bar -->
        <section class="toolbar">
            <input v-model="search" type="search" class="ctrl search" placeholder="Search workflows by name, trigger, or description..." @input="onSearchInput">
            <select v-model="category" class="ctrl" @change="loadWorkflows(1)">
                <option value="all">All Categories</option>
                <option value="recruitment">Recruitment</option>
                <option value="onboarding">Onboarding</option>
                <option value="approval">Approvals</option>
                <option value="offboarding">Offboarding</option>
            </select>
            <select v-model="status" class="ctrl" @change="loadWorkflows(1)">
                <option value="all">All Statuses</option>
                <option value="active">Active</option>
                <option value="draft">Draft</option>
            </select>
            <select v-model.number="perPage" class="ctrl" @change="loadWorkflows(1)">
                <option :value="12">12 / page</option>
                <option :value="25">25 / page</option>
                <option :value="50">50 / page</option>
            </select>
        </section>

        <!-- Paginated Workflow List -->
        <div v-if="loading" class="empty">Loading workflows...</div>
        <div v-else-if="workflows.length === 0" class="empty">
            No workflows match your filters. Click "+ Create Workflow" to design one.
        </div>
        <div v-else class="wf-grid">
            <article v-for="wf in workflows" :key="wf.id" class="wf-card">
                <div class="wf-card-top">
                    <div>
                        <div class="wf-badges">
                            <span class="pill slate">{{ wf.category || 'recruitment' }}</span>
                            <span :class="['pill', wf.is_active ? 'emerald' : 'amber']">{{ wf.is_active ? 'Active' : 'Draft' }}</span>
                            <span class="muted-xs">v{{ wf.version }} · {{ wf.executions_count || 0 }} runs</span>
                        </div>
                        <h3>{{ wf.name }}</h3>
                        <p v-if="wf.description" class="wf-desc">{{ wf.description }}</p>
                    </div>
                    <div class="wf-actions">
                        <button type="button" class="btn-outline sm" @click="openEditDrawer(wf)">Edit Steps</button>
                        <button type="button" class="btn-outline sm" :disabled="busy" @click="toggleActive(wf)">
                            {{ wf.is_active ? 'Pause' : 'Activate' }}
                        </button>
                    </div>
                </div>

                <!-- Visual Horizontal Step Pipeline -->
                <div class="step-track">
                    <div v-for="(step, idx) in (wf.steps_json || [])" :key="idx" class="step-node">
                        <span class="step-num">{{ idx + 1 }}</span>
                        <div class="step-info">
                            <strong>{{ step.title }}</strong>
                            <span class="muted-xs">
                                {{ step.owner_type?.replaceAll('_', ' ') }}
                                <template v-if="step.requires_approval"> · Approval Gate</template>
                            </span>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <!-- Pagination Footer -->
        <footer v-if="meta.total > 0" class="pager">
            <span class="muted-xs">Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }} workflows</span>
            <div class="pager-btns">
                <button type="button" class="btn-outline sm" :disabled="meta.current_page <= 1" @click="loadWorkflows(meta.current_page - 1)">Previous</button>
                <span class="muted-xs">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
                <button type="button" class="btn-outline sm" :disabled="meta.current_page >= meta.last_page" @click="loadWorkflows(meta.current_page + 1)">Next</button>
            </div>
        </footer>

        <!-- Slide-Over Drawer: Create / Edit Multi-Step Workflow -->
        <div v-if="drawerOpen" class="drawer-backdrop" @click.self="drawerOpen = false">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>{{ editingId ? 'Edit Workflow Pipeline' : 'Create New Workflow Pipeline' }}</h2>
                        <p class="sub">Configure ordered steps, owners, and mandatory HR approval gates.</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="drawerOpen = false">Close</button>
                </div>

                <form class="drawer-body" @submit.prevent="saveWorkflow">
                    <div class="field-grid">
                        <div class="field">
                            <label>Workflow Name</label>
                            <input v-model="form.name" required class="ctrl" placeholder="e.g. Senior Java Engineering Pipeline">
                        </div>
                        <div class="field">
                            <label>Category</label>
                            <select v-model="form.category" class="ctrl">
                                <option value="recruitment">Recruitment</option>
                                <option value="onboarding">Onboarding</option>
                                <option value="approval">Approvals</option>
                                <option value="offboarding">Offboarding</option>
                            </select>
                        </div>
                    </div>

                    <div class="field">
                        <label>Description</label>
                        <textarea v-model="form.description" rows="2" class="ctrl" placeholder="Explain when HR teams should choose this pipeline..."></textarea>
                    </div>

                    <div class="steps-head">
                        <h3>Pipeline Steps ({{ form.steps_json.length }})</h3>
                        <button type="button" class="btn-outline sm" @click="addStep">+ Add Step</button>
                    </div>

                    <div class="step-builder-list">
                        <div v-for="(step, idx) in form.steps_json" :key="idx" class="step-builder-row">
                            <div class="step-builder-top">
                                <span class="step-num">{{ idx + 1 }}</span>
                                <input v-model="step.title" required class="ctrl" placeholder="Step title">
                                <button type="button" class="btn-outline xs" :disabled="idx === 0" @click="moveStep(idx, -1)">↑</button>
                                <button type="button" class="btn-outline xs" :disabled="idx === form.steps_json.length - 1" @click="moveStep(idx, 1)">↓</button>
                                <button type="button" class="btn-danger xs" :disabled="form.steps_json.length <= 1" @click="removeStep(idx)">✕</button>
                            </div>
                            <div class="step-builder-meta">
                                <select v-model="step.step_type" class="ctrl sm">
                                    <option v-for="t in stepTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                </select>
                                <select v-model="step.owner_type" class="ctrl sm">
                                    <option v-for="o in ownerTypes" :key="o.value" :value="o.value">{{ o.label }}</option>
                                </select>
                                <label class="check-inline">
                                    <input v-model="step.requires_approval" type="checkbox">
                                    Approval Gate
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="drawer-foot">
                        <label class="check-inline">
                            <input v-model="form.is_active" type="checkbox">
                            Activate immediately
                        </label>
                        <button type="submit" class="btn-primary" :disabled="busy">
                            {{ busy ? 'Saving...' : (editingId ? 'Save Workflow Changes' : 'Create Workflow') }}
                        </button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.wf-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 22px; font-variant-numeric: tabular-nums; }
.toolbar { display: flex; gap: 10px; flex-wrap: wrap; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; color: #0f172a; font-family: inherit; }
.ctrl.search { flex: 1; min-width: 240px; }
.ctrl.sm { padding: 5px 8px; font-size: 12px; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }
.btn-outline.xs, .btn-danger.xs { padding: 4px 7px; font-size: 11px; border-radius: 5px; cursor: pointer; }
.btn-danger.xs { background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; }

.wf-grid { display: flex; flex-direction: column; gap: 12px; }
.wf-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px 18px; display: flex; flex-direction: column; gap: 14px; }
.wf-card-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; }
.wf-card h3 { margin: 6px 0 2px; font-size: 15.5px; font-weight: 700; }
.wf-desc { margin: 0; font-size: 12.5px; color: #475569; max-width: 72ch; }
.wf-badges { display: flex; align-items: center; gap: 8px; }
.wf-actions { display: flex; gap: 8px; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.amber { background: #fef3c7; color: #92400e; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }

.step-track { display: flex; gap: 10px; overflow-x: auto; padding-bottom: 4px; }
.step-node { display: flex; align-items: center; gap: 9px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; min-width: 185px; }
.step-num { width: 22px; height: 22px; border-radius: 999px; background: #059669; color: #ffffff; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.step-info { display: flex; flex-direction: column; font-size: 12px; }
.step-info strong { color: #0f172a; }

.pager { display: flex; justify-content: space-between; align-items: center; padding: 10px 4px; }
.pager-btns { display: flex; align-items: center; gap: 10px; }
.empty { padding: 32px; text-align: center; color: #64748b; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; font-size: 13px; }

.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(640px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; box-shadow: -8px 0 28px rgba(15, 23, 42, 0.16); }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.field-grid { display: grid; grid-template-columns: 1fr 180px; gap: 12px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.steps-head { display: flex; justify-content: space-between; align-items: center; margin-top: 4px; }
.steps-head h3 { margin: 0; font-size: 14px; }
.step-builder-list { display: flex; flex-direction: column; gap: 10px; }
.step-builder-row { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; background: #f8fafc; display: flex; flex-direction: column; gap: 8px; }
.step-builder-top { display: flex; align-items: center; gap: 6px; }
.step-builder-top .ctrl { flex: 1; }
.step-builder-meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding-left: 28px; }
.check-inline { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; color: #334155; }
.drawer-foot { display: flex; justify-content: space-between; align-items: center; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
