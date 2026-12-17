<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

// View Mode: 'table' (Level 1) | 'canvas' (Level 2 + Level 3 Inspector)
const viewMode = ref('table');

// Level 1: Pipeline Monitor Table state
const loading = ref(true);
const busy = ref(false);
const workflows = ref([]);
const availablePlugins = ref([]);
const actorCanManagePlugins = ref(false);
const meta = ref({ current_page: 1, last_page: 1, per_page: 12, total: 0, from: 0, to: 0 });
const summary = ref({ total: 0, active: 0, draft: 0, by_category: [] });

// Filters
const search = ref('');
const category = ref('all');
const status = ref('all');
const perPage = ref(12);
let searchTimer = null;

// Level 2: Visual Node Graph Canvas state
const stageRef = ref(null);
const canvasLoading = ref(false);
const graphData = ref(null);
const selectedWorkflowId = ref(null);
const selectedNodeKey = ref('discovery');
const inspectorTab = ref('candidates'); // 'candidates' | 'plugins' | 'logs'
const zoom = ref(0.72);
const pan = ref({ x: 18, y: 16 });
const isPanning = ref(false);
const panStart = ref({ x: 0, y: 0 });
const draggingNode = ref(null); // { key, startX, startY, origX, origY }
const nodePositions = ref({}); // custom user-dragged positions { [key]: { x, y } }
const transitionNote = ref('');
const expandedHistoryId = ref(null);

// Interview Round Type & In-House Interviewer Panel state for Workflow Canvas
const INTERVIEW_ROUNDS = [
    { key: 'ai_round', label: 'AI-Round', color: 'violet' },
    { key: 'f2f_round', label: 'F2F-Round', color: 'amber' },
    { key: 'virtual_round', label: 'Virtual Round', color: 'blue' },
    { key: 'managerial_round', label: 'Managerial-Round', color: 'teal' },
    { key: 'hr_round', label: 'HR-Round', color: 'emerald' },
    { key: 'technical_round', label: 'Technical-Round', color: 'slate' },
];
const roundLabelOf = (key) => INTERVIEW_ROUNDS.find((r) => r.key === key)?.label || key || 'Technical-Round';
const roundColorOf = (key) => INTERVIEW_ROUNDS.find((r) => r.key === key)?.color || 'slate';

const WORKFLOW_STAGES = [
    { key: 'discovery', label: 'Discovery' },
    { key: 'hr_approval', label: 'Approval' },
    { key: 'outreach_wait', label: 'Outreach' },
    { key: 'interview', label: 'Interview' },
    { key: 'offer', label: 'Offer' },
    { key: 'onboarding', label: 'Onboarding' },
];
const stageProgressIndex = (nodeKey) => {
    if (nodeKey === 'rejected') return 3;
    if (nodeKey === 'offer_hold') return 4;
    const idx = WORKFLOW_STAGES.findIndex((s) => s.key === nodeKey);
    return idx >= 0 ? idx : 0;
};

const activeInterviewCandId = ref(null);
const canvasInterviewForm = ref({
    round_type: 'technical_round',
    round_name: '',
    scheduled_at: '',
    meeting_link: 'https://meet.google.com/aprilo-hr',
    location: '',
    interviewer_ids: [],
});

const orgEmployees = computed(() => graphData.value?.organization_employees || []);

const openCanvasInterviewScheduler = (cand) => {
    if (activeInterviewCandId.value === cand.id) {
        activeInterviewCandId.value = null;
        return;
    }
    const tomorrow = new Date(Date.now() + 86400000);
    const defaultEmp = orgEmployees.value[0]?.id;
    const cur = cand.interview_meta_json?.current_round;
    activeInterviewCandId.value = cand.id;
    canvasInterviewForm.value = {
        round_type: cur?.round_type || 'technical_round',
        round_name: '',
        scheduled_at: `${tomorrow.toISOString().slice(0, 10)} 11:00:00`,
        meeting_link: cur?.meeting_link || 'https://meet.google.com/aprilo-hr',
        location: cur?.location || '',
        interviewer_ids: (cur?.interviewers || []).length > 0
            ? cur.interviewers.map((iv) => iv.id)
            : (defaultEmp ? [defaultEmp] : []),
    };
};

const toggleCanvasInterviewer = (empId) => {
    const idx = canvasInterviewForm.value.interviewer_ids.indexOf(empId);
    if (idx >= 0) {
        canvasInterviewForm.value.interviewer_ids.splice(idx, 1);
    } else {
        canvasInterviewForm.value.interviewer_ids.push(empId);
    }
};

const submitCanvasInterview = async (cand, action) => {
    if (!canvasInterviewForm.value.interviewer_ids.length) {
        emit('notify', { text: 'Select at least one in-house employee interviewer to attend this interview.', type: 'error' });
        return;
    }
    await executeCandidateTransition(cand, action, {
        round_type: canvasInterviewForm.value.round_type,
        round_name: canvasInterviewForm.value.round_name.trim() || undefined,
        scheduled_at: canvasInterviewForm.value.scheduled_at.trim() || undefined,
        meeting_link: canvasInterviewForm.value.round_type === 'f2f_round' ? undefined : (canvasInterviewForm.value.meeting_link.trim() || undefined),
        location: canvasInterviewForm.value.round_type === 'f2f_round' ? (canvasInterviewForm.value.location.trim() || 'HQ Office') : undefined,
        interviewer_ids: [...canvasInterviewForm.value.interviewer_ids],
    });
    activeInterviewCandId.value = null;
};

const nodeIconSvg = (key) => ({
    trigger: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
    discovery: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    hr_approval: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>',
    outreach_wait: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
    interview: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/></svg>',
    rejected: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
    offer: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="m9 15 2 2 4-4"/></svg>',
    offer_hold: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>',
    onboarding: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
}[key] || '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>');

// Plugin attachment working state
const attachedPluginKeys = ref([]);

// Create/Edit Workflow Drawer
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

// SuperAdmin / Admin Register Plugin Modal
const pluginModalOpen = ref(false);
const pluginForm = ref({
    display_name: '',
    plugin_key: '',
    category: 'sourcing',
    provider_type: 'job_portal',
    description: '',
    endpoint_url: '',
    is_global: true,
});

