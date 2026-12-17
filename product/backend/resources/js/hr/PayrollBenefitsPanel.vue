<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const subTab = ref('payslips'); // payslips | expenses | holidays | insurance
const org = ref({ slug: '', name: '', portal_path_url: '', portal_subdomain_url: '' });
const kpis = ref({
    pending_payslips: 0,
    released_payslips: 0,
    total_released_net: 0,
    pending_expenses_count: 0,
    pending_expenses_amount: 0,
    upcoming_holidays: 0,
    active_insurances: 0,
});
const payslips = ref([]);
const expenses = ref([]);
const holidays = ref([]);
const insurances = ref([]);
const employees = ref([]);

const now = new Date();
const payslipForm = ref({
    user_id: '',
    pay_year: now.getFullYear(),
    pay_month: now.getMonth() + 1,
    tax_regime: 'new',
    basic_salary: 60000,
    hra: 24000,
    special_allowance: 16000,
    bonus_or_reimbursements: 0,
    pf_deduction: 1800,
    professional_tax: 200,
    tds_tax: 4500,
    other_deductions: 0,
    working_days: 22,
    paid_days: 22,
});

const holidayForm = ref({
    name: '',
    holiday_date: '',
    type: 'national',
    location: 'All Locations',
    is_optional: false,
});

const insuranceForm = ref({
    user_id: '',
    provider_name: 'Star Health Corporate',
    policy_number: '',
    plan_name: 'Group Health Family Floater',
    coverage_type: 'family_floater',
    sum_insured: 500000,
    employer_premium: 14000,
    employee_premium: 0,
    status: 'active',
    ecard_url: '',
});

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

