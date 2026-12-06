<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const assets = ref([]);
const employees = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: 0, to: 0 });
const analytics = ref({ total_assets: 0, assigned_count: 0, in_stock_count: 0, maintenance_count: 0, total_book_value: 0, by_category: [] });

const search = ref('');
const category = ref('all');
const status = ref('all');
let searchTimer = null;

// Drawers
const createDrawer = ref(false);
const assignModalAsset = ref(null);
const ledgerAsset = ref(null);

const assetForm = ref({
    name: '',
    category: 'it_equipment',
    manufacturer: '',
    model_name: '',
    serial_number: '',
    purchase_cost: 65000,
    location: 'Hyderabad Office',
    condition: 'new',
});

const assignForm = ref({ employee_user_id: '', notes: '' });

const categories = [
    { value: 'it_equipment', label: 'IT Equipment' },
    { value: 'mobile_devices', label: 'Mobile Devices' },
    { value: 'office_equipment', label: 'Office Equipment' },
    { value: 'furniture', label: 'Furniture' },
    { value: 'network_equipment', label: 'Network Equipment' },
    { value: 'facilities', label: 'Facilities' },
    { value: 'software_assets', label: 'Software Assets' },
    { value: 'other', label: 'Other Assets' },
];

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

const loadAssets = async (page = 1) => {
    loading.value = true;
    try {
        const params = new URLSearchParams({ page: String(page), per_page: '20', category: category.value, status: status.value });
        if (search.value.trim()) params.set('search', search.value.trim());
        const res = await apiFetch(`/assets?${params.toString()}`);
        assets.value = res.data || [];
        meta.value = res.meta || meta.value;
        analytics.value = res.analytics || analytics.value;
        employees.value = res.employees || [];
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadAssets(1), 250);
};

