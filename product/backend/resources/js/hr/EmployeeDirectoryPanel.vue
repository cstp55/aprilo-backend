<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const employees = ref([]);
const departments = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: 0, to: 0 });
const analytics = ref({ total: 0, active: 0, by_department: [], by_work_mode: [], by_status: [] });

// Big-Data Filter Controls
const search = ref('');
const departmentId = ref('all');
const workMode = ref('all');
const employmentStatus = ref('all');
const perPage = ref(20);
let searchTimer = null;

// Slide-Over Drawer for Adding Employee (Zero inline CRUD form stacked above table)
const drawerOpen = ref(false);
const empForm = ref({
    name: '',
    email: '',
    password: '',
    department_id: '',
    designation: '',
    employment_type: 'full_time',
    work_mode: 'hybrid',
    work_location: 'Hyderabad',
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

const loadDirectory = async (page = 1) => {
    loading.value = true;
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: String(perPage.value),
            department_id: departmentId.value,
            work_mode: workMode.value,
            employment_status: employmentStatus.value,
        });
        if (search.value.trim()) params.set('search', search.value.trim());

        const res = await apiFetch(`/employees-directory?${params.toString()}`);
        employees.value = res.data || [];
        meta.value = res.meta || meta.value;
        departments.value = res.departments || [];
        analytics.value = res.analytics || analytics.value;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadDirectory(1), 250);
};

const resetFilters = () => {
    search.value = '';
    departmentId.value = 'all';
    workMode.value = 'all';
    employmentStatus.value = 'all';
    loadDirectory(1);
};

