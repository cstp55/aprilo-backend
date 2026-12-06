<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const kpis = ref({ current_employees: 0, registered_assets: 0, asset_book_value: 0, outstanding_recoverables: 0, pending_po_exposure: 0 });
const workforceYearly = ref([]);
const resourceYearly = ref([]);
const liabilities = ref([]);
const employees = ref([]);

const liabDrawer = ref(false);
const liabForm = ref({ user_id: '', liability_type: 'salary_advance', original_amount: 25000, due_date: '', notes: '' });

const apiFetch = async (path, options = {}) => {
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrfToken },
        ...options,
    });
    const payload = await res.json().catch(() => ({}));
    if (!res.ok) {
        const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
        throw new Error(firstErr || payload.message || `Request failed (${res.status})`);
    }
    return payload;
};

const loadIntelligence = async () => {
    loading.value = true;
    try {
        const res = await apiFetch('/intelligence');
        kpis.value = res.kpis || kpis.value;
        workforceYearly.value = res.workforce_yearly || [];
        resourceYearly.value = res.resource_yearly || [];
        liabilities.value = res.liabilities || [];
        employees.value = res.employees || [];
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const createLiability = async () => {
    busy.value = true;
    try {
        await apiFetch('/intelligence/liabilities', { method: 'POST', body: JSON.stringify(liabForm.value) });
        liabDrawer.value = false;
        liabForm.value = { user_id: '', liability_type: 'salary_advance', original_amount: 25000, due_date: '', notes: '' };
        emit('notify', { text: 'Employee recoverable logged for tracking.', type: 'success' });
        await loadIntelligence();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const settleRecovery = async (l) => {
    busy.value = true;
    try {
        await apiFetch(`/intelligence/liabilities/${l.id}/recover`, {
            method: 'POST',
            body: JSON.stringify({ amount: l.outstanding_amount }),
        });
        emit('notify', { text: `${l.reference_code} marked settled.`, type: 'success' });
        await loadIntelligence();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const maxHeadcount = computed(() => Math.max(1, ...workforceYearly.value.map((w) => w.headcount || 0)));
const maxResourceVal = computed(() => Math.max(1, ...resourceYearly.value.map((r) => Math.max(r.asset_book_value || 0, r.recoverables_outstanding || 0))));
const formatInr = (val) => `₹${Number(val || 0).toLocaleString('en-IN')}`;

onMounted(loadIntelligence);
</script>

<template>
    <div class="intel-wrap">
        <header class="page-head">
            <div>
                <h1>Workforce &amp; Resource Intelligence</h1>
                <p class="sub">Year-by-year historical workforce growth, company asset valuation, operational PO exposure, and employee recoverables.</p>
            </div>
            <button type="button" class="btn-primary" @click="liabDrawer = true">+ Log Employee Recoverable</button>
        </header>

        <section class="stat-strip">
            <div class="stat-card"><span>Current Employees</span><strong>{{ kpis.current_employees }}</strong></div>
            <div class="stat-card"><span>Registered Assets</span><strong>{{ kpis.registered_assets }}</strong></div>
            <div class="stat-card"><span>Asset Book Value</span><strong>{{ formatInr(kpis.asset_book_value) }}</strong></div>
            <div class="stat-card"><span>Outstanding Recoverables</span><strong>{{ formatInr(kpis.outstanding_recoverables) }}</strong></div>
            <div class="stat-card"><span>Pending PO Exposure</span><strong>{{ formatInr(kpis.pending_po_exposure) }}</strong></div>
        </section>

        <div v-if="loading" class="empty">Calculating historical workforce and asset analytics...</div>

        <template v-else>
            <section class="charts-grid">
                <!-- Year-by-Year Workforce Growth Chart -->
                <div class="panel">
                    <div class="panel-head"><h2>Workforce Growth — Year by Year</h2><span class="muted-xs">Calculated from joining &amp; exit dates</span></div>
                    <div class="panel-body">
                        <div class="v-chart">
                            <div v-for="yr in workforceYearly" :key="yr.year" class="v-col">
                                <span class="v-val">{{ yr.headcount }}</span>
                                <div class="v-track">
                                    <div class="v-bar emerald" :style="{ height: `${Math.max(yr.headcount > 0 ? 8 : 2, Math.round((yr.headcount / maxHeadcount) * 100))}%` }"></div>
                                </div>
                                <strong class="v-yr">{{ yr.year }}</strong>
                                <span class="muted-xs">+{{ yr.hired }} / -{{ yr.exited }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Year-by-Year Asset Book Value vs Employee Recoverables -->
                <div class="panel">
                    <div class="panel-head"><h2>Asset Book Value vs. Recoverables (Yearly)</h2><span class="muted-xs">Real asset &amp; liability records</span></div>
                    <div class="panel-body">
                        <div class="v-chart">
                            <div v-for="yr in resourceYearly" :key="yr.year" class="v-col">
                                <span class="muted-xs">{{ formatInr(yr.asset_book_value) }}</span>
                                <div class="v-pair">
                                    <div class="v-track narrow"><div class="v-bar emerald" :style="{ height: `${Math.max(yr.asset_book_value > 0 ? 8 : 2, Math.round((yr.asset_book_value / maxResourceVal) * 100))}%` }"></div></div>
                                    <div class="v-track narrow"><div class="v-bar amber" :style="{ height: `${Math.max(yr.recoverables_outstanding > 0 ? 8 : 2, Math.round((yr.recoverables_outstanding / maxResourceVal) * 100))}%` }"></div></div>
                                </div>
                                <strong class="v-yr">{{ yr.year }}</strong>
                                <span class="muted-xs">Rec: {{ formatInr(yr.recoverables_outstanding) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Employee Recoverables & Liabilities Table -->
            <section class="panel">
                <div class="panel-head">
                    <div>
                        <h2>Employee Recoverables &amp; Advances</h2>
                        <p class="sub">Aprilo tracks authorized advances and recoveries transparently; payroll deductions require HR &amp; legal approval.</p>
                    </div>
                </div>
                <div v-if="liabilities.length === 0" class="empty">No active employee advances or recoverables recorded.</div>
                <div v-else class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Ref &amp; Employee</th><th>Type</th><th>Original</th><th>Recovered</th><th>Outstanding</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <tr v-for="l in liabilities" :key="l.id">
                                <td><code>{{ l.reference_code }}</code> <strong>{{ l.employee?.name }}</strong></td>
                                <td class="muted-xs">{{ l.liability_type.replaceAll('_', ' ') }}</td>
                                <td>{{ formatInr(l.original_amount) }}</td>
                                <td>{{ formatInr(l.recovered_amount) }}</td>
                                <td><strong>{{ formatInr(l.outstanding_amount) }}</strong></td>
                                <td><span :class="['pill', l.status === 'settled' ? 'emerald' : 'amber']">{{ l.status.replaceAll('_', ' ') }}</span></td>
                                <td>
                                    <button v-if="l.outstanding_amount > 0" type="button" class="btn-outline sm" :disabled="busy" @click="settleRecovery(l)">Mark Settled</button>
                                    <span v-else class="muted-xs">Settled</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <!-- Log Employee Recoverable Drawer -->
        <div v-if="liabDrawer" class="drawer-backdrop" @click.self="liabDrawer = false">
            <aside class="drawer">
                <div class="drawer-head"><h2>Log Employee Recoverable</h2><button type="button" class="btn-outline sm" @click="liabDrawer = false">Close</button></div>
                <form class="drawer-body" @submit.prevent="createLiability">
                    <div class="field">
                        <label>Employee</label>
                        <select v-model="liabForm.user_id" required class="ctrl">
                            <option value="">Select employee</option>
                            <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.email }})</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Recoverable Type</label>
                        <select v-model="liabForm.liability_type" class="ctrl">
                            <option value="salary_advance">Salary Advance</option>
                            <option value="employee_loan">Employee Loan</option>
                            <option value="unreturned_asset">Unreturned Asset Recovery</option>
                            <option value="expense_advance">Unsettled Expense Advance</option>
                            <option value="notice_recovery">Contractual Notice Recovery</option>
                        </select>
                    </div>
                    <div class="field"><label>Amount (INR)</label><input v-model.number="liabForm.original_amount" type="number" min="1" required class="ctrl"></div>
                    <div class="field"><label>Due Date</label><input v-model="liabForm.due_date" type="date" class="ctrl"></div>
                    <div class="field"><label>Notes</label><textarea v-model="liabForm.notes" rows="2" class="ctrl"></textarea></div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="liabDrawer = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Save Record</button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.intel-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 20px; font-variant-numeric: tabular-nums; }
.charts-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 960px) { .charts-grid { grid-template-columns: 1fr; } }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.panel-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; }
.panel-head h2 { margin: 0; font-size: 14.5px; font-weight: 700; }
.panel-body { padding: 16px; }
.v-chart { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; align-items: end; height: 190px; }
.v-col { display: flex; flex-direction: column; align-items: center; gap: 4px; height: 100%; justify-content: flex-end; }
.v-val { font-size: 12px; font-weight: 700; font-variant-numeric: tabular-nums; }
.v-track { width: 32px; height: 110px; background: #f1f5f9; border-radius: 6px; display: flex; align-items: flex-end; overflow: hidden; }
.v-track.narrow { width: 16px; }
.v-pair { display: flex; gap: 5px; align-items: flex-end; }
.v-bar { width: 100%; border-radius: 4px 4px 0 0; }
.v-bar.emerald { background: #059669; }
.v-bar.amber { background: #d97706; }
.v-yr { font-size: 12px; }
.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 11px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.amber { background: #fef3c7; color: #92400e; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.empty { padding: 32px; text-align: center; color: #64748b; font-size: 13px; }
.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(480px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