const registerAsset = async () => {
    busy.value = true;
    try {
        await apiFetch('/assets', { method: 'POST', body: JSON.stringify(assetForm.value) });
        createDrawer.value = false;
        assetForm.value = { name: '', category: 'it_equipment', manufacturer: '', model_name: '', serial_number: '', purchase_cost: 65000, location: 'Hyderabad Office', condition: 'new' };
        emit('notify', { text: 'Asset registered with immutable ledger event.', type: 'success' });
        await loadAssets(1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const openAssign = (asset) => {
    assignModalAsset.value = asset;
    assignForm.value = { employee_user_id: employees.value[0]?.id || '', notes: '' };
};

const confirmAssign = async () => {
    if (!assignModalAsset.value) return;
    busy.value = true;
    try {
        await apiFetch(`/assets/${assignModalAsset.value.id}/assign`, { method: 'POST', body: JSON.stringify(assignForm.value) });
        assignModalAsset.value = null;
        emit('notify', { text: 'Asset allocated to employee and logged in audit ledger.', type: 'success' });
        await loadAssets(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const returnToStock = async (asset) => {
    busy.value = true;
    try {
        await apiFetch(`/assets/${asset.id}/return`, { method: 'POST', body: JSON.stringify({ notes: 'Returned to IT inventory.' }) });
        emit('notify', { text: `${asset.asset_code} returned to inventory.`, type: 'success' });
        await loadAssets(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const openLedger = async (asset) => {
    try {
        const res = await apiFetch(`/assets/${asset.id}`);
        ledgerAsset.value = res.data;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    }
};

const formatInr = (val) => `₹${Number(val || 0).toLocaleString('en-IN')}`;

onMounted(() => loadAssets(1));
</script>

<template>
    <div class="ast-wrap">
        <header class="page-head">
            <div>
                <h1>Company Asset Management &amp; Allocation</h1>
                <p class="sub">Traceable lifecycle from registration to employee allocation, return, and immutable audit ledger.</p>
            </div>
            <button type="button" class="btn-primary" @click="createDrawer = true">+ Register Asset</button>
        </header>

        <section class="stat-strip">
            <div class="stat-card"><span>Total Assets</span><strong>{{ analytics.total_assets }}</strong></div>
            <div class="stat-card"><span>Assigned to Employees</span><strong>{{ analytics.assigned_count }}</strong></div>
            <div class="stat-card"><span>Available In Stock</span><strong>{{ analytics.in_stock_count }}</strong></div>
            <div class="stat-card"><span>Net Book Value</span><strong>{{ formatInr(analytics.total_book_value) }}</strong></div>
        </section>

        <section class="toolbar">
            <input v-model="search" type="search" class="ctrl search" placeholder="Search asset code, name, serial, manufacturer..." @input="onSearch">
            <select v-model="category" class="ctrl" @change="loadAssets(1)">
                <option value="all">All Categories</option>
                <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
            <select v-model="status" class="ctrl" @change="loadAssets(1)">
                <option value="all">All Statuses</option>
                <option value="in_stock">In Stock</option>
                <option value="assigned">Assigned</option>
                <option value="under_maintenance">Under Maintenance</option>
                <option value="retired">Retired</option>
            </select>
        </section>

        <section class="panel">
            <div v-if="loading" class="empty">Loading company asset register...</div>
            <div v-else-if="assets.length === 0" class="empty">No assets registered yet. Click "+ Register Asset" or receive goods from Procurement.</div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Asset Code &amp; Name</th><th>Category</th><th>Assigned Employee</th><th>Book Value</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in assets" :key="a.id">
                            <td>
                                <code>{{ a.asset_code }}</code> <strong>{{ a.name }}</strong>
                                <div class="muted-xs">{{ a.manufacturer || '—' }} {{ a.model_name || '' }} · SN: {{ a.serial_number || 'N/A' }}</div>
                            </td>
                            <td class="muted-xs">{{ a.category.replaceAll('_', ' ') }}</td>
                            <td>
                                <span v-if="a.assignee"><strong>{{ a.assignee.name }}</strong><div class="muted-xs">{{ a.assignee.email }}</div></span>
                                <span v-else class="muted-xs">Unassigned (In Stock)</span>
                            </td>
                            <td><strong>{{ formatInr(a.current_book_value) }}</strong></td>
                            <td><span :class="['pill', a.status === 'assigned' ? 'emerald' : a.status === 'in_stock' ? 'slate' : 'amber']">{{ a.status.replaceAll('_', ' ') }}</span></td>
                            <td>
                                <div style="display: flex; gap: 6px;">
                                    <button v-if="a.status === 'in_stock'" type="button" class="btn-primary sm" @click="openAssign(a)">Assign</button>
                                    <button v-if="a.status === 'assigned'" type="button" class="btn-outline sm" :disabled="busy" @click="returnToStock(a)">Return</button>
                                    <button type="button" class="btn-outline sm" @click="openLedger(a)">Ledger</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Register Asset Drawer -->
        <div v-if="createDrawer" class="drawer-backdrop" @click.self="createDrawer = false">
            <aside class="drawer">
                <div class="drawer-head"><h2>Register Company Asset</h2><button type="button" class="btn-outline sm" @click="createDrawer = false">Close</button></div>
                <form class="drawer-body" @submit.prevent="registerAsset">
                    <div class="field"><label>Asset Name</label><input v-model="assetForm.name" required class="ctrl" placeholder="e.g. Dell Latitude 5440 Laptop"></div>
                    <div class="field-grid">
                        <div class="field">
                            <label>Category</label>
                            <select v-model="assetForm.category" class="ctrl">
                                <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
                            </select>
                        </div>
                        <div class="field"><label>Purchase Cost (INR)</label><input v-model.number="assetForm.purchase_cost" type="number" min="0" class="ctrl"></div>
                    </div>
                    <div class="field-grid">
                        <div class="field"><label>Manufacturer</label><input v-model="assetForm.manufacturer" class="ctrl" placeholder="Dell / Apple"></div>
                        <div class="field"><label>Serial Number</label><input v-model="assetForm.serial_number" class="ctrl"></div>
                    </div>
                    <div class="field"><label>Location</label><input v-model="assetForm.location" class="ctrl"></div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="createDrawer = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Register Asset</button>
                    </div>
                </form>
            </aside>
        </div>

        <!-- Assign Asset Drawer -->
        <div v-if="assignModalAsset" class="drawer-backdrop" @click.self="assignModalAsset = null">
            <aside class="drawer">
                <div class="drawer-head"><h2>Allocate {{ assignModalAsset.asset_code }}</h2><button type="button" class="btn-outline sm" @click="assignModalAsset = null">Close</button></div>
                <form class="drawer-body" @submit.prevent="confirmAssign">
                    <div class="field">
                        <label>Assign To Employee</label>
                        <select v-model="assignForm.employee_user_id" required class="ctrl">
                            <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.email }})</option>
                        </select>
                    </div>
                    <div class="field"><label>Handover Notes</label><textarea v-model="assignForm.notes" rows="2" class="ctrl" placeholder="Charger and bag included"></textarea></div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="assignModalAsset = null">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Confirm Allocation</button>
                    </div>
                </form>
            </aside>
        </div>

        <!-- Immutable Audit Ledger Drawer -->
        <div v-if="ledgerAsset" class="drawer-backdrop" @click.self="ledgerAsset = null">
            <aside class="drawer">
                <div class="drawer-head">
                    <div><h2>{{ ledgerAsset.asset_code }} — Lifecycle Ledger</h2><p class="sub">{{ ledgerAsset.name }}</p></div>
                    <button type="button" class="btn-outline sm" @click="ledgerAsset = null">Close</button>
                </div>
                <div class="drawer-body">
                    <ol class="ledger-list">
                        <li v-for="ev in ledgerAsset.events" :key="ev.id">
                            <strong>{{ ev.event_type }}</strong> ({{ ev.from_status || 'new' }} → {{ ev.to_status }})
                            <div class="muted-xs">{{ ev.notes }} · by {{ ev.actor?.name || 'System' }}</div>
                        </li>
                    </ol>
                </div>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.ast-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 22px; font-variant-numeric: tabular-nums; }
.toolbar { display: flex; gap: 10px; flex-wrap: wrap; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; }
.ctrl.search { flex: 1; min-width: 220px; }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 11px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-primary.sm { padding: 5px 10px; font-size: 12px; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.amber { background: #fef3c7; color: #92400e; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.empty { padding: 32px; text-align: center; color: #64748b; font-size: 13px; }
.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(500px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
.ledger-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 12px; }
.ledger-list li { border-left: 2px solid #059669; padding-left: 12px; font-size: 13px; text-transform: capitalize; }
</style>