const addEmployee = async () => {
    busy.value = true;
    try {
        await apiFetch('/employees', {
            method: 'POST',
            body: JSON.stringify(empForm.value),
        });
        drawerOpen.value = false;
        empForm.value = { name: '', email: '', password: '', department_id: '', designation: '', employment_type: 'full_time', work_mode: 'hybrid', work_location: 'Hyderabad' };
        emit('notify', { text: 'Employee added to directory.', type: 'success' });
        await loadDirectory(1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const maxDept = computed(() => Math.max(1, ...(analytics.value.by_department || []).map((d) => Number(d.count || 0))));

onMounted(() => loadDirectory(1));
</script>

<template>
    <div class="dir-wrap">
        <header class="page-head">
            <div>
                <h1>Employees Directory</h1>
                <p class="sub">Server-side paginated workforce directory with live department analytics — built to scale to 5,000+ employees.</p>
            </div>
            <button type="button" class="btn-primary" @click="drawerOpen = true">+ Add Employee</button>
        </header>

        <!-- Workforce Analytics Strip (Real SQL Aggregations) -->
        <section class="analytics-grid">
            <div class="panel">
                <div class="panel-head"><h2>Department Headcount Distribution</h2><span class="muted-xs">{{ analytics.total }} total · {{ analytics.active }} active</span></div>
                <div class="panel-body">
                    <div v-if="analytics.by_department.length === 0" class="muted-xs">No department data yet.</div>
                    <div v-else class="bars">
                        <div v-for="d in analytics.by_department.slice(0, 6)" :key="d.label" class="bar-row">
                            <span class="bar-label">{{ d.label }}</span>
                            <div class="bar-track"><div class="bar-fill emerald" :style="{ width: `${Math.max(4, Math.round((d.count / maxDept) * 100))}%` }"></div></div>
                            <strong class="bar-val">{{ d.count }}</strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head"><h2>Work Mode Split</h2><span class="muted-xs">Organization-wide</span></div>
                <div class="panel-body">
                    <div class="mode-cards">
                        <div v-for="m in analytics.by_work_mode" :key="m.label" class="mode-box">
                            <span class="mode-label">{{ m.label }}</span>
                            <strong class="mode-val">{{ m.count }}</strong>
                            <span class="muted-xs">{{ analytics.total > 0 ? Math.round((m.count / analytics.total) * 100) : 0 }}%</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Search & Multi-Facet Filter Bar -->
        <section class="toolbar">
            <input v-model="search" type="search" class="ctrl search" placeholder="Search by name, email, designation, or location..." @input="onSearchInput">
            <select v-model="departmentId" class="ctrl" @change="loadDirectory(1)">
                <option value="all">All Departments</option>
                <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
            <select v-model="workMode" class="ctrl" @change="loadDirectory(1)">
                <option value="all">All Work Modes</option>
                <option value="hybrid">Hybrid</option>
                <option value="onsite">Onsite</option>
                <option value="remote">Remote</option>
            </select>
            <select v-model="employmentStatus" class="ctrl" @change="loadDirectory(1)">
                <option value="all">All Statuses</option>
                <option value="active">Active</option>
                <option value="probation">Probation</option>
                <option value="notice_period">Notice Period</option>
                <option value="exited">Exited</option>
            </select>
            <select v-model.number="perPage" class="ctrl" @change="loadDirectory(1)">
                <option :value="20">20 / page</option>
                <option :value="50">50 / page</option>
                <option :value="100">100 / page</option>
            </select>
            <button type="button" class="btn-outline sm" @click="resetFilters">Reset</button>
        </section>

        <!-- Paginated Enterprise Data Table -->
        <section class="panel">
            <div v-if="loading" class="empty">Loading employee records...</div>
            <div v-else-if="employees.length === 0" class="empty">No employees match your current filters.</div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department &amp; Designation</th>
                            <th>Work Mode &amp; Location</th>
                            <th>Joined</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="emp in employees" :key="emp.id">
                            <td>
                                <strong>{{ emp.name }}</strong>
                                <div class="muted-xs">{{ emp.email }}</div>
                            </td>
                            <td>
                                <div>{{ emp.designation }}</div>
                                <div class="muted-xs">{{ emp.department }}</div>
                            </td>
                            <td>
                                <span class="pill slate">{{ emp.work_mode }}</span>
                                <span class="muted-xs" style="margin-left: 6px;">{{ emp.work_location }}</span>
                            </td>
                            <td class="muted-xs">{{ emp.joining_date || '—' }}</td>
                            <td><span :class="['pill', emp.employment_status === 'active' ? 'emerald' : 'amber']">{{ emp.employment_status }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <footer v-if="meta.total > 0" class="pager">
                <span class="muted-xs">Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }} employees</span>
                <div class="pager-btns">
                    <button type="button" class="btn-outline sm" :disabled="meta.current_page <= 1" @click="loadDirectory(meta.current_page - 1)">Previous</button>
                    <span class="muted-xs">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
                    <button type="button" class="btn-outline sm" :disabled="meta.current_page >= meta.last_page" @click="loadDirectory(meta.current_page + 1)">Next</button>
                </div>
            </footer>
        </section>

        <!-- Slide-Over Drawer: Add Employee -->
        <div v-if="drawerOpen" class="drawer-backdrop" @click.self="drawerOpen = false">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>Add Employee</h2>
                        <p class="sub">Creates an organization account and HR profile.</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="drawerOpen = false">Close</button>
                </div>
                <form class="drawer-body" @submit.prevent="addEmployee">
                    <div class="field"><label>Full Name</label><input v-model="empForm.name" required class="ctrl"></div>
                    <div class="field"><label>Work Email</label><input v-model="empForm.email" type="email" required class="ctrl"></div>
                    <div class="field"><label>Temporary Password</label><input v-model="empForm.password" type="password" required minlength="8" class="ctrl"></div>
                    <div class="field">
                        <label>Department</label>
                        <select v-model="empForm.department_id" class="ctrl">
                            <option value="">Select department</option>
                            <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div class="field"><label>Designation</label><input v-model="empForm.designation" required class="ctrl" placeholder="e.g. Senior Java Engineer"></div>
                    <div class="field-grid">
                        <div class="field">
                            <label>Work Mode</label>
                            <select v-model="empForm.work_mode" class="ctrl">
                                <option value="hybrid">Hybrid</option>
                                <option value="onsite">Onsite</option>
                                <option value="remote">Remote</option>
                            </select>
                        </div>
                        <div class="field"><label>Location</label><input v-model="empForm.work_location" class="ctrl"></div>
                    </div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="drawerOpen = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">{{ busy ? 'Adding...' : 'Add Employee' }}</button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.dir-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.analytics-grid { display: grid; grid-template-columns: 1.4fr 1fr; gap: 16px; }
@media (max-width: 960px) { .analytics-grid { grid-template-columns: 1fr; } }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.panel-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; }
.panel-head h2 { margin: 0; font-size: 14px; font-weight: 700; }
.panel-body { padding: 14px 16px; }
.bars { display: flex; flex-direction: column; gap: 9px; }
.bar-row { display: grid; grid-template-columns: 140px 1fr 40px; align-items: center; gap: 10px; font-size: 12.5px; }
.bar-label { color: #334155; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bar-track { height: 9px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
.bar-fill.emerald { height: 100%; background: #059669; border-radius: 999px; }
.bar-val { text-align: right; font-variant-numeric: tabular-nums; }
.mode-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(90px, 1fr)); gap: 10px; }
.mode-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; display: flex; flex-direction: column; gap: 2px; }
.mode-label { font-size: 12px; color: #475569; text-transform: capitalize; }
.mode-val { font-size: 20px; font-variant-numeric: tabular-nums; }

.toolbar { display: flex; gap: 10px; flex-wrap: wrap; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; color: #0f172a; }
.ctrl.search { flex: 1; min-width: 220px; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }

.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 11px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.amber { background: #fef3c7; color: #92400e; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.empty { padding: 32px; text-align: center; color: #64748b; font-size: 13px; }
.pager { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid #f1f5f9; }
.pager-btns { display: flex; align-items: center; gap: 10px; }

.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(480px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; box-shadow: -8px 0 28px rgba(15, 23, 42, 0.16); }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