const loadAll = async () => {
    loading.value = true;
    try {
        const res = await apiFetch('/payroll-benefits');
        org.value = res.organization || org.value;
        kpis.value = res.kpis || kpis.value;
        payslips.value = res.payslips || [];
        expenses.value = res.expenses || [];
        holidays.value = res.holidays || [];
        insurances.value = res.insurances || [];
        employees.value = res.employees || [];
        if (!payslipForm.value.user_id && employees.value.length > 0) {
            payslipForm.value.user_id = employees.value[0].id;
            insuranceForm.value.user_id = employees.value[0].id;
        }
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const copyPortalLink = async () => {
    try {
        await navigator.clipboard.writeText(org.value.portal_path_url);
        emit('notify', { text: 'Employee & Candidate Portal URL copied.', type: 'success' });
    } catch {
        emit('notify', { text: org.value.portal_path_url, type: 'success' });
    }
};

const createPayslip = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/payslips', { method: 'POST', body: JSON.stringify(payslipForm.value) });
        emit('notify', { text: res.message || 'Payslip created.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const approvePayslip = async (ps) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/payslips/${ps.id}/approve`, { method: 'POST' });
        emit('notify', { text: res.message || 'Payslip approved.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const releasePayslip = async (ps) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/payslips/${ps.id}/release`, { method: 'POST' });
        emit('notify', { text: res.message || 'Payslip released to Employee Portal.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const decideExpense = async (ex, action) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/expenses/${ex.id}/decide`, {
            method: 'POST',
            body: JSON.stringify({ action }),
        });
        emit('notify', { text: res.message || 'Expense updated.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const createHoliday = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/holidays', { method: 'POST', body: JSON.stringify(holidayForm.value) });
        holidayForm.value = { name: '', holiday_date: '', type: 'national', location: 'All Locations', is_optional: false };
        emit('notify', { text: res.message || 'Holiday added.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const removeHoliday = async (h) => {
    busy.value = true;
    try {
        await apiFetch(`/holidays/${h.id}`, { method: 'DELETE' });
        emit('notify', { text: 'Holiday removed.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const createInsurance = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/insurances', { method: 'POST', body: JSON.stringify(insuranceForm.value) });
        insuranceForm.value.policy_number = '';
        emit('notify', { text: res.message || 'Insurance enrolled.', type: 'success' });
        await loadAll();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const fmtInr = (v) => '₹' + Number(v || 0).toLocaleString('en-IN');

onMounted(loadAll);
</script>

<template>
    <div class="pb-wrap">
        <div class="pb-head">
            <div>
                <h1 class="pb-title">Payroll, Extra Expenses, Holidays &amp; Insurance</h1>
                <p class="pb-sub">
                    Approve and release employee payslips, review expense claims, manage the holiday calendar, and onboard employee insurance policies — synced live to your organization's Employee Portal.
                </p>
            </div>
            <div v-if="org.slug" class="pb-portal-box">
                <div class="pb-portal-label">Employee &amp; Candidate Portal (Single Org)</div>
                <div class="pb-portal-row">
                    <code>/org/{{ org.slug }}</code>
                    <a :href="org.portal_path_url" target="_blank" class="pb-btn pb-btn-sm">Open Portal</a>
                    <button type="button" class="pb-btn pb-btn-sm" @click="copyPortalLink">Copy URL</button>
                </div>
            </div>
        </div>

        <!-- KPI Strip -->
        <div class="pb-kpis">
            <div class="pb-kpi"><span>Pending Payslip Approvals</span><strong>{{ kpis.pending_payslips }}</strong></div>
            <div class="pb-kpi"><span>Total Released Net Pay</span><strong class="txt-ok">{{ fmtInr(kpis.total_released_net) }}</strong></div>
            <div class="pb-kpi"><span>Pending Extra Expenses</span><strong class="txt-warn">{{ kpis.pending_expenses_count }} ({{ fmtInr(kpis.pending_expenses_amount) }})</strong></div>
            <div class="pb-kpi"><span>Active Insurance Policies</span><strong>{{ kpis.active_insurances }}</strong></div>
            <div class="pb-kpi"><span>Upcoming Holidays</span><strong>{{ kpis.upcoming_holidays }}</strong></div>
        </div>

        <!-- Sub-Navigation -->
        <div class="pb-tabs">
            <button type="button" :class="{ active: subTab === 'payslips' }" @click="subTab = 'payslips'">Payslips &amp; Tax Approval ({{ payslips.length }})</button>
            <button type="button" :class="{ active: subTab === 'expenses' }" @click="subTab = 'expenses'">Extra Expenses Approval ({{ expenses.length }})</button>
            <button type="button" :class="{ active: subTab === 'holidays' }" @click="subTab = 'holidays'">Holiday Calendar ({{ holidays.length }})</button>
            <button type="button" :class="{ active: subTab === 'insurance' }" @click="subTab = 'insurance'">Insurance Onboarding ({{ insurances.length }})</button>
        </div>

        <div v-if="loading" class="pb-empty">Loading payroll, expenses, holidays, and insurance data...</div>

        <!-- TAB 1: PAYSLIPS & TAX -->
        <div v-else-if="subTab === 'payslips'" class="pb-grid">
            <form class="pb-card pb-form" @submit.prevent="createPayslip">
                <h3>Generate / Update Payslip</h3>
                <label>Employee
                    <select v-model="payslipForm.user_id" required class="pb-input">
                        <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.email }})</option>
                    </select>
                </label>
                <div class="pb-row-3">
                    <label>Year <input v-model.number="payslipForm.pay_year" type="number" class="pb-input" required /></label>
                    <label>Month (1-12) <input v-model.number="payslipForm.pay_month" type="number" min="1" max="12" class="pb-input" required /></label>
                    <label>Tax Regime
                        <select v-model="payslipForm.tax_regime" class="pb-input">
                            <option value="new">New Regime</option>
                            <option value="old">Old Regime</option>
                        </select>
                    </label>
                </div>
                <div class="pb-row-2">
                    <label>Basic Salary (₹) <input v-model.number="payslipForm.basic_salary" type="number" min="0" class="pb-input" required /></label>
                    <label>HRA (₹) <input v-model.number="payslipForm.hra" type="number" min="0" class="pb-input" /></label>
                    <label>Special Allowance (₹) <input v-model.number="payslipForm.special_allowance" type="number" min="0" class="pb-input" /></label>
                    <label>Bonus / Reimbursements (₹) <input v-model.number="payslipForm.bonus_or_reimbursements" type="number" min="0" class="pb-input" /></label>
                    <label>PF Deduction (₹) <input v-model.number="payslipForm.pf_deduction" type="number" min="0" class="pb-input" /></label>
                    <label>Professional Tax (₹) <input v-model.number="payslipForm.professional_tax" type="number" min="0" class="pb-input" /></label>
                    <label>TDS / Income Tax (₹) <input v-model.number="payslipForm.tds_tax" type="number" min="0" class="pb-input" /></label>
                    <label>Other Deductions (₹) <input v-model.number="payslipForm.other_deductions" type="number" min="0" class="pb-input" /></label>
                </div>
                <button type="submit" class="pb-btn pb-btn-primary" :disabled="busy">
                    {{ busy ? 'Saving...' : 'Generate Payslip for Approval' }}
                </button>
            </form>

            <div class="pb-card pb-table-card">
                <h3>Payslip Approval &amp; Release Queue</h3>
                <table class="pb-table">
                    <thead><tr><th>Payslip</th><th>Employee</th><th>Gross / Ded</th><th>Net Pay</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="ps in payslips" :key="ps.id">
                            <td><strong>{{ ps.payslip_number }}</strong><div class="pb-muted">{{ String(ps.pay_month).padStart(2, '0') }}/{{ ps.pay_year }} · {{ ps.tax_regime.toUpperCase() }}</div></td>
                            <td>{{ ps.employee?.name }}</td>
                            <td>{{ fmtInr(ps.gross_pay) }}<div class="pb-muted">−{{ fmtInr(ps.total_deductions) }}</div></td>
                            <td><strong class="txt-ok">{{ fmtInr(ps.net_pay) }}</strong></td>
                            <td><span class="pb-pill" :class="'pb-pill-' + ps.status">{{ ps.status.replace('_', ' ') }}</span></td>
                            <td class="pb-actions-cell">
                                <button v-if="ps.status === 'pending_approval' || ps.status === 'draft'" type="button" class="pb-btn pb-btn-xs" :disabled="busy" @click="approvePayslip(ps)">Approve</button>
                                <button v-if="ps.status !== 'released'" type="button" class="pb-btn pb-btn-primary pb-btn-xs" :disabled="busy" @click="releasePayslip(ps)">Release to Portal</button>
                                <a v-if="org.slug" :href="`/org/${org.slug}/payslips/${ps.id}/print`" target="_blank" class="pb-btn pb-btn-xs">Print</a>
                            </td>
                        </tr>
                        <tr v-if="payslips.length === 0"><td colspan="6" class="pb-muted">No payslips generated yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 2: EXTRA EXPENSES APPROVAL -->
        <div v-else-if="subTab === 'expenses'" class="pb-card pb-table-card">
            <h3>Employee Extra Expenses &amp; Reimbursement Approvals</h3>
            <table class="pb-table">
                <thead><tr><th>Claim #</th><th>Employee</th><th>Title &amp; Category</th><th>Date</th><th>Amount</th><th>Status</th><th>Decision</th></tr></thead>
                <tbody>
                    <tr v-for="ex in expenses" :key="ex.id">
                        <td><code>{{ ex.claim_number }}</code></td>
                        <td>{{ ex.employee?.name }}</td>
                        <td><strong>{{ ex.title }}</strong><div class="pb-muted">{{ ex.category }} {{ ex.receipt_reference ? '· Ref: ' + ex.receipt_reference : '' }}</div></td>
                        <td>{{ ex.expense_date }}</td>
                        <td><strong>{{ fmtInr(ex.amount) }}</strong></td>
                        <td><span class="pb-pill" :class="'pb-pill-' + ex.status">{{ ex.status }}</span></td>
                        <td class="pb-actions-cell">
                            <button v-if="ex.status === 'pending'" type="button" class="pb-btn pb-btn-primary pb-btn-xs" :disabled="busy" @click="decideExpense(ex, 'approve')">Approve</button>
                            <button v-if="ex.status === 'pending'" type="button" class="pb-btn pb-btn-danger pb-btn-xs" :disabled="busy" @click="decideExpense(ex, 'reject')">Reject</button>
                            <button v-if="ex.status === 'approved'" type="button" class="pb-btn pb-btn-xs" :disabled="busy" @click="decideExpense(ex, 'reimburse')">Mark Reimbursed</button>
                        </td>
                    </tr>
                    <tr v-if="expenses.length === 0"><td colspan="7" class="pb-muted">No employee expense claims submitted yet.</td></tr>
                </tbody>
            </table>
        </div>

        <!-- TAB 3: HOLIDAY CALENDAR -->
        <div v-else-if="subTab === 'holidays'" class="pb-grid">
            <form class="pb-card pb-form" @submit.prevent="createHoliday">
                <h3>Add Organization Holiday</h3>
                <label>Holiday Name * <input v-model="holidayForm.name" required class="pb-input" placeholder="e.g., Republic Day / Diwali" /></label>
                <div class="pb-row-2">
                    <label>Date * <input v-model="holidayForm.holiday_date" type="date" required class="pb-input" /></label>
                    <label>Type
                        <select v-model="holidayForm.type" class="pb-input">
                            <option value="national">National</option>
                            <option value="regional">Regional</option>
                            <option value="company">Company</option>
                            <option value="optional">Optional</option>
                        </select>
                    </label>
                </div>
                <label>Location <input v-model="holidayForm.location" class="pb-input" placeholder="All Locations / Hyderabad" /></label>
                <button type="submit" class="pb-btn pb-btn-primary" :disabled="busy">Add to Calendar</button>
            </form>

            <div class="pb-card pb-table-card">
                <h3>Published Holiday Calendar</h3>
                <table class="pb-table">
                    <thead><tr><th>Date</th><th>Holiday</th><th>Type</th><th>Location</th><th>Action</th></tr></thead>
                    <tbody>
                        <tr v-for="h in holidays" :key="h.id">
                            <td><strong>{{ h.holiday_date }}</strong></td>
                            <td>{{ h.name }}</td>
                            <td><span class="pb-pill pb-pill-approved">{{ h.is_optional ? 'optional' : h.type }}</span></td>
                            <td>{{ h.location || 'All Locations' }}</td>
                            <td><button type="button" class="pb-btn pb-btn-danger pb-btn-xs" :disabled="busy" @click="removeHoliday(h)">Remove</button></td>
                        </tr>
                        <tr v-if="holidays.length === 0"><td colspan="5" class="pb-muted">No holidays added yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 4: INSURANCE ONBOARDING -->
        <div v-else class="pb-grid">
            <form class="pb-card pb-form" @submit.prevent="createInsurance">
                <h3>Enroll Employee Insurance</h3>
                <label>Employee
                    <select v-model="insuranceForm.user_id" required class="pb-input">
                        <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.email }})</option>
                    </select>
                </label>
                <div class="pb-row-2">
                    <label>Insurer / Provider * <input v-model="insuranceForm.provider_name" required class="pb-input" /></label>
                    <label>Policy Number <input v-model="insuranceForm.policy_number" class="pb-input" placeholder="POL-2026-8812" /></label>
                    <label>Plan Name * <input v-model="insuranceForm.plan_name" required class="pb-input" /></label>
                    <label>Coverage Type
                        <select v-model="insuranceForm.coverage_type" class="pb-input">
                            <option value="health">Health</option>
                            <option value="family_floater">Family Floater</option>
                            <option value="life">Term Life</option>
                            <option value="accidental">Accidental</option>
                        </select>
                    </label>
                    <label>Sum Insured (₹) <input v-model.number="insuranceForm.sum_insured" type="number" min="10000" required class="pb-input" /></label>
                    <label>Employer Premium (₹) <input v-model.number="insuranceForm.employer_premium" type="number" min="0" class="pb-input" /></label>
                </div>
                <button type="submit" class="pb-btn pb-btn-primary" :disabled="busy">Enroll Policy</button>
            </form>

            <div class="pb-card pb-table-card">
                <h3>Employee Insurance Register</h3>
                <table class="pb-table">
                    <thead><tr><th>Employee</th><th>Provider &amp; Plan</th><th>Policy #</th><th>Sum Insured</th><th>Status</th></tr></thead>
                    <tbody>
                        <tr v-for="ins in insurances" :key="ins.id">
                            <td>{{ ins.employee?.name }}</td>
                            <td><strong>{{ ins.provider_name }}</strong><div class="pb-muted">{{ ins.plan_name }}</div></td>
                            <td><code>{{ ins.policy_number || 'Pending' }}</code></td>
                            <td><strong>{{ fmtInr(ins.sum_insured) }}</strong></td>
                            <td><span class="pb-pill pb-pill-released">{{ ins.status }}</span></td>
                        </tr>
                        <tr v-if="insurances.length === 0"><td colspan="5" class="pb-muted">No insurance policies enrolled yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pb-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.pb-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.pb-title { margin: 0; font-family: 'Outfit', sans-serif; font-size: 24px; font-weight: 700; }
.pb-sub { margin: 4px 0 0; font-size: 13px; color: #475569; max-width: 680px; }
.pb-portal-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 10px 14px; }
.pb-portal-label { font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 4px; }
.pb-portal-row { display: flex; align-items: center; gap: 8px; }
.pb-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 10px; }
.pb-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.pb-kpi span { font-size: 11.5px; color: #64748b; font-weight: 600; }
.pb-kpi strong { font-family: 'Outfit', sans-serif; font-size: 19px; font-variant-numeric: tabular-nums; }
.txt-ok { color: #059669; }
.txt-warn { color: #d97706; }

.pb-tabs { display: flex; gap: 8px; flex-wrap: wrap; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; }
.pb-tabs button { padding: 8px 13px; border-radius: 9px; border: 1px solid #e2e8f0; background: #fff; font-size: 12.5px; font-weight: 600; color: #475569; cursor: pointer; }
.pb-tabs button.active { background: #059669; border-color: #059669; color: #fff; }

.pb-grid { display: grid; grid-template-columns: 380px 1fr; gap: 16px; align-items: start; }
@media (max-width: 1080px) { .pb-grid { grid-template-columns: 1fr; } }
.pb-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 13px; padding: 16px 18px; }
.pb-card h3 { margin: 0 0 12px; font-family: 'Outfit', sans-serif; font-size: 16px; font-weight: 700; }
.pb-form { display: flex; flex-direction: column; gap: 10px; }
.pb-form label { display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #334155; }
.pb-input { padding: 8px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; background: #fff; color: #0f172a; }
.pb-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.pb-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; }

.pb-table-card { overflow-x: auto; }
.pb-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.pb-table th { text-align: left; padding: 9px 10px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 11.5px; color: #475569; }
.pb-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.pb-muted { font-size: 11.5px; color: #64748b; }
.pb-actions-cell { display: flex; gap: 6px; flex-wrap: wrap; }
.pb-empty { background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 28px; text-align: center; color: #64748b; }

.pb-btn { padding: 8px 13px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; }
.pb-btn-primary { background: #059669; border-color: #059669; color: #fff; }
.pb-btn-danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.pb-btn-sm { padding: 5px 10px; font-size: 12px; }
.pb-btn-xs { padding: 4px 8px; font-size: 11.5px; }

.pb-pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; }
.pb-pill-released, .pb-pill-approved, .pb-pill-reimbursed { background: #ecfdf5; color: #047857; }
.pb-pill-pending, .pb-pill-pending_approval, .pb-pill-draft { background: #fffbeb; color: #b45309; }
.pb-pill-rejected { background: #fef2f2; color: #b91c1c; }
</style>