const stepTypes = [
    { value: 'ai_extract', label: 'AI Requirement Extraction' },
    { value: 'hr_approval', label: 'HR Approval & Shortlist Gate' },
    { value: 'source_connectors', label: 'Multi-Source Talent Discovery' },
    { value: 'ai_match', label: 'Explainable AI Matching' },
    { value: 'candidate_outreach', label: 'Outreach & Reply Wait' },
    { value: 'interview_round', label: 'Interview Evaluation' },
    { value: 'offer_approval', label: 'Offer Letter Gate' },
    { value: 'onboarding_kyc', label: 'Onboarding & eKYC Handoff' },
    { value: 'custom', label: 'Custom Node' },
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

// ---------------- LEVEL 1: PIPELINE TABLE ----------------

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
        availablePlugins.value = res.available_plugins || [];
        actorCanManagePlugins.value = Boolean(res.actor_can_manage_plugins);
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

// ---------------- LEVEL 2: INTERACTIVE VISUAL CANVAS ----------------

const openWorkflowCanvas = async (wf) => {
    selectedWorkflowId.value = wf.id;
    viewMode.value = 'canvas';
    selectedNodeKey.value = 'discovery';
    inspectorTab.value = 'candidates';
    await loadGraph(wf.id);
};

const loadGraph = async (workflowId, executionId = null) => {
    canvasLoading.value = true;
    try {
        const q = executionId ? `?execution_id=${encodeURIComponent(executionId)}` : '';
        const res = await apiFetch(`/workflows-studio/${workflowId}/graph${q}`);
        graphData.value = res.data;
        availablePlugins.value = res.data?.available_plugins || availablePlugins.value;
        attachedPluginKeys.value = [...(res.data?.workflow?.attached_plugins_json || ['internal_db', 'public_web_ai'])];
        setTimeout(() => fitToStage(), 30);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        canvasLoading.value = false;
    }
};

const backToTable = () => {
    viewMode.value = 'table';
    graphData.value = null;
    loadWorkflows(meta.value.current_page);
};

const runDiscoverySync = async (forceSync = false) => {
    if (!selectedWorkflowId.value) return;
    busy.value = true;
    try {
        const res = await apiFetch(`/workflows-studio/${selectedWorkflowId.value}/sync`, {
            method: 'POST',
            body: JSON.stringify({ force_sync: forceSync }),
        });
        graphData.value = res.data;
        emit('notify', { text: res.sync?.message || 'Discovery sync complete.', type: 'success' });
        if ((res.data?.candidates_by_node?.hr_approval || []).length > 0) {
            selectedNodeKey.value = 'hr_approval';
            inspectorTab.value = 'candidates';
        }
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const toggleAttachedPlugin = async (pluginKey) => {
    if (!selectedWorkflowId.value) return;
    const set = new Set(attachedPluginKeys.value);
    if (set.has(pluginKey)) {
        if (set.size <= 1) {
            emit('notify', { text: 'At least one discovery source plugin must stay attached.', type: 'error' });
            return;
        }
        set.delete(pluginKey);
    } else {
        set.add(pluginKey);
    }
    attachedPluginKeys.value = Array.from(set);
    busy.value = true;
    try {
        const res = await apiFetch(`/workflows-studio/${selectedWorkflowId.value}/plugins`, {
            method: 'PUT',
            body: JSON.stringify({ plugin_keys: attachedPluginKeys.value }),
        });
        graphData.value = res.data;
        emit('notify', { text: res.message || 'Plugins updated on Discovery node.', type: 'success' });
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const executeCandidateTransition = async (candidateState, action, extraPayload = {}) => {
    if (!selectedWorkflowId.value) return;
    busy.value = true;
    try {
        const res = await apiFetch(
            `/workflows-studio/${selectedWorkflowId.value}/candidates/${candidateState.id}/transition`,
            {
                method: 'POST',
                body: JSON.stringify({
                    action,
                    note: transitionNote.value.trim() || undefined,
                    ...extraPayload,
                }),
            }
        );
        graphData.value = res.data;
        transitionNote.value = '';
        const targetNode = res.candidate?.current_node_key;
        emit('notify', {
            text: `${candidateState.candidate_name} updated (${formatNodeStatus(res.candidate?.node_status)}).`,
            type: 'success',
        });
        if (targetNode && targetNode !== selectedNodeKey.value && (res.data?.candidates_by_node?.[selectedNodeKey.value] || []).length === 0) {
            selectedNodeKey.value = targetNode;
        }
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

// ---------------- SUPERADMIN PLUGIN REGISTRY ----------------

const openPluginModal = () => {
    pluginForm.value = {
        display_name: '',
        plugin_key: '',
        category: 'sourcing',
        provider_type: 'job_portal',
        description: '',
        endpoint_url: '',
        is_global: true,
    };
    pluginModalOpen.value = true;
};

const savePlugin = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/workflows-studio/plugins', {
            method: 'POST',
            body: JSON.stringify(pluginForm.value),
        });
        availablePlugins.value = res.available_plugins || availablePlugins.value;
        pluginModalOpen.value = false;
        emit('notify', { text: res.message || 'Plugin registered.', type: 'success' });
        if (viewMode.value === 'canvas' && selectedWorkflowId.value) {
            await loadGraph(selectedWorkflowId.value);
        }
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

// ---------------- CANVAS PAN / ZOOM / LIVE NODE DRAGGING / SVG BEZIER EDGES ----------------

const onNodeMouseDown = (e, node) => {
    if (e.target.closest('button') || e.target.closest('.wf-node-plugins')) return;
    selectedNodeKey.value = node.key;
    const pos = nodePositions.value[node.key] || { x: node.x, y: node.y };
    draggingNode.value = {
        key: node.key,
        startX: e.clientX,
        startY: e.clientY,
        origX: pos.x,
        origY: pos.y,
    };
};

const onCanvasMouseDown = (e) => {
    if (e.target.closest('.wf-node') || e.target.closest('button')) return;
    isPanning.value = true;
    panStart.value = { x: e.clientX - pan.value.x, y: e.clientY - pan.value.y };
};

const onCanvasMouseMove = (e) => {
    if (draggingNode.value) {
        const dx = (e.clientX - draggingNode.value.startX) / zoom.value;
        const dy = (e.clientY - draggingNode.value.startY) / zoom.value;
        nodePositions.value = {
            ...nodePositions.value,
            [draggingNode.value.key]: {
                x: Math.max(10, Math.round(draggingNode.value.origX + dx)),
                y: Math.max(10, Math.round(draggingNode.value.origY + dy)),
            },
        };
        return;
    }
    if (!isPanning.value) return;
    pan.value = { x: e.clientX - panStart.value.x, y: e.clientY - panStart.value.y };
};

const onCanvasMouseUp = () => {
    isPanning.value = false;
    draggingNode.value = null;
};

const onCanvasWheel = (e) => {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    adjustZoom(e.deltaY < 0 ? 0.08 : -0.08);
};

const adjustZoom = (delta) => {
    zoom.value = Math.min(1.25, Math.max(0.45, Number((zoom.value + delta).toFixed(2))));
};

const fitToStage = () => {
    const el = stageRef.value;
    if (!el) {
        zoom.value = 0.68;
        pan.value = { x: 14, y: 14 };
        return;
    }
    const w = el.clientWidth || 960;
    const h = el.clientHeight || 640;
    const scaleX = (w - 40) / 1545;
    const scaleY = (h - 70) / 730;
    const fitted = Math.min(0.95, Math.max(0.5, Number(Math.min(scaleX, scaleY).toFixed(2))));
    zoom.value = fitted;
    pan.value = {
        x: Math.max(12, Math.round((w - 1545 * fitted) / 2)),
        y: Math.max(12, Math.round((h - 710 * fitted) / 2)),
    };
};

const resetLayout = () => {
    nodePositions.value = {};
    fitToStage();
};

const positionedNodes = computed(() => {
    return (graphData.value?.nodes || []).map((n) => {
        const custom = nodePositions.value[n.key];
        return custom ? { ...n, x: custom.x, y: custom.y } : n;
    });
});

const nodesMap = computed(() => {
    const map = {};
    for (const n of positionedNodes.value) {
        map[n.key] = n;
    }
    return map;
});

const computedEdges = computed(() => {
    const edges = graphData.value?.edges || [];
    const map = nodesMap.value;
    return edges.map((edge) => {
        const from = map[edge.from];
        const to = map[edge.to];
        if (!from || !to) return null;

        const fromH = from.key === 'discovery' ? 168 : (['outreach_wait', 'offer'].includes(from.key) ? 132 : 114);
        const toH = to.key === 'discovery' ? 168 : (['outreach_wait', 'offer'].includes(to.key) ? 132 : 114);

        let x1, y1, x2, y2, path, labelX, labelY;

        if (edge.from === 'outreach_wait' && edge.to === 'interview') {
            x1 = from.x + from.width / 2;
            y1 = from.y + fromH;
            x2 = to.x + to.width / 2;
            y2 = to.y;
            const midY = (y1 + y2) / 2;
            path = `M ${x1} ${y1} C ${x1} ${midY + 26}, ${x2} ${midY - 26}, ${x2} ${y2}`;
            labelX = (x1 + x2) / 2;
            labelY = midY;
        } else if (edge.from === 'interview' && edge.to === 'rejected') {
            x1 = from.x;
            y1 = from.y + fromH * 0.62;
            x2 = to.x + to.width;
            y2 = to.y + toH * 0.45;
            const cx = (x1 + x2) / 2;
            path = `M ${x1} ${y1} C ${cx} ${y1}, ${cx} ${y2}, ${x2} ${y2}`;
            labelX = cx;
            labelY = (y1 + y2) / 2 - 14;
        } else if (edge.from === 'offer' && edge.to === 'offer_hold') {
            x1 = from.x + from.width / 2;
            y1 = from.y + fromH;
            x2 = to.x + to.width / 2;
            y2 = to.y;
            path = `M ${x1} ${y1} C ${x1} ${y1 + 36}, ${x2} ${y2 - 36}, ${x2} ${y2}`;
            labelX = x1;
            labelY = (y1 + y2) / 2;
        } else {
            x1 = from.x + from.width;
            y1 = from.y + fromH / 2;
            x2 = to.x;
            y2 = to.y + toH / 2;
            const dx = Math.max(48, Math.abs(x2 - x1) * 0.46);
            path = `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
            labelX = (x1 + x2) / 2;
            labelY = (y1 + y2) / 2 - 14;
        }

        const pillWidth = Math.max(66, Math.min(136, (edge.label || '').length * 6.5 + 22));

        return {
            ...edge,
            path,
            labelX,
            labelY,
            pillWidth,
        };
    }).filter(Boolean);
});

const selectedNode = computed(() => {
    return (graphData.value?.nodes || []).find((n) => n.key === selectedNodeKey.value) || null;
});

const selectedNodeCandidates = computed(() => {
    if (!graphData.value || !selectedNodeKey.value) return [];
    if (selectedNodeKey.value === 'discovery' || selectedNodeKey.value === 'trigger') {
        return graphData.value.all_candidates || [];
    }
    return graphData.value.candidates_by_node?.[selectedNodeKey.value] || [];
});

// ---------------- CREATE / EDIT WORKFLOW DRAWER ----------------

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
            { title: 'AI Talent Discovery (DB-First + Plugins)', step_type: 'source_connectors', owner_type: 'ai_agent', requires_approval: false },
            { title: 'HR Approval & Shortlist Gate', step_type: 'hr_approval', owner_type: 'hr_admin', requires_approval: true },
            { title: 'Outreach & Reply Wait', step_type: 'candidate_outreach', owner_type: 'candidate', requires_approval: false },
            { title: 'Interview Evaluation', step_type: 'interview_round', owner_type: 'hiring_manager', requires_approval: false },
            { title: 'Offer Letter Gate', step_type: 'offer_approval', owner_type: 'hr_admin', requires_approval: true },
            { title: 'Onboarding & eKYC Handoff', step_type: 'onboarding_kyc', owner_type: 'hr_admin', requires_approval: false },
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
    if (form.value.steps_json.length === 0) addStep();
    drawerOpen.value = true;
};

const addStep = () => {
    form.value.steps_json.push({
        title: 'New Pipeline Node',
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
            emit('notify', { text: 'Workflow updated (new version saved).', type: 'success' });
        } else {
            await apiFetch('/workflows-studio', {
                method: 'POST',
                body: JSON.stringify(form.value),
            });
            emit('notify', { text: 'New workflow pipeline created.', type: 'success' });
        }
        drawerOpen.value = false;
        await loadWorkflows(1);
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
        emit('notify', { text: `Workflow ${wf.is_active ? 'paused' : 'activated'}.`, type: 'success' });
        await loadWorkflows(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

// ---------------- HELPERS ----------------

const statusLabel = (s) => ({
    done: 'Done',
    running: 'Running',
    pending: 'Pending HR',
    waiting: 'Waiting Reply',
    stopped: 'Stopped / Hold',
    idle: 'Ready',
}[s] || s);

const formatNodeStatus = (s) => ({
    discovered: 'Discovered',
    pending_approval: 'Pending HR Approval',
    shortlisted: 'Shortlisted',
    enquiry_sent: 'Enquiry Sent',
    pending_reply: 'Pending Candidate Reply',
    no_reply_call: 'No Reply — Call Candidate',
    follow_up_sent: 'Follow-Up Mail Sent',
    replied: 'Candidate Replied',
    interview_scheduled: 'Interview Scheduled',
    interview_passed: 'Interview Passed',
    interview_rejected: 'Interview Rejected',
    offer_pending: 'Offer Letter Pending',
    offer_released: 'Offer Released',
    offer_hold: 'Offer On Hold',
    offer_accepted: 'Offer Accepted',
    onboarding_started: 'Onboarding Started',
}[s] || s);

const formatTime = (iso) => {
    if (!iso) return 'Not synced yet';
    try {
        return new Date(iso).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
    } catch {
        return iso;
    }
};

const pluginName = (key) => {
    const found = availablePlugins.value.find((p) => p.plugin_key === key);
    return found ? found.display_name : key;
};

onMounted(() => loadWorkflows(1));
</script>

<template>
    <div class="wfo-shell">
        <!-- ================================================================
             LEVEL 1: PIPELINE MONITOR TABLE VIEW
             ================================================================ -->
        <template v-if="viewMode === 'table'">
            <div class="wfo-topbar">
                <div>
                    <h1 class="wfo-title">Workflow Orchestrator</h1>
                    <p class="wfo-sub">
                        Monitor live execution state across pipelines. Click any workflow row to open its multi-level visual node graph, DB-first discovery cache, and SuperAdmin connector plugins.
                    </p>
                </div>
                <div class="wfo-actions">
                    <button v-if="actorCanManagePlugins" type="button" class="wfo-btn" @click="openPluginModal">
                        + Register Plugin
                    </button>
                    <button type="button" class="wfo-btn wfo-btn-primary" @click="openCreateDrawer">
                        + Create Workflow
                    </button>
                </div>
            </div>

            <!-- Compact Filter Toolbar -->
            <div class="wfo-toolbar">
                <input
                    v-model="search"
                    type="search"
                    class="wfo-input wfo-search"
                    placeholder="Search workflows by name, trigger, or description..."
                    @input="onSearchInput"
                />
                <select v-model="category" class="wfo-select" @change="loadWorkflows(1)">
                    <option value="all">All Categories</option>
                    <option value="recruitment">Recruitment</option>
                    <option value="onboarding">Onboarding</option>
                    <option value="approval">Approval</option>
                    <option value="offboarding">Offboarding</option>
                </select>
                <select v-model="status" class="wfo-select" @change="loadWorkflows(1)">
                    <option value="all">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="draft">Paused / Draft</option>
                </select>
                <div class="wfo-summary-inline">
                    <span><strong>{{ summary.active }}</strong> active</span>
                    <span><strong>{{ availablePlugins.length }}</strong> plugins</span>
                </div>
            </div>

            <div v-if="loading" class="wfo-state-box">Loading workflow pipelines...</div>
            <div v-else-if="workflows.length === 0" class="wfo-state-box">
                No workflows match your filters. Create your first automated hiring pipeline to begin.
            </div>

            <!-- Level 1 Execution Status Table -->
            <div v-else class="wfo-table-wrap">
                <table class="wfo-table">
                    <thead>
                        <tr>
                            <th>Workflow Pipeline</th>
                            <th>Status</th>
                            <th>Execution Breakdown (Done · Running · Pending · Stopped)</th>
                            <th>Attached Source Plugins</th>
                            <th>DB Cache</th>
                            <th class="wfo-th-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="wf in workflows"
                            :key="wf.id"
                            class="wfo-row"
                            @click="openWorkflowCanvas(wf)"
                        >
                            <td>
                                <div class="wfo-wf-name">{{ wf.name }}</div>
                                <div class="wfo-wf-meta">
                                    <span class="wfo-cat-tag">{{ wf.category || 'recruitment' }}</span>
                                    <span>v{{ wf.version }}</span>
                                    <span>{{ (wf.steps_json || []).length }} stages</span>
                                </div>
                            </td>
                            <td>
                                <span class="wfo-pill" :class="'wfo-pill-' + (wf.live_metrics?.live_state || 'idle')">
                                    <span class="wfo-dot"></span>
                                    {{ statusLabel(wf.live_metrics?.live_state || 'idle') }}
                                </span>
                                <div class="wfo-sub-small">
                                    {{ wf.is_active ? 'Pipeline Active' : 'Paused' }}
                                </div>
                            </td>
                            <td>
                                <div class="wfo-status-strip">
                                    <span class="wfo-chip wfo-chip-done" title="Completed / Onboarding">
                                        Done: <strong>{{ wf.live_metrics?.done_count || 0 }}</strong>
                                    </span>
                                    <span class="wfo-chip wfo-chip-running" title="In Interview or Offer">
                                        Running: <strong>{{ wf.live_metrics?.running_count || 0 }}</strong>
                                    </span>
                                    <span class="wfo-chip wfo-chip-pending" title="Waiting HR Approval or Candidate Reply">
                                        Pending: <strong>{{ wf.live_metrics?.pending_count || 0 }}</strong>
                                    </span>
                                    <span class="wfo-chip wfo-chip-stopped" title="Rejected or On Hold">
                                        Stopped: <strong>{{ wf.live_metrics?.stopped_count || 0 }}</strong>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="wfo-plugin-chips">
                                    <span
                                        v-for="pk in (wf.attached_plugins_json || []).slice(0, 3)"
                                        :key="pk"
                                        class="wfo-plugin-chip"
                                    >
                                        {{ pluginName(pk) }}
                                    </span>
                                    <span v-if="(wf.attached_plugins_json || []).length > 3" class="wfo-plugin-more">
                                        +{{ (wf.attached_plugins_json || []).length - 3 }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="wfo-cache-cell">
                                    <strong>{{ wf.cache_hit_count || 0 }} hits</strong>
                                    <span>{{ formatTime(wf.last_synced_at) }}</span>
                                </div>
                            </td>
                            <td class="wfo-td-right" @click.stop>
                                <div class="wfo-row-btns">
                                    <button type="button" class="wfo-btn wfo-btn-primary wfo-btn-sm" @click="openWorkflowCanvas(wf)">
                                        Open Canvas
                                    </button>
                                    <button type="button" class="wfo-btn wfo-btn-sm" @click="openEditDrawer(wf)">
                                        Edit
                                    </button>
                                    <button type="button" class="wfo-btn wfo-btn-sm" :disabled="busy" @click="toggleActive(wf)">
                                        {{ wf.is_active ? 'Pause' : 'Activate' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="meta.last_page > 1" class="wfo-pagination">
                <span>Showing {{ meta.from || 0 }}–{{ meta.to || 0 }} of {{ meta.total }}</span>
                <div class="wfo-row-btns">
                    <button type="button" class="wfo-btn wfo-btn-sm" :disabled="meta.current_page <= 1" @click="loadWorkflows(meta.current_page - 1)">Previous</button>
                    <button type="button" class="wfo-btn wfo-btn-sm" :disabled="meta.current_page >= meta.last_page" @click="loadWorkflows(meta.current_page + 1)">Next</button>
                </div>
            </div>
        </template>

        <!-- ================================================================
             LEVEL 2 & 3: MULTI-LEVEL VISUAL NODE GRAPH CANVAS + INSPECTOR
             ================================================================ -->
        <template v-else>
            <div class="wfo-canvas-header">
                <div class="wfo-canvas-left">
                    <button type="button" class="wfo-btn wfo-btn-sm" @click="backToTable">
                        ← Workflows Table
                    </button>
                    <div>
                        <div class="wfo-canvas-title-row">
                            <h2>{{ graphData?.workflow?.name || 'Loading workflow...' }}</h2>
                            <span class="wfo-cat-tag">v{{ graphData?.workflow?.version || 1 }}</span>
                            <span v-if="graphData?.active_run" class="wfo-pill wfo-pill-running">
                                <span class="wfo-dot"></span>
                                Run {{ graphData.active_run.status }}
                            </span>
                        </div>
                        <div class="wfo-canvas-metrics" v-if="graphData?.summary">
                            <span>Pool in DB: <strong>{{ graphData.summary.db_cached_pool }}</strong></span>
                            <span>In Pipeline: <strong>{{ graphData.summary.total_candidates }}</strong></span>
                            <span class="txt-done">Done: <strong>{{ graphData.summary.done }}</strong></span>
                            <span class="txt-pending">Pending: <strong>{{ graphData.summary.pending }}</strong></span>
                            <span class="txt-stopped">Stopped/Hold: <strong>{{ graphData.summary.stopped }}</strong></span>
                        </div>
                    </div>
                </div>
                <div class="wfo-canvas-controls">
                    <button
                        type="button"
                        class="wfo-btn wfo-btn-sm"
                        :disabled="busy"
                        title="Reuse existing candidates in your organization DB without searching external web sources"
                        @click="runDiscoverySync(false)"
                    >
                        Load DB Cache
                    </button>
                    <button
                        type="button"
                        class="wfo-btn wfo-btn-primary wfo-btn-sm"
                        :disabled="busy"
                        title="Force re-sync across attached web & SuperAdmin connector plugins"
                        @click="runDiscoverySync(true)"
                    >
                        {{ busy ? 'Syncing...' : 'Force Re-Sync Web' }}
                    </button>
                    <div class="wfo-zoom-group">
                        <button type="button" @click="adjustZoom(-0.1)">−</button>
                        <span>{{ Math.round(zoom * 100) }}%</span>
                        <button type="button" @click="adjustZoom(0.1)">+</button>
                        <button type="button" @click="fitToStage">Fit</button>
                        <button type="button" title="Reset node positions" @click="resetLayout">Reset</button>
                    </div>
                </div>
            </div>

            <div v-if="canvasLoading && !graphData" class="wfo-state-box">
                Building interactive workflow node graph...
            </div>

            <div v-else-if="graphData" class="wfo-workspace">
                <!-- LEVEL 2: INTERACTIVE BLUEPRINT NODE CANVAS -->
                <div
                    ref="stageRef"
                    class="wfo-stage"
                    :class="{ 'is-panning': isPanning }"
                    @mousedown="onCanvasMouseDown"
                    @mousemove="onCanvasMouseMove"
                    @mouseup="onCanvasMouseUp"
                    @mouseleave="onCanvasMouseUp"
                    @wheel="onCanvasWheel"
                >
                    <div
                        class="wfo-viewport"
                        :style="{
                            transform: `translate(${pan.x}px, ${pan.y}px) scale(${zoom})`,
                        }"
                    >
                        <!-- SVG Bezier Connector Layer -->
                        <svg class="wfo-svg-layer" width="1600" height="760" viewBox="0 0 1600 760">
                            <defs>
                                <marker id="arrow-default" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                    <path d="M 0 1 L 10 5 L 0 9 z" fill="#94a3b8" />
                                </marker>
                                <marker id="arrow-success" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                    <path d="M 0 1 L 10 5 L 0 9 z" fill="#16A765" />
                                </marker>
                                <marker id="arrow-danger" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                    <path d="M 0 1 L 10 5 L 0 9 z" fill="#DC5B5B" />
                                </marker>
                                <marker id="arrow-warning" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                    <path d="M 0 1 L 10 5 L 0 9 z" fill="#F39A36" />
                                </marker>
                            </defs>

                            <g v-for="edge in computedEdges" :key="edge.id">
                                <!-- Base smooth Bezier path -->
                                <path
                                    :d="edge.path"
                                    fill="none"
                                    :class="[
                                        'wfo-edge',
                                        'wfo-edge-' + edge.variant,
                                        { 'wfo-edge-active': edge.active },
                                    ]"
                                    :marker-end="`url(#arrow-${edge.active ? (edge.variant === 'default' ? 'success' : edge.variant) : 'default'})`"
                                />
                                <!-- Animated flow overlay on active edges -->
                                <path
                                    v-if="edge.active"
                                    :d="edge.path"
                                    fill="none"
                                    :class="['wfo-edge-flow', 'wfo-flow-' + edge.variant]"
                                />
                                <!-- Dynamic-Width Branch / Edge Label Pill (Zero Clipping) -->
                                <g :transform="`translate(${edge.labelX}, ${edge.labelY})`">
                                    <rect
                                        :x="-edge.pillWidth / 2"
                                        y="-11"
                                        :width="edge.pillWidth"
                                        height="22"
                                        rx="11"
                                        :class="['wfo-edge-pill', 'wfo-epill-' + edge.variant]"
                                    />
                                    <text
                                        x="0"
                                        y="3.5"
                                        text-anchor="middle"
                                        class="wfo-edge-text"
                                    >
                                        {{ edge.label }}
                                    </text>
                                </g>
                            </g>
                        </svg>

                        <!-- Interactive Draggable DOM Node Cards -->
                        <div
                            v-for="node in positionedNodes"
                            :key="node.key"
                            class="wf-node"
                            :class="[
                                'wf-node-status-' + node.status,
                                'wf-node-type-' + node.type,
                                { 'wf-node-selected': selectedNodeKey === node.key, 'wf-node-dragging': draggingNode?.key === node.key },
                            ]"
                            :style="{
                                left: node.x + 'px',
                                top: node.y + 'px',
                                width: node.width + 'px',
                            }"
                            @mousedown.stop="onNodeMouseDown($event, node)"
                            @click="selectedNodeKey = node.key"
                        >
                            <!-- Connection Ports -->
                            <span v-if="node.key !== 'trigger'" class="wf-port wf-port-in"></span>
                            <span v-if="!['onboarding', 'rejected', 'offer_hold'].includes(node.key)" class="wf-port wf-port-out"></span>

                            <div class="wf-node-top">
                                <div style="display: inline-flex; align-items: center; gap: 6px;">
                                    <span class="wf-node-icon" :class="'wf-ni-' + node.status" v-html="nodeIconSvg(node.key)"></span>
                                    <span class="wf-node-badge" :class="'wf-nb-' + node.status">
                                        <span class="wfo-dot"></span>
                                        {{ statusLabel(node.status) }}
                                    </span>
                                </div>
                                <span class="wf-node-count" :class="{ 'has-items': node.count > 0 }">
                                    {{ node.count }}
                                </span>
                            </div>

                            <div class="wf-node-title">{{ node.title }}</div>
                            <div class="wf-node-sub">{{ node.subtitle }}</div>

                            <!-- Special Node 2 Inline Block: DB-First Cache + SuperAdmin Source Plugins -->
                            <div v-if="node.key === 'discovery'" class="wf-node-plugins" @click.stop="selectedNodeKey = 'discovery'; inspectorTab = 'plugins'">
                                <div class="wf-cache-row">
                                    <span class="wf-cache-pill">DB Cached: {{ node.meta?.db_cached_candidates || 0 }}</span>
                                    <span class="wf-cache-hits">{{ node.meta?.cache_hit_count || 0 }} hits</span>
                                </div>
                                <div class="wf-plugin-list">
                                    <span
                                        v-for="pl in (node.meta?.attached_plugins || []).slice(0, 3)"
                                        :key="pl.plugin_key"
                                        class="wf-mini-plugin"
                                    >
                                        {{ pl.display_name }}
                                    </span>
                                    <span class="wf-mini-add">+ Plugins</span>
                                </div>
                            </div>

                            <!-- Special Node 4 Inline Block: Outreach Wait Sub-Statuses -->
                            <div v-if="node.key === 'outreach_wait'" class="wf-sub-stats">
                                <span>Reply: <strong>{{ node.meta?.pending_reply || 0 }}</strong></span>
                                <span>Call: <strong>{{ node.meta?.no_reply_call || 0 }}</strong></span>
                                <span>Follow-up: <strong>{{ node.meta?.follow_up_sent || 0 }}</strong></span>
                            </div>

                            <!-- Special Node 5 Inline Block: Live Interview Round Types & In-House Panel Count -->
                            <div v-if="node.key === 'interview'" class="wf-interview-summary">
                                <div class="wf-iv-chips">
                                    <span
                                        v-for="(cnt, rtKey) in (node.meta?.by_round_type || {})"
                                        :key="rtKey"
                                        :class="['wf-rt-chip', 'rt-' + roundColorOf(rtKey)]"
                                    >
                                        {{ roundLabelOf(rtKey) }}: {{ cnt }}
                                    </span>
                                    <span
                                        v-if="Object.keys(node.meta?.by_round_type || {}).length === 0"
                                        class="wf-rt-chip rt-slate"
                                    >
                                        AI · F2F · Virtual · Tech · Mgr · HR
                                    </span>
                                </div>
                                <div class="wf-iv-panel-meta">
                                    In-house interviewers assigned: <strong>{{ node.meta?.assigned_interviewers_count || 0 }}</strong>
                                </div>
                            </div>

                            <!-- Special Node 6 Inline Block: Offer Sub-Statuses -->
                            <div v-if="node.key === 'offer'" class="wf-sub-stats">
                                <span>Pending: <strong>{{ node.meta?.offer_pending || 0 }}</strong></span>
                                <span>Released: <strong>{{ node.meta?.offer_released || 0 }}</strong></span>
                            </div>
                        </div>
                    </div>

                    <!-- Canvas Legend -->
                    <div class="wfo-legend">
                        <span><i class="lg-dot lg-done"></i> Done</span>
                        <span><i class="lg-dot lg-running"></i> Running</span>
                        <span><i class="lg-dot lg-pending"></i> Pending / Waiting</span>
                        <span><i class="lg-dot lg-stopped"></i> Stopped / Hold</span>
                        <span class="wfo-legend-tip">Drag canvas to pan · Click any node to inspect &amp; move candidates</span>
                    </div>
                </div>

                <!-- LEVEL 3: NODE INSPECTOR & CANDIDATE RUNNER DRAWER -->
                <aside class="wfo-inspector" v-if="selectedNode">
                    <div class="wfo-insp-head">
                        <div>
                            <span class="wf-node-badge" :class="'wf-nb-' + selectedNode.status">
                                <span class="wfo-dot"></span>
                                {{ statusLabel(selectedNode.status) }}
                            </span>
                            <h3>{{ selectedNode.title }}</h3>
                            <p>{{ selectedNode.subtitle }}</p>
                        </div>
                    </div>

                    <!-- Inspector Sub-Tabs -->
                    <div class="wfo-insp-tabs">
                        <button type="button" :class="{ active: inspectorTab === 'candidates' }" @click="inspectorTab = 'candidates'">
                            Candidates ({{ selectedNodeCandidates.length }})
                        </button>
                        <button type="button" :class="{ active: inspectorTab === 'plugins' }" @click="inspectorTab = 'plugins'">
                            Plugins ({{ attachedPluginKeys.length }})
                        </button>
                        <button type="button" :class="{ active: inspectorTab === 'logs' }" @click="inspectorTab = 'logs'">
                            Logs ({{ (graphData.steps_log || []).length }})
                        </button>
                    </div>

                    <!-- TAB 1: CANDIDATES AT THIS NODE + ONE-CLICK TRANSITIONS -->
                    <div v-if="inspectorTab === 'candidates'" class="wfo-insp-body">
                        <!-- Discovery Node Quick Sync Box -->
                        <div v-if="selectedNode.key === 'discovery' || selectedNode.key === 'trigger'" class="wfo-cache-box">
                            <div class="wfo-cache-box-head">
                                <strong>DB-First Smart Cache</strong>
                                <span>{{ graphData.workflow.cache_hit_count || 0 }} cache hits</span>
                            </div>
                            <p>
                                Candidates already stored in your DB are reused automatically without repeating external web searches. Use <strong>Force Re-Sync</strong> only when you want fresh records.
                            </p>
                            <div class="wfo-row-btns">
                                <button type="button" class="wfo-btn wfo-btn-sm" :disabled="busy" @click="runDiscoverySync(false)">
                                    Load from DB
                                </button>
                                <button type="button" class="wfo-btn wfo-btn-primary wfo-btn-sm" :disabled="busy" @click="runDiscoverySync(true)">
                                    Force Re-Sync
                                </button>
                            </div>
                        </div>

                        <!-- Optional note for next action -->
                        <div v-if="selectedNodeCandidates.length > 0 && !['trigger', 'discovery', 'onboarding'].includes(selectedNode.key)" class="wfo-note-wrap">
                            <input
                                v-model="transitionNote"
                                type="text"
                                class="wfo-input"
                                placeholder="Optional HR note for the next status transition..."
                            />
                        </div>

                        <div v-if="selectedNodeCandidates.length === 0" class="wfo-empty-insp">
                            <p>No candidates are currently at <strong>{{ selectedNode.title }}</strong>.</p>
                            <button
                                v-if="selectedNode.key === 'hr_approval' || selectedNode.key === 'discovery'"
                                type="button"
                                class="wfo-btn wfo-btn-primary wfo-btn-sm"
                                :disabled="busy"
                                @click="runDiscoverySync(false)"
                            >
                                Load Candidates from DB
                            </button>
                        </div>

                        <div v-else class="wfo-cand-list">
                            <div v-for="cand in selectedNodeCandidates" :key="cand.id" class="wfo-cand-card">
                                <div class="wfo-cand-top">
                                    <div>
                                        <div class="wfo-cand-name">{{ cand.candidate_name }}</div>
                                        <div class="wfo-cand-sub">
                                            {{ cand.current_role_title || 'Candidate' }}
                                            <span v-if="cand.experience_years"> · {{ cand.experience_years }} yrs</span>
                                            <span v-if="cand.location"> · {{ cand.location }}</span>
                                        </div>
                                    </div>
                                    <span class="wfo-score">{{ cand.match_score }}%</span>
                                </div>

                                <div class="wfo-cand-badges">
                                    <span class="wfo-st-pill">{{ formatNodeStatus(cand.node_status) }}</span>
                                    <span class="wfo-src-pill">{{ pluginName(cand.source_plugin_key) }}</span>
                                    <span v-if="cand.follow_up_count > 0" class="wfo-src-pill">
                                        Follow-ups: {{ cand.follow_up_count }}
                                    </span>
                                </div>

                                <div class="wfo-cand-contact" v-if="cand.candidate_email || cand.candidate_phone">
                                    <span v-if="cand.candidate_email">{{ cand.candidate_email }}</span>
                                    <span v-if="cand.candidate_phone">{{ cand.candidate_phone }}</span>
                                </div>

                                <!-- Live Workflow Progress Bar (visible to anyone inspecting canvas) -->
                                <div class="wfo-progress-strip" title="Candidate workflow progress">
                                    <div
                                        v-for="(st, sIdx) in WORKFLOW_STAGES"
                                        :key="st.key"
                                        class="wfo-prog-step"
                                        :class="{
                                            done: sIdx < stageProgressIndex(cand.current_node_key),
                                            current: sIdx === stageProgressIndex(cand.current_node_key),
                                            rejected: cand.current_node_key === 'rejected' && sIdx === 3,
                                        }"
                                    >
                                        <span class="wfo-prog-bar"></span>
                                        <span class="wfo-prog-lbl">{{ st.label }}</span>
                                    </div>
                                </div>

                                <!-- Active Interview Round & In-House Panel Summary -->
                                <div v-if="cand.interview_meta_json?.current_round" class="wfo-iv-card-info">
                                    <div class="wfo-iv-top">
                                        <span :class="['wf-rt-chip', 'rt-' + roundColorOf(cand.interview_meta_json.current_round.round_type)]">
                                            {{ cand.interview_meta_json.current_round.round_type_label || roundLabelOf(cand.interview_meta_json.current_round.round_type) }}
                                        </span>
                                        <strong class="wfo-iv-rname">{{ cand.interview_meta_json.current_round.round_name }}</strong>
                                    </div>
                                    <div v-if="cand.interview_meta_json.current_round.scheduled_at" class="wfo-iv-time">
                                        Scheduled: {{ cand.interview_meta_json.current_round.scheduled_at }}
                                        <span v-if="(cand.interview_meta_json.rounds || []).length > 1"> · {{ cand.interview_meta_json.rounds.length }} rounds</span>
                                    </div>
                                    <div v-if="(cand.interview_meta_json.current_round.interviewers || []).length > 0" class="wfo-iv-panel-row">
                                        <span class="wfo-iv-plbl">Interviewers:</span>
                                        <span
                                            v-for="iv in cand.interview_meta_json.current_round.interviewers"
                                            :key="iv.id"
                                            class="wfo-iv-emp-pill"
                                        >
                                            {{ iv.name }}<em v-if="iv.role === 'lead'"> (Lead)</em>
                                        </span>
                                    </div>
                                </div>

                                <!-- Context-Aware Node Action Buttons -->
                                <div class="wfo-cand-actions">
                                    <!-- Node 3: HR Approval & Shortlist -->
                                    <template v-if="cand.current_node_key === 'hr_approval'">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'shortlist_and_email')"
                                        >
                                            Shortlist &amp; Send Enquiry Mail
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-danger wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'interview_reject')"
                                        >
                                            Reject
                                        </button>
                                    </template>

                                    <!-- Node 4: Outreach & Reply Wait -->
                                    <template v-else-if="cand.current_node_key === 'outreach_wait'">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="openCanvasInterviewScheduler(cand)"
                                        >
                                            {{ activeInterviewCandId === cand.id ? 'Close Round Setup' : 'Replied → Schedule Interview Round' }}
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-amber wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'mark_no_reply_call')"
                                        >
                                            No Reply → Phone Call
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'send_follow_up')"
                                        >
                                            Send Follow-Up Mail
                                        </button>
                                    </template>

                                    <!-- Node 5: Interview Evaluation -->
                                    <template v-else-if="cand.current_node_key === 'interview'">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-xs"
                                            :disabled="busy"
                                            @click="openCanvasInterviewScheduler(cand)"
                                        >
                                            {{ activeInterviewCandId === cand.id ? 'Close Round Setup' : '+ Schedule / Next Round' }}
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'interview_pass')"
                                        >
                                            Interview Success → Offer
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-danger wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'interview_reject')"
                                        >
                                            Reject
                                        </button>
                                    </template>

                                    <!-- Node 6: Offer Letter Gate -->
                                    <template v-else-if="cand.current_node_key === 'offer'">
                                        <button
                                            v-if="cand.node_status === 'offer_pending'"
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'offer_release')"
                                        >
                                            Release Offer Letter
                                        </button>
                                        <button
                                            v-if="cand.node_status === 'offer_released'"
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'offer_accept')"
                                        >
                                            Accepted → Start Onboarding
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-amber wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'offer_hold')"
                                        >
                                            Hold Offer
                                        </button>
                                    </template>

                                    <!-- Terminal Hold / Rejected Recovery -->
                                    <template v-else-if="cand.current_node_key === 'offer_hold'">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'resume_offer')"
                                        >
                                            Resume Offer Pending
                                        </button>
                                    </template>
                                    <template v-else-if="cand.current_node_key === 'rejected'">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-xs"
                                            :disabled="busy"
                                            @click="executeCandidateTransition(cand, 'reopen_to_approval')"
                                        >
                                            Reopen to Shortlist
                                        </button>
                                    </template>
                                </div>

                                <!-- Inline Canvas Interview Round & In-House Interviewers Picker -->
                                <div
                                    v-if="activeInterviewCandId === cand.id && ['outreach_wait', 'interview'].includes(cand.current_node_key)"
                                    class="wfo-iv-scheduler"
                                >
                                    <div class="wfo-iv-sched-title">Select Interview Round &amp; In-House Interviewers</div>
                                    <div class="wfo-rt-grid">
                                        <button
                                            v-for="rt in INTERVIEW_ROUNDS"
                                            :key="rt.key"
                                            type="button"
                                            class="wfo-rt-opt"
                                            :class="{ active: canvasInterviewForm.round_type === rt.key }"
                                            @click="canvasInterviewForm.round_type = rt.key"
                                        >
                                            {{ rt.label }}
                                        </button>
                                    </div>
                                    <input
                                        v-model="canvasInterviewForm.round_name"
                                        type="text"
                                        class="wfo-input wfo-input-sm"
                                        :placeholder="`Round Name (default: ${roundLabelOf(canvasInterviewForm.round_type)})`"
                                    />
                                    <input
                                        v-model="canvasInterviewForm.scheduled_at"
                                        type="text"
                                        class="wfo-input wfo-input-sm"
                                        placeholder="YYYY-MM-DD HH:MM:SS"
                                    />
                                    <input
                                        v-if="canvasInterviewForm.round_type === 'f2f_round'"
                                        v-model="canvasInterviewForm.location"
                                        type="text"
                                        class="wfo-input wfo-input-sm"
                                        placeholder="Office / F2F Location"
                                    />
                                    <input
                                        v-else
                                        v-model="canvasInterviewForm.meeting_link"
                                        type="text"
                                        class="wfo-input wfo-input-sm"
                                        placeholder="Meeting / AI Interview Link"
                                    />

                                    <div class="wfo-iv-emp-box">
                                        <div class="wfo-iv-emp-head">
                                            In-House Employee Interviewers ({{ canvasInterviewForm.interviewer_ids.length }})
                                        </div>
                                        <div class="wfo-iv-emp-list">
                                            <label
                                                v-for="emp in orgEmployees"
                                                :key="emp.id"
                                                class="wfo-iv-emp-opt"
                                                :class="{ checked: canvasInterviewForm.interviewer_ids.includes(emp.id) }"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :checked="canvasInterviewForm.interviewer_ids.includes(emp.id)"
                                                    @change="toggleCanvasInterviewer(emp.id)"
                                                />
                                                <span>
                                                    <strong>{{ emp.name }}</strong>
                                                    <small> · {{ emp.designation }}</small>
                                                </span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="wfo-row-btns">
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-primary wfo-btn-xs"
                                            :disabled="busy || canvasInterviewForm.interviewer_ids.length === 0"
                                            @click="submitCanvasInterview(cand, cand.current_node_key === 'outreach_wait' ? 'move_to_interview' : 'schedule_interview_round')"
                                        >
                                            Confirm {{ roundLabelOf(canvasInterviewForm.round_type) }}
                                        </button>
                                        <button
                                            type="button"
                                            class="wfo-btn wfo-btn-xs"
                                            @click="activeInterviewCandId = null"
                                        >
                                            Cancel
                                        </button>
                                    </div>
                                </div>

                                <!-- Expandable Transition Audit History -->
                                <button
                                    type="button"
                                    class="wfo-history-toggle"
                                    @click="expandedHistoryId = expandedHistoryId === cand.id ? null : cand.id"
                                >
                                    {{ expandedHistoryId === cand.id ? 'Hide' : 'View' }} trail ({{ (cand.history_json || []).length }})
                                </button>
                                <div v-if="expandedHistoryId === cand.id" class="wfo-history-list">
                                    <div v-for="(h, idx) in (cand.history_json || []).slice().reverse()" :key="idx" class="wfo-history-item">
                                        <div class="wfo-h-top">
                                            <strong>{{ formatNodeStatus(h.status) }}</strong>
                                            <span>{{ formatTime(h.at) }}</span>
                                        </div>
                                        <div class="wfo-h-note">{{ h.note }} — {{ h.actor_name }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: SUPERADMIN SOURCE PLUGINS ATTACHED TO THIS WORKFLOW -->
                    <div v-else-if="inspectorTab === 'plugins'" class="wfo-insp-body">
                        <div class="wfo-cache-box">
                            <div class="wfo-cache-box-head">
                                <strong>SuperAdmin Connector Plugins</strong>
                                <button v-if="actorCanManagePlugins" type="button" class="wfo-btn wfo-btn-xs" @click="openPluginModal">
                                    + New Plugin
                                </button>
                            </div>
                            <p>
                                Toggle any platform plugin registered by SuperAdmin (LinkedIn Profiles, Naukri.com, 9am_careers, etc.) to attach it to the Discovery node.
                            </p>
                        </div>

                        <div class="wfo-plugin-grid">
                            <label
                                v-for="pl in availablePlugins"
                                :key="pl.id"
                                class="wfo-plugin-toggle"
                                :class="{ attached: attachedPluginKeys.includes(pl.plugin_key) }"
                            >
                                <input
                                    type="checkbox"
                                    :checked="attachedPluginKeys.includes(pl.plugin_key)"
                                    :disabled="busy"
                                    @change="toggleAttachedPlugin(pl.plugin_key)"
                                />
                                <div>
                                    <div class="wfo-pt-name">
                                        {{ pl.display_name }}
                                        <span class="wfo-pt-type">{{ pl.provider_type.replace('_', ' ') }}</span>
                                    </div>
                                    <div class="wfo-pt-desc">{{ pl.description || 'Connector plugin' }}</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- TAB 3: EXECUTION STEP AUDIT LOGS -->
                    <div v-else class="wfo-insp-body">
                        <div v-if="(graphData.steps_log || []).length === 0" class="wfo-empty-insp">
                            No execution steps logged yet. Click <strong>Load DB Cache</strong> or <strong>Force Re-Sync Web</strong> to start.
                        </div>
                        <div v-else class="wfo-log-list">
                            <div v-for="step in graphData.steps_log" :key="step.id" class="wfo-log-item">
                                <div class="wfo-h-top">
                                    <strong>#{{ step.step_index }} · {{ step.action_type.replaceAll('_', ' ') }}</strong>
                                    <span>{{ formatTime(step.executed_at) }}</span>
                                </div>
                                <div class="wfo-h-note" v-if="step.output_json">
                                    <span v-if="step.output_json.candidate_name">{{ step.output_json.candidate_name }} → {{ step.output_json.to_node }}</span>
                                    <span v-else-if="step.output_json.cache_hit !== undefined">
                                        {{ step.output_json.cache_hit ? 'DB Cache Hit' : 'Force Sync' }} · Added {{ step.output_json.candidates_added }} · Total {{ step.output_json.total_in_run }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </template>

        <!-- ================================================================
             MODAL: REGISTER SUPERADMIN / ADMIN CONNECTOR PLUGIN
             ================================================================ -->
        <div v-if="pluginModalOpen" class="wfo-modal-backdrop" @click.self="pluginModalOpen = false">
            <div class="wfo-modal">
                <div class="wfo-modal-head">
                    <h3>Register Workflow Source Plugin</h3>
                    <button type="button" class="wfo-btn wfo-btn-sm" @click="pluginModalOpen = false">Close</button>
                </div>
                <form class="wfo-form" @submit.prevent="savePlugin">
                    <label>
                        Plugin Display Name *
                        <input v-model="pluginForm.display_name" required class="wfo-input" placeholder="e.g., 9am_careers, LinkedIn Profiles, Naukri.com" />
                    </label>
                    <div class="wfo-grid-2">
                        <label>
                            Category
                            <select v-model="pluginForm.category" class="wfo-select">
                                <option value="sourcing">Talent Sourcing</option>
                                <option value="enrichment">Profile Enrichment</option>
                                <option value="outreach">Outreach Channel</option>
                                <option value="assessment">Assessment</option>
                                <option value="custom">Custom</option>
                            </select>
                        </label>
                        <label>
                            Provider Type
                            <select v-model="pluginForm.provider_type" class="wfo-select">
                                <option value="job_portal">Job Portal</option>
                                <option value="public_web">Public Web AI</option>
                                <option value="api">Official API</option>
                                <option value="webhook">Webhook</option>
                                <option value="internal_db">Internal DB</option>
                            </select>
                        </label>
                    </div>
                    <label>
                        Endpoint URL (Optional)
                        <input v-model="pluginForm.endpoint_url" type="url" class="wfo-input" placeholder="https://api.9amcareers.com/v1/candidates" />
                    </label>
                    <label>
                        Description
                        <textarea v-model="pluginForm.description" rows="2" class="wfo-input" placeholder="What candidates or actions does this plugin provide?"></textarea>
                    </label>
                    <div class="wfo-modal-foot">
                        <button type="button" class="wfo-btn" @click="pluginModalOpen = false">Cancel</button>
                        <button type="submit" class="wfo-btn wfo-btn-primary" :disabled="busy">
                            {{ busy ? 'Saving...' : 'Register Plugin' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================================================================
             DRAWER: CREATE / EDIT WORKFLOW DEFINITION
             ================================================================ -->
        <div v-if="drawerOpen" class="wfo-drawer-backdrop" @click.self="drawerOpen = false">
            <div class="wfo-drawer">
                <div class="wfo-modal-head">
                    <h3>{{ editingId ? 'Edit Workflow Pipeline' : 'Create Workflow Pipeline' }}</h3>
                    <button type="button" class="wfo-btn wfo-btn-sm" @click="drawerOpen = false">Close</button>
                </div>
                <form class="wfo-form" @submit.prevent="saveWorkflow">
                    <label>
                        Workflow Name *
                        <input v-model="form.name" required class="wfo-input" placeholder="e.g., Senior Java & Cloud Hiring Pipeline" />
                    </label>
                    <div class="wfo-grid-2">
                        <label>
                            Category
                            <select v-model="form.category" class="wfo-select">
                                <option value="recruitment">Recruitment</option>
                                <option value="onboarding">Onboarding</option>
                                <option value="approval">Approval</option>
                                <option value="offboarding">Offboarding</option>
                            </select>
                        </label>
                        <label>
                            Trigger Event
                            <input v-model="form.trigger_event" class="wfo-input" placeholder="requirement_created" />
                        </label>
                    </div>
                    <label>
                        Description
                        <textarea v-model="form.description" rows="2" class="wfo-input"></textarea>
                    </label>

                    <div class="wfo-steps-head">
                        <strong>Pipeline Stages ({{ form.steps_json.length }})</strong>
                        <button type="button" class="wfo-btn wfo-btn-xs" @click="addStep">+ Add Stage</button>
                    </div>
                    <div class="wfo-steps-list">
                        <div v-for="(step, idx) in form.steps_json" :key="idx" class="wfo-step-row">
                            <span class="wfo-step-num">{{ idx + 1 }}</span>
                            <input v-model="step.title" required class="wfo-input" placeholder="Stage title" />
                            <select v-model="step.step_type" class="wfo-select">
                                <option v-for="t in stepTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                            </select>
                            <select v-model="step.owner_type" class="wfo-select">
                                <option v-for="o in ownerTypes" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                            <div class="wfo-row-btns">
                                <button type="button" class="wfo-btn wfo-btn-xs" :disabled="idx === 0" @click="moveStep(idx, -1)">↑</button>
                                <button type="button" class="wfo-btn wfo-btn-xs" :disabled="idx === form.steps_json.length - 1" @click="moveStep(idx, 1)">↓</button>
                                <button type="button" class="wfo-btn wfo-btn-danger wfo-btn-xs" :disabled="form.steps_json.length <= 1" @click="removeStep(idx)">×</button>
                            </div>
                        </div>
                    </div>

                    <div class="wfo-modal-foot">
                        <button type="button" class="wfo-btn" @click="drawerOpen = false">Cancel</button>
                        <button type="submit" class="wfo-btn wfo-btn-primary" :disabled="busy">
                            {{ busy ? 'Saving...' : 'Save Workflow' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<style scoped>
.wfo-shell { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.wfo-topbar { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.wfo-title { margin: 0; font-family: 'Outfit', sans-serif; font-size: 24px; font-weight: 700; letter-spacing: -0.02em; color: #0f172a; }
.wfo-sub { margin: 4px 0 0; font-size: 13px; color: #475569; max-width: 720px; }
.wfo-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.wfo-btn {
    padding: 8px 14px; border-radius: 9px; border: 1px solid #cbd5e1; background: #fff;
    color: #0f172a; font-size: 12.5px; font-weight: 600; cursor: pointer; transition: background 0.12s, border-color 0.12s;
}
.wfo-btn:hover:not(:disabled) { background: #f8fafc; border-color: #94a3b8; }
.wfo-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.wfo-btn-primary { background: #059669; border-color: #059669; color: #fff; }
.wfo-btn-primary:hover:not(:disabled) { background: #047857; border-color: #047857; }
.wfo-btn-danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.wfo-btn-danger:hover:not(:disabled) { background: #fee2e2; }
.wfo-btn-amber { background: #fffbeb; border-color: #fde68a; color: #b45309; }
.wfo-btn-amber:hover:not(:disabled) { background: #fef3c7; }
.wfo-btn-sm { padding: 6px 11px; font-size: 12px; }
.wfo-btn-xs { padding: 5px 9px; font-size: 11.5px; border-radius: 7px; }

.wfo-toolbar {
    display: flex; gap: 10px; align-items: center; flex-wrap: wrap;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px 12px;
}
.wfo-input, .wfo-select {
    padding: 8px 11px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; background: #fff; color: #0f172a;
}
.wfo-search { flex: 1; min-width: 220px; }
.wfo-summary-inline { margin-left: auto; display: flex; gap: 14px; font-size: 12.5px; color: #475569; font-variant-numeric: tabular-nums; }
.wfo-state-box { background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 36px; text-align: center; color: #475569; font-size: 13.5px; }

/* Level 1 Table */
.wfo-table-wrap { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow-x: auto; }
.wfo-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.wfo-table th {
    text-align: left; padding: 11px 14px; font-size: 11.5px; font-weight: 700; color: #475569;
    background: #f8fafc; border-bottom: 1px solid #e2e8f0; white-space: nowrap;
}
.wfo-th-right, .wfo-td-right { text-align: right; }
.wfo-row { border-bottom: 1px solid #f1f5f9; cursor: pointer; transition: background 0.12s; }
.wfo-row:hover { background: #f8fafc; }
.wfo-table td { padding: 12px 14px; vertical-align: middle; }
.wfo-wf-name { font-family: 'Outfit', sans-serif; font-size: 14.5px; font-weight: 700; color: #0f172a; }
.wfo-wf-meta { display: flex; gap: 8px; align-items: center; margin-top: 3px; font-size: 11.5px; color: #64748b; }
.wfo-cat-tag { padding: 2px 7px; border-radius: 6px; background: #f1f5f9; color: #334155; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.wfo-sub-small { font-size: 11px; color: #64748b; margin-top: 3px; }

.wfo-pill {
    display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border-radius: 999px;
    font-size: 11.5px; font-weight: 700; white-space: nowrap;
}
.wfo-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.wfo-pill-done { background: #ecfdf5; color: #047857; }
.wfo-pill-running { background: #eff6ff; color: #1d4ed8; }
.wfo-pill-pending, .wfo-pill-waiting { background: #fffbeb; color: #b45309; }
.wfo-pill-stopped { background: #fef2f2; color: #b91c1c; }
.wfo-pill-idle { background: #f1f5f9; color: #475569; }

.wfo-status-strip { display: flex; gap: 6px; flex-wrap: wrap; font-variant-numeric: tabular-nums; }
.wfo-chip { padding: 3px 8px; border-radius: 6px; font-size: 11.5px; border: 1px solid transparent; }
.wfo-chip-done { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.wfo-chip-running { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
.wfo-chip-pending { background: #fffbeb; color: #92400e; border-color: #fde68a; }
.wfo-chip-stopped { background: #fef2f2; color: #991b1b; border-color: #fecaca; }

.wfo-plugin-chips { display: flex; gap: 5px; flex-wrap: wrap; max-width: 240px; }
.wfo-plugin-chip { padding: 2px 7px; border-radius: 6px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 11px; color: #334155; font-weight: 600; }
.wfo-plugin-more { font-size: 11px; color: #64748b; padding: 2px 4px; }
.wfo-cache-cell { display: flex; flex-direction: column; font-size: 11.5px; color: #475569; font-variant-numeric: tabular-nums; }
.wfo-cache-cell strong { color: #0f172a; }
.wfo-row-btns { display: inline-flex; gap: 6px; align-items: center; }
.wfo-pagination { display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; color: #475569; }

/* Level 2: Canvas Header */
.wfo-canvas-header {
    display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px;
}
.wfo-canvas-left { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
.wfo-canvas-title-row { display: flex; align-items: center; gap: 8px; }
.wfo-canvas-title-row h2 { margin: 0; font-family: 'Outfit', sans-serif; font-size: 17px; font-weight: 700; }
.wfo-canvas-metrics { display: flex; gap: 12px; font-size: 12px; color: #475569; margin-top: 2px; font-variant-numeric: tabular-nums; }
.txt-done strong { color: #059669; }
.txt-pending strong { color: #d97706; }
.txt-stopped strong { color: #dc2626; }
.wfo-canvas-controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.wfo-zoom-group {
    display: inline-flex; align-items: center; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; background: #fff;
}
.wfo-zoom-group button {
    border: 0; background: transparent; padding: 5px 9px; font-size: 12px; font-weight: 700; cursor: pointer; color: #334155;
}
.wfo-zoom-group button:hover { background: #f1f5f9; }
.wfo-zoom-group span { padding: 0 7px; font-size: 11.5px; font-weight: 600; color: #0f172a; font-variant-numeric: tabular-nums; }

/* Level 2 + 3 Split Workspace */
.wfo-workspace {
    display: grid; grid-template-columns: 1fr 370px; gap: 14px; align-items: stretch;
    min-height: 660px;
}
@media (max-width: 1160px) {
    .wfo-workspace { grid-template-columns: 1fr; }
}

.wfo-stage {
    position: relative; overflow: hidden; border-radius: 14px; border: 1px solid #cbd5e1;
    background-color: #f8fafc;
    background-image: radial-gradient(#cbd5e1 1.15px, transparent 1.15px);
    background-size: 20px 20px;
    min-height: 650px; cursor: grab; user-select: none;
}
.wfo-stage.is-panning { cursor: grabbing; }
.wfo-viewport { position: absolute; top: 0; left: 0; transform-origin: 0 0; width: 1600px; height: 760px; }
.wfo-svg-layer { position: absolute; inset: 0; pointer-events: none; z-index: 2; }
.wf-node { z-index: 3; }
.wf-node-dragging { cursor: grabbing !important; z-index: 10 !important; box-shadow: 0 18px 40px rgba(23, 42, 53, 0.16) !important; }
.wf-node-icon {
    width: 26px; height: 26px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;
    background: #F0F5F1; color: #172A35; border: 1px solid #E5EBE6; flex-shrink: 0;
}
.wf-ni-done { background: #ECF8F2; color: #16A765; border-color: #cdebd9; }
.wf-ni-pending, .wf-ni-waiting { background: #FEF5E7; color: #D97706; border-color: #f6dfb9; }
.wf-ni-stopped { background: #FDEEEE; color: #DC5B5B; border-color: #f5d2d2; }
.wf-ni-running { background: #eff6ff; color: #2563eb; border-color: #bfdbfe; }

.wfo-edge { stroke: #cbd5e1; stroke-width: 2.25; }
.wfo-edge-active.wfo-edge-default, .wfo-edge-active.wfo-edge-success { stroke: #059669; stroke-width: 2.5; }
.wfo-edge-active.wfo-edge-danger { stroke: #dc2626; stroke-width: 2.5; }
.wfo-edge-active.wfo-edge-warning { stroke: #d97706; stroke-width: 2.5; }

.wfo-edge-flow { stroke-width: 2.5; stroke-dasharray: 6 10; animation: wfoFlow 1.2s linear infinite; }
.wfo-flow-default, .wfo-flow-success { stroke: #34d399; }
.wfo-flow-danger { stroke: #f87171; }
.wfo-flow-warning { stroke: #fbbf24; }
@keyframes wfoFlow { to { stroke-dashoffset: -32; } }
@media (prefers-reduced-motion: reduce) { .wfo-edge-flow { animation: none; } }

.wfo-edge-pill { fill: #fff; stroke: #cbd5e1; stroke-width: 1; }
.wfo-epill-success { fill: #ecfdf5; stroke: #a7f3d0; }
.wfo-epill-danger { fill: #fef2f2; stroke: #fecaca; }
.wfo-epill-warning { fill: #fffbeb; stroke: #fde68a; }
.wfo-edge-text { font-size: 10px; font-weight: 700; fill: #334155; font-family: 'Inter', sans-serif; }

/* Visual Node Cards */
.wf-node {
    position: absolute; background: #fff; border: 1.5px solid #cbd5e1; border-radius: 13px;
    padding: 12px 13px; cursor: pointer; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    transition: border-color 0.14s, box-shadow 0.14s;
}
.wf-node:hover { border-color: #64748b; box-shadow: 0 8px 20px rgba(15, 23, 42, 0.09); }
.wf-node-selected { border-color: #059669 !important; box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.18), 0 8px 20px rgba(15, 23, 42, 0.08) !important; }

.wf-node-status-done { border-top: 3px solid #059669; }
.wf-node-status-running { border-top: 3px solid #2563eb; }
.wf-node-status-pending, .wf-node-status-waiting { border-top: 3px solid #d97706; }
.wf-node-status-stopped { border-top: 3px solid #dc2626; }
.wf-node-status-idle { border-top: 3px solid #94a3b8; }

.wf-port {
    position: absolute; top: 50%; width: 10px; height: 10px; border-radius: 50%;
    background: #fff; border: 2px solid #94a3b8; transform: translateY(-50%);
}
.wf-port-in { left: -6px; }
.wf-port-out { right: -6px; }
.wf-node-status-done .wf-port-out { border-color: #059669; background: #059669; }

.wf-node-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
.wf-node-badge {
    display: inline-flex; align-items: center; gap: 5px; padding: 2px 7px; border-radius: 999px;
    font-size: 10.5px; font-weight: 700;
}
.wf-nb-done { background: #ecfdf5; color: #047857; }
.wf-nb-running { background: #eff6ff; color: #1d4ed8; }
.wf-nb-pending, .wf-nb-waiting { background: #fffbeb; color: #b45309; }
.wf-nb-stopped { background: #fef2f2; color: #b91c1c; }
.wf-nb-idle { background: #f1f5f9; color: #475569; }

.wf-node-count {
    min-width: 24px; height: 22px; padding: 0 7px; border-radius: 999px; background: #f1f5f9;
    color: #475569; font-size: 11.5px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
    font-variant-numeric: tabular-nums;
}
.wf-node-count.has-items { background: #0f172a; color: #fff; }
.wf-node-title { font-family: 'Outfit', sans-serif; font-size: 14px; font-weight: 700; color: #0f172a; line-height: 1.25; }
.wf-node-sub { font-size: 11.5px; color: #64748b; margin-top: 3px; line-height: 1.35; }

.wf-node-plugins { margin-top: 9px; padding-top: 8px; border-top: 1px dashed #e2e8f0; }
.wf-cache-row { display: flex; justify-content: space-between; align-items: center; font-size: 10.5px; margin-bottom: 5px; }
.wf-cache-pill { padding: 2px 6px; border-radius: 5px; background: #ecfdf5; color: #047857; font-weight: 700; }
.wf-cache-hits { color: #64748b; font-weight: 600; }
.wf-plugin-list { display: flex; gap: 4px; flex-wrap: wrap; }
.wf-mini-plugin { padding: 2px 6px; border-radius: 5px; background: #f1f5f9; color: #0f172a; font-size: 10px; font-weight: 600; }
.wf-mini-add { padding: 2px 6px; border-radius: 5px; background: #eff6ff; color: #1d4ed8; font-size: 10px; font-weight: 700; }

.wf-sub-stats {
    display: flex; gap: 8px; margin-top: 8px; padding-top: 6px; border-top: 1px dashed #e2e8f0;
    font-size: 10.5px; color: #475569; font-variant-numeric: tabular-nums;
}

.wfo-legend {
    position: absolute; left: 12px; bottom: 12px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
    background: rgba(255, 255, 255, 0.94); border: 1px solid #e2e8f0; border-radius: 9px; padding: 6px 11px;
    font-size: 11px; color: #475569; backdrop-filter: blur(4px);
}
.lg-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
.lg-done { background: #059669; }
.lg-running { background: #2563eb; }
.lg-pending { background: #d97706; }
.lg-stopped { background: #dc2626; }
.wfo-legend-tip { color: #64748b; border-left: 1px solid #e2e8f0; padding-left: 10px; }

/* Level 3: Right Inspector Drawer */
.wfo-inspector {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; display: flex; flex-direction: column;
    max-height: 660px; overflow: hidden;
}
.wfo-insp-head { padding: 14px 15px 12px; border-bottom: 1px solid #f1f5f9; }
.wfo-insp-head h3 { margin: 6px 0 2px; font-family: 'Outfit', sans-serif; font-size: 16px; font-weight: 700; }
.wfo-insp-head p { margin: 0; font-size: 12px; color: #64748b; }

.wfo-insp-tabs { display: grid; grid-template-columns: repeat(3, 1fr); border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
.wfo-insp-tabs button {
    border: 0; background: transparent; padding: 9px 6px; font-size: 12px; font-weight: 600; color: #64748b;
    cursor: pointer; border-bottom: 2px solid transparent;
}
.wfo-insp-tabs button.active { color: #059669; border-bottom-color: #059669; background: #fff; }

.wfo-insp-body { padding: 12px 14px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 10px; }
.wfo-cache-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; font-size: 12px; color: #475569; }
.wfo-cache-box-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; color: #0f172a; }
.wfo-cache-box p { margin: 0 0 8px; line-height: 1.4; }
.wfo-note-wrap .wfo-input { width: 100%; box-sizing: border-box; font-size: 12px; }
.wfo-empty-insp { text-align: center; padding: 24px 12px; color: #64748b; font-size: 12.5px; }

.wfo-cand-list { display: flex; flex-direction: column; gap: 10px; }
.wfo-cand-card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 11px; background: #fff; }
.wfo-cand-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.wfo-cand-name { font-weight: 700; font-size: 13.5px; color: #0f172a; }
.wfo-cand-sub { font-size: 11.5px; color: #64748b; margin-top: 2px; }
.wfo-score { padding: 2px 7px; border-radius: 6px; background: #ecfdf5; color: #047857; font-weight: 800; font-size: 11.5px; font-variant-numeric: tabular-nums; }
.wfo-cand-badges { display: flex; gap: 5px; flex-wrap: wrap; margin-top: 7px; }
.wfo-st-pill { padding: 2px 7px; border-radius: 5px; background: #fffbeb; color: #b45309; font-size: 10.5px; font-weight: 700; }
.wfo-src-pill { padding: 2px 7px; border-radius: 5px; background: #f1f5f9; color: #475569; font-size: 10.5px; font-weight: 600; }
.wfo-cand-contact { display: flex; flex-direction: column; gap: 2px; margin-top: 6px; font-size: 11.5px; color: #475569; }
.wfo-cand-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 9px; }

.wfo-history-toggle {
    margin-top: 8px; border: 0; background: transparent; padding: 0; color: #2563eb;
    font-size: 11px; font-weight: 600; cursor: pointer;
}
.wfo-history-list, .wfo-log-list { display: flex; flex-direction: column; gap: 6px; margin-top: 6px; }
.wfo-history-item, .wfo-log-item { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 7px 9px; font-size: 11.5px; }
.wfo-h-top { display: flex; justify-content: space-between; gap: 8px; color: #0f172a; }
.wfo-h-top span { color: #64748b; font-size: 10.5px; }
.wfo-h-note { color: #475569; margin-top: 2px; line-height: 1.35; }

.wfo-plugin-grid { display: flex; flex-direction: column; gap: 8px; }
.wfo-plugin-toggle {
    display: flex; align-items: flex-start; gap: 9px; padding: 10px; border-radius: 10px;
    border: 1px solid #e2e8f0; cursor: pointer; background: #fff;
}
.wfo-plugin-toggle.attached { border-color: #059669; background: #f0fdf4; }
.wfo-pt-name { font-size: 12.5px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.wfo-pt-type { font-size: 10px; padding: 1px 6px; border-radius: 5px; background: #e2e8f0; color: #334155; font-weight: 600; text-transform: capitalize; }
.wfo-pt-desc { font-size: 11.5px; color: #64748b; margin-top: 2px; line-height: 1.35; }

/* Modals & Drawers */
.wfo-modal-backdrop, .wfo-drawer-backdrop {
    position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex;
    align-items: center; justify-content: center; z-index: 60; padding: 16px;
}
.wfo-drawer-backdrop { justify-content: flex-end; padding: 0; }
.wfo-modal { background: #fff; border-radius: 14px; width: 100%; max-width: 520px; padding: 18px 20px; box-shadow: 0 20px 45px rgba(15, 23, 42, 0.2); }
.wfo-drawer { background: #fff; width: 100%; max-width: 620px; height: 100%; padding: 20px; overflow-y: auto; box-shadow: -10px 0 35px rgba(15, 23, 42, 0.16); }
.wfo-modal-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.wfo-modal-head h3 { margin: 0; font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 700; }
.wfo-form { display: flex; flex-direction: column; gap: 12px; }
.wfo-form label { display: flex; flex-direction: column; gap: 5px; font-size: 12px; font-weight: 600; color: #334155; }
.wfo-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.wfo-steps-head { display: flex; justify-content: space-between; align-items: center; margin-top: 4px; font-size: 13px; }
.wfo-steps-list { display: flex; flex-direction: column; gap: 8px; }
.wfo-step-row { display: grid; grid-template-columns: 24px 1.2fr 1fr 0.9fr auto; gap: 6px; align-items: center; }
.wfo-step-num { width: 22px; height: 22px; border-radius: 50%; background: #059669; color: #fff; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.wfo-modal-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; padding-top: 12px; border-top: 1px solid #f1f5f9; }

/* Canvas Interview Node Summary + Progress Strip + Inline Interviewer Scheduler */
.wf-interview-summary { margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e2e8f0; display: flex; flex-direction: column; gap: 5px; }
.wf-iv-chips { display: flex; flex-wrap: wrap; gap: 4px; }
.wf-rt-chip { display: inline-flex; align-items: center; padding: 2px 7px; border-radius: 999px; font-size: 10px; font-weight: 700; }
.wf-rt-chip.rt-violet { background: #f3e8ff; color: #6d28d9; }
.wf-rt-chip.rt-amber { background: #fef3c7; color: #b45309; }
.wf-rt-chip.rt-blue { background: #dbeafe; color: #1d4ed8; }
.wf-rt-chip.rt-teal { background: #ccfbf1; color: #0f766e; }
.wf-rt-chip.rt-emerald { background: #d1fae5; color: #065f46; }
.wf-rt-chip.rt-slate { background: #e2e8f0; color: #334155; }
.wf-iv-panel-meta { font-size: 10.5px; color: #475569; }

.wfo-progress-strip { display: grid; grid-template-columns: repeat(6, 1fr); gap: 4px; margin-top: 8px; }
.wfo-prog-step { display: flex; flex-direction: column; gap: 2px; }
.wfo-prog-bar { height: 4px; border-radius: 999px; background: #e2e8f0; transition: background-color 180ms ease; }
.wfo-prog-step.done .wfo-prog-bar { background: #059669; }
.wfo-prog-step.current .wfo-prog-bar { background: #2563eb; }
.wfo-prog-step.rejected .wfo-prog-bar { background: #dc2626; }
.wfo-prog-lbl { font-size: 9px; color: #64748b; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wfo-prog-step.current .wfo-prog-lbl { color: #0f172a; font-weight: 700; }

.wfo-iv-card-info { margin-top: 8px; padding: 8px 9px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 4px; }
.wfo-iv-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.wfo-iv-rname { font-size: 11.5px; color: #0f172a; }
.wfo-iv-time { font-size: 10.5px; color: #64748b; }
.wfo-iv-panel-row { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; margin-top: 2px; }
.wfo-iv-plbl { font-size: 10.5px; font-weight: 600; color: #475569; }
.wfo-iv-emp-pill { font-size: 10.5px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; padding: 1px 6px; border-radius: 999px; font-weight: 600; }
.wfo-iv-emp-pill em { font-style: normal; opacity: 0.8; }

.wfo-iv-scheduler { margin-top: 10px; padding: 10px; border-radius: 9px; background: #f8fafc; border: 1px solid #cbd5e1; display: flex; flex-direction: column; gap: 7px; animation: apRiseIn 180ms ease both; }
.wfo-iv-sched-title { font-size: 11.5px; font-weight: 700; color: #0f172a; }
.wfo-rt-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 5px; }
.wfo-rt-opt { border: 1px solid #cbd5e1; background: #fff; color: #334155; padding: 5px 6px; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer; transition: all 140ms ease; }
.wfo-rt-opt:hover { border-color: #059669; color: #065f46; }
.wfo-rt-opt.active { background: #059669; border-color: #059669; color: #fff; }
.wfo-input-sm { width: 100%; box-sizing: border-box; font-size: 11.5px; padding: 6px 8px; }
.wfo-iv-emp-box { border: 1px solid #e2e8f0; border-radius: 7px; background: #fff; padding: 7px; }
.wfo-iv-emp-head { font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 5px; }
.wfo-iv-emp-list { max-height: 120px; overflow-y: auto; display: flex; flex-direction: column; gap: 4px; }
.wfo-iv-emp-opt { display: flex; align-items: center; gap: 6px; font-size: 11.5px; padding: 4px 6px; border-radius: 6px; cursor: pointer; }
.wfo-iv-emp-opt:hover { background: #f8fafc; }
.wfo-iv-emp-opt.checked { background: #ecfdf5; color: #065f46; }
.wfo-iv-emp-opt input { accent-color: #059669; }
.wfo-cand-card { transition: border-color 180ms ease, box-shadow 180ms ease, transform 180ms ease; }
.wfo-cand-card:hover { border-color: rgba(22, 167, 101, 0.45); box-shadow: 0 6px 16px -10px rgba(8, 125, 74, 0.28); }
</style>
