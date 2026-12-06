<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const detailLoading = ref(false);
const busy = ref(false);

const rows = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: 0, to: 0 });
const analytics = ref({ total: 0, in_progress: 0, completed: 0, pending_kyc_reviews: 0 });

const search = ref('');
const status = ref('all');
const perPage = ref(20);
let searchTimer = null;

// Selected Employee Slide-Over Workspace
const selectedReport = ref(null);
const selectedRowMeta = ref(null);

// Interactive Per-Step Popup Modal
const activeStepModal = ref(null);
const modalEvidence = ref('');
const kycForm = ref({ verification_type: 'aadhaar', document_number: '' });
const selectedAssetId = ref('');
const welcomeKitItems = ref(['Company Handbook', 'Welcome Merchandise', 'Office Access Badge', 'Buddy Assigned']);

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

const loadPipelines = async (page = 1) => {
    loading.value = true;
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: String(perPage.value),
            status: status.value,
        });
        if (search.value.trim()) params.set('search', search.value.trim());

        const res = await apiFetch(`/onboarding-pipelines?${params.toString()}`);
        rows.value = res.data || [];
        meta.value = res.meta || meta.value;
        analytics.value = res.analytics || analytics.value;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadPipelines(1), 250);
};

const inspectEmployee = async (row) => {
    selectedRowMeta.value = row;
    detailLoading.value = true;
    try {
        const res = await apiFetch(`/onboarding-pipelines/${row.id}`);
        selectedReport.value = res.data;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        detailLoading.value = false;
    }
};

const refreshSelected = async () => {
    if (!selectedRowMeta.value) return;
    await Promise.all([
        inspectEmployee(selectedRowMeta.value),
        loadPipelines(meta.value.current_page),
    ]);
};

// Identify the first incomplete step (the Active Next Step in the sequence)
const firstIncompleteStepId = computed(() => {
    const steps = selectedReport.value?.steps || [];
    const next = steps.find((s) => !s.is_completed);
    return next ? next.id : null;
});

const classifyStepKind = (step) => {
    const t = String(step?.title || '').toLowerCase();
    if (t.includes('kyc') || t.includes('aadhaar') || t.includes('pan')) return 'kyc';
    if (t.includes('offer') || t.includes('agreement') || t.includes('appointment')) return 'agreement';
    if (t.includes('laptop') || t.includes('asset') || t.includes('workstation')) return 'asset';
    if (t.includes('welcome kit')) return 'welcome_kit';
    return 'general';
};

const openStepModal = (step) => {
    activeStepModal.value = step;
    modalEvidence.value = '';
    selectedAssetId.value = selectedReport.value?.available_assets?.[0]?.id || '';
};

const completeStepFromModal = async () => {
    if (!activeStepModal.value) return;
    busy.value = true;
    try {
        const kind = classifyStepKind(activeStepModal.value);
        let evidence = modalEvidence.value.trim();

        // If allocating a real in_stock asset, allocate it in Asset Management first!
        if (kind === 'asset' && selectedAssetId.value && selectedRowMeta.value?.user_id) {
            await apiFetch(`/assets/${selectedAssetId.value}/assign`, {
                method: 'POST',
                body: JSON.stringify({
                    employee_user_id: selectedRowMeta.value.user_id,
                    notes: evidence || 'Allocated during employee onboarding.',
                }),
            });
            const assetObj = (selectedReport.value?.available_assets || []).find((a) => a.id === selectedAssetId.value);
            evidence = `Allocated ${assetObj?.asset_code || 'Asset'} (${assetObj?.name || ''}). ${evidence}`.trim();
        }

        // If Welcome Kit step, attach checked kit items as real evidence
        if (kind === 'welcome_kit') {
            const kitSummary = welcomeKitItems.value.join(', ');
            evidence = `Welcome Kit provided (${kitSummary}). ${evidence}`.trim();
        }

        await apiFetch(`/checklist-items/${activeStepModal.value.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ evidence_notes: evidence }),
        });

        emit('notify', { text: `Completed: ${activeStepModal.value.title}. Next step is now active.`, type: 'success' });
        activeStepModal.value = null;
        await refreshSelected();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const submitKyc = async () => {
    if (!selectedRowMeta.value || !kycForm.value.document_number.trim()) return;
    busy.value = true;
    try {
        await apiFetch(`/onboarding/${selectedRowMeta.value.id}/kyc`, {
            method: 'POST',
            body: JSON.stringify(kycForm.value),
        });
        kycForm.value.document_number = '';
        emit('notify', { text: 'eKYC document submitted for HR verification.', type: 'success' });
        await refreshSelected();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const reviewKyc = async (verif, decision) => {
    busy.value = true;
    try {
        await apiFetch(`/verifications/${verif.id}/review`, {
            method: 'POST',
            body: JSON.stringify({
                decision,
                feedback_notes: decision === 'verified' ? 'Verified by HR reviewer' : 'Mismatch detected — re-submission required',
            }),
        });
        emit('notify', { text: `eKYC marked ${decision}.`, type: 'success' });
        await refreshSelected();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const generateAgreementLink = async () => {
    if (!selectedRowMeta.value) return;
    busy.value = true;
    try {
        const res = await apiFetch(`/onboarding/${selectedRowMeta.value.id}/agreement-link`, { method: 'POST' });
        emit('notify', { text: res.message, type: 'success' });
        await refreshSelected();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const copySignLink = async (url) => {
    try {
        await navigator.clipboard.writeText(url);
        emit('notify', { text: 'Digital signature link copied to clipboard.', type: 'success' });
    } catch {
        emit('notify', { text: url, type: 'success' });
    }
};

onMounted(() => loadPipelines(1));
</script>

<template>
    <div class="onb-wrap">
        <header class="page-head">
            <div>
                <h1>Onboarding &amp; eKYC Verification</h1>
                <p class="sub">Select any onboarding employee to view all sequential steps (eKYC → Digital Agreement Sign → IT Access → Asset Allocation → ID Card → Welcome Kit). Click any step to complete it.</p>
            </div>
        </header>

        <!-- SQL-Aggregated KPI Strip -->
        <section class="stat-strip">
            <div class="stat-card"><span>Total Onboardings</span><strong>{{ analytics.total }}</strong></div>
            <div class="stat-card"><span>In Progress</span><strong>{{ analytics.in_progress }}</strong></div>
            <div class="stat-card"><span>Pending eKYC Reviews</span><strong>{{ analytics.pending_kyc_reviews }}</strong></div>
            <div class="stat-card"><span>Completed</span><strong>{{ analytics.completed }}</strong></div>
        </section>

        <!-- Search & Filter Toolbar -->
        <section class="toolbar">
            <input v-model="search" type="search" class="ctrl search" placeholder="Search employee by name, email, or checklist title..." @input="onSearch">
            <select v-model="status" class="ctrl" @change="loadPipelines(1)">
                <option value="all">All Statuses</option>
                <option value="in_progress">In Progress</option>
                <option value="pending">Pending</option>
                <option value="completed">Completed</option>
            </select>
            <select v-model.number="perPage" class="ctrl" @change="loadPipelines(1)">
                <option :value="20">20 / page</option>
                <option :value="50">50 / page</option>
                <option :value="100">100 / page</option>
            </select>
        </section>

        <!-- Paginated Employee Onboarding Table -->
        <section class="panel">
            <div v-if="loading" class="empty">Loading employee onboarding pipelines...</div>
            <div v-else-if="rows.length === 0" class="empty">No onboarding pipelines match your filters.</div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Steps Completed</th>
                            <th>Active Pending Step</th>
                            <th>Status</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id" class="clickable-row" @click="inspectEmployee(row)">
                            <td>
                                <strong>{{ row.employee_name }}</strong>
                                <div class="muted-xs">{{ row.employee_email }}</div>
                            </td>
                            <td class="muted-xs">{{ row.department }}</td>
                            <td style="min-width: 165px;">
                                <div class="prog-row">
                                    <div class="prog-track"><div class="prog-fill" :style="{ width: `${row.completion_percent}%` }"></div></div>
                                    <strong>{{ row.completed_steps }}/{{ row.total_steps }}</strong>
                                </div>
                            </td>
                            <td class="muted-xs">{{ row.next_step_title || 'All steps completed' }}</td>
                            <td>
                                <span :class="['pill', row.status === 'completed' ? 'emerald' : 'amber']">
                                    {{ (row.status || 'in_progress').replaceAll('_', ' ') }}
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <button type="button" class="btn-primary sm" @click.stop="inspectEmployee(row)">Open Steps</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <footer v-if="meta.total > 0" class="pager">
                <span class="muted-xs">Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }} employees</span>
                <div class="pager-btns">
                    <button type="button" class="btn-outline sm" :disabled="meta.current_page <= 1" @click="loadPipelines(meta.current_page - 1)">Previous</button>
                    <span class="muted-xs">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
                    <button type="button" class="btn-outline sm" :disabled="meta.current_page >= meta.last_page" @click="loadPipelines(meta.current_page + 1)">Next</button>
                </div>
            </footer>
        </section>

        <!-- SLIDE-OVER EMPLOYEE ONBOARDING WORKSPACE -->
        <div v-if="selectedRowMeta" class="drawer-backdrop" @click.self="selectedRowMeta = null; selectedReport = null">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>{{ selectedRowMeta.employee_name }} — Onboarding Steps</h2>
                        <p class="sub">{{ selectedRowMeta.employee_email }} · {{ selectedRowMeta.department }}</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="selectedRowMeta = null; selectedReport = null">Close</button>
                </div>

                <div v-if="detailLoading || !selectedReport" class="empty">Loading all onboarding steps...</div>

                <div v-else class="drawer-body">
                    <!-- Digital Agreement Quick Status Strip -->
                    <div class="agree-strip">
                        <div>
                            <strong>Employment Agreement &amp; Digital Signature</strong>
                            <div class="muted-xs" v-if="selectedReport.agreement?.status === 'signed'">
                                Signed by {{ selectedReport.agreement.signed_by_name }} · Document permanently archived
                            </div>
                            <div class="muted-xs" v-else-if="selectedReport.agreement">
                                Digital sign link generated — awaiting employee signature
                            </div>
                            <div class="muted-xs" v-else>
                                Generate a unique digital signature link so the employee can sign &amp; archive their agreement.
                            </div>
                        </div>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <button v-if="!selectedReport.agreement" type="button" class="btn-primary sm" :disabled="busy" @click="generateAgreementLink">Generate Sign Link</button>
                            <template v-else>
                                <button type="button" class="btn-outline sm" @click="copySignLink(selectedReport.agreement.sign_url)">Copy Link</button>
                                <a :href="selectedReport.agreement.sign_url" target="_blank" class="btn-primary sm" style="text-decoration: none;">
                                    {{ selectedReport.agreement.status === 'signed' ? 'View Signed Doc' : 'Open Sign Page' }}
                                </a>
                            </template>
                        </div>
                    </div>

                    <!-- Complete Sequential Onboarding Steps List -->
                    <div>
                        <h3 class="sec-h">Complete Onboarding Checklist ({{ selectedReport.checklist.completed_steps }}/{{ selectedReport.checklist.total_steps }} Completed)</h3>
                        <p class="muted-xs" style="margin: -6px 0 10px;">Click any step to open its completion popup. Completing the active step unlocks the next step.</p>

                        <div class="step-list">
                            <button
                                v-for="(step, idx) in selectedReport.steps"
                                :key="step.id"
                                type="button"
                                :class="['step-row', { done: step.is_completed, active: step.id === firstIncompleteStepId }]"
                                @click="openStepModal(step)"
                            >
                                <span :class="['step-circle', step.is_completed ? 'done' : (step.id === firstIncompleteStepId ? 'active' : 'pending')]">
                                    {{ step.is_completed ? '✓' : idx + 1 }}
                                </span>
                                <div class="step-mid">
                                    <strong>{{ step.title }}</strong>
                                    <div class="muted-xs" v-if="step.is_completed">Verified &amp; Completed</div>
                                    <div class="err-xs" v-else-if="step.blocked_reason">{{ step.blocked_reason }}</div>
                                    <div class="muted-xs" v-else>Click to complete this step</div>
                                </div>
                                <span :class="['pill', step.is_completed ? 'emerald' : (step.id === firstIncompleteStepId ? 'blue' : 'slate')]">
                                    {{ step.is_completed ? 'Completed' : (step.id === firstIncompleteStepId ? 'Active Next' : 'Pending') }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Pipeline Audit Logs -->
                    <div>
                        <h3 class="sec-h">Onboarding Audit Trail</h3>
                        <ol class="log-list">
                            <li v-for="log in selectedReport.pipeline_logs" :key="log.id">
                                <strong>{{ log.event_type }}</strong> — {{ log.reason }}
                            </li>
                        </ol>
                    </div>
                </div>
            </aside>
        </div>

        <!-- INTERACTIVE PER-STEP COMPLETION POPUP MODAL -->
        <div v-if="activeStepModal" class="modal-backdrop" @click.self="activeStepModal = null">
            <div class="modal-card">
                <div class="modal-head">
                    <div>
                        <h3>{{ activeStepModal.title }}</h3>
                        <p class="muted-xs">Employee: {{ selectedRowMeta?.employee_name }}</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="activeStepModal = null">Close</button>
                </div>

                <div class="modal-body">
                    <div v-if="activeStepModal.is_completed" class="done-banner">
                        This onboarding step is already verified and completed.
                    </div>

                    <!-- 1. eKYC STEP POPUP -->
                    <template v-if="classifyStepKind(activeStepModal) === 'kyc'">
                        <div class="kyc-list">
                            <div v-for="v in selectedReport?.verifications || []" :key="v.id" class="kyc-row">
                                <div>
                                    <strong>{{ v.verification_type.toUpperCase() }}: {{ v.document_number_masked }}</strong>
                                    <div class="muted-xs">Status: {{ v.status }}</div>
                                </div>
                                <div v-if="v.status === 'pending_review'" style="display: flex; gap: 6px;">
                                    <button type="button" class="btn-primary sm" :disabled="busy" @click="reviewKyc(v, 'verified')">Verify</button>
                                    <button type="button" class="btn-danger sm" :disabled="busy" @click="reviewKyc(v, 'rejected')">Reject</button>
                                </div>
                                <span v-else :class="['pill', v.status === 'verified' ? 'emerald' : 'red']">{{ v.status }}</span>
                            </div>
                        </div>

                        <form class="kyc-form" @submit.prevent="submitKyc">
                            <select v-model="kycForm.verification_type" class="ctrl sm">
                                <option value="aadhaar">Aadhaar</option>
                                <option value="pan">PAN</option>
                            </select>
                            <input v-model="kycForm.document_number" class="ctrl sm" placeholder="ABCDE1234F or 12-digit Aadhaar" required>
                            <button type="submit" class="btn-outline sm" :disabled="busy">Submit eKYC</button>
                        </form>
                    </template>

                    <!-- 2. DIGITAL AGREEMENT & SIGNATURE STEP POPUP -->
                    <template v-else-if="classifyStepKind(activeStepModal) === 'agreement'">
                        <div class="agree-box">
                            <p class="sub" style="margin: 0 0 10px;">Share the tokenized Digital Signature link with the employee. Once signed, the tamper-evident SHA-256 certificate is permanently archived and this step auto-completes.</p>
                            <div v-if="selectedReport?.agreement" class="link-box">
                                <code>{{ selectedReport.agreement.sign_url }}</code>
                                <div style="display: flex; gap: 8px; margin-top: 8px;">
                                    <button type="button" class="btn-outline sm" @click="copySignLink(selectedReport.agreement.sign_url)">Copy Sign Link</button>
                                    <a :href="selectedReport.agreement.sign_url" target="_blank" class="btn-primary sm" style="text-decoration: none;">
                                        {{ selectedReport.agreement.status === 'signed' ? 'View Signed Agreement' : 'Open Signing Page' }}
                                    </a>
                                </div>
                            </div>
                            <button v-else type="button" class="btn-primary sm" :disabled="busy" @click="generateAgreementLink">Generate Digital Sign Link</button>
                        </div>
                    </template>

                    <!-- 3. ASSET ALLOCATION STEP POPUP -->
                    <template v-else-if="classifyStepKind(activeStepModal) === 'asset'">
                        <div class="field" v-if="selectedReport?.available_assets?.length">
                            <label>Assign Available Company Asset from Inventory (Optional)</label>
                            <select v-model="selectedAssetId" class="ctrl">
                                <option value="">No inventory asset selected (enter manual serial below)</option>
                                <option v-for="a in selectedReport.available_assets" :key="a.id" :value="a.id">
                                    {{ a.asset_code }} — {{ a.name }} (SN: {{ a.serial_number || 'N/A' }})
                                </option>
                            </select>
                        </div>
                    </template>

                    <!-- 4. WELCOME KIT HANDOVER STEP POPUP -->
                    <template v-else-if="classifyStepKind(activeStepModal) === 'welcome_kit'">
                        <div class="field">
                            <label>Welcome Kit Items Provided to Employee</label>
                            <div class="kit-grid">
                                <label v-for="item in ['Company Handbook', 'Welcome Merchandise', 'Office Access Badge', 'Buddy Assigned', 'Desk & Seating Ready']" :key="item" class="check-inline">
                                    <input v-model="welcomeKitItems" type="checkbox" :value="item">
                                    <span>{{ item }}</span>
                                </label>
                            </div>
                        </div>
                    </template>

                    <!-- Verification Evidence Input (for completing the gate) -->
                    <div v-if="!activeStepModal.is_completed" class="field">
                        <label>Verification Proof / Handover Notes</label>
                        <textarea v-model="modalEvidence" rows="2" class="ctrl" placeholder="Enter proof or confirmation note (min 5 chars when required)..."></textarea>
                    </div>
                </div>

                <div v-if="!activeStepModal.is_completed" class="modal-foot">
                    <button type="button" class="btn-outline sm" @click="activeStepModal = null">Cancel</button>
                    <button type="button" class="btn-primary sm" :disabled="busy" @click="completeStepFromModal">
                        {{ busy ? 'Verifying...' : 'Complete Step & Unlock Next' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.onb-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 22px; font-variant-numeric: tabular-nums; }
.toolbar { display: flex; gap: 10px; flex-wrap: wrap; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; width: 100%; box-sizing: border-box; }
.ctrl.search { flex: 1; min-width: 240px; width: auto; }
.ctrl.sm { padding: 6px 8px; font-size: 12px; width: auto; }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 11px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; }
.clickable-row { cursor: pointer; }
.clickable-row:hover { background: #f8fafc; }
.prog-row { display: flex; align-items: center; gap: 8px; font-size: 12px; }
.prog-track { flex: 1; height: 8px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
.prog-fill { height: 100%; background: #059669; border-radius: 999px; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; }
.btn-primary.sm { padding: 5px 11px; font-size: 12px; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }
.btn-danger.sm { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; border-radius: 7px; padding: 5px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; white-space: nowrap; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.blue { background: #dbeafe; color: #1d4ed8; }
.pill.amber { background: #fef3c7; color: #92400e; }
.pill.red { background: #fee2e2; color: #991b1b; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.err-xs { font-size: 11.5px; color: #b91c1c; margin-top: 2px; }
.empty { padding: 32px; text-align: center; color: #64748b; font-size: 13px; }
.pager { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid #f1f5f9; }
.pager-btns { display: flex; align-items: center; gap: 10px; }

.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(680px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; box-shadow: -8px 0 28px rgba(15, 23, 42, 0.16); }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 18px; }
.agree-strip { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 13px; }
.sec-h { margin: 0 0 10px; font-size: 14px; font-weight: 700; }

.step-list { display: flex; flex-direction: column; gap: 8px; }
.step-row { width: 100%; text-align: left; display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #ffffff; cursor: pointer; }
.step-row:hover { border-color: #94a3b8; }
.step-row.done { background: #ecfdf5; border-color: #a7f3d0; }
.step-row.active { border-color: #2563eb; background: #eff6ff; box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.1); }
.step-circle { width: 26px; height: 26px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; flex-shrink: 0; }
.step-circle.done { background: #059669; color: #ffffff; }
.step-circle.active { background: #2563eb; color: #ffffff; }
.step-circle.pending { background: #e2e8f0; color: #475569; }
.step-mid { flex: 1; font-size: 13px; }
.log-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px; font-size: 12px; color: #334155; }

/* Per-Step Completion Popup Modal */
.modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); display: flex; align-items: center; justify-content: center; z-index: 80; padding: 16px; }
.modal-card { width: min(560px, 100%); background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28); }
.modal-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; }
.modal-head h3 { margin: 0; font-size: 16px; }
.modal-body { padding: 18px 20px; display: flex; flex-direction: column; gap: 14px; max-height: 70vh; overflow-y: auto; }
.modal-foot { display: flex; justify-content: flex-end; gap: 10px; padding: 14px 20px; border-top: 1px solid #e2e8f0; background: #f8fafc; }
.done-banner { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 10px 12px; border-radius: 8px; font-size: 13px; }
.kyc-list { display: flex; flex-direction: column; gap: 8px; }
.kyc-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 12.5px; }
.kyc-form { display: flex; gap: 8px; }
.kyc-form input { flex: 1; }
.agree-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; }
.link-box code { display: block; word-break: break-all; font-size: 12px; background: #ffffff; padding: 8px; border-radius: 6px; border: 1px solid #cbd5e1; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.kit-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.check-inline { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; }
</style>
