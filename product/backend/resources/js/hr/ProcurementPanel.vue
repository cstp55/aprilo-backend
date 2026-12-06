<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const orders = ref([]);
const vendors = ref([]);
const analytics = ref({ total_pos: 0, open_pos: 0, pending_commitment: 0, completed_spend: 0 });
const statusFilter = ref('all');

const poDrawer = ref(false);
const vendorDrawer = ref(false);
const poForm = ref({ title: '', asset_category: 'it_equipment', vendor_id: '', quantity: 1, unit_cost: 65000, justification: '' });
const vendorForm = ref({ name: '', category: 'it_hardware', contact_name: '', contact_email: '', gst_or_tax_id: '' });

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

const loadProcurement = async () => {
    loading.value = true;
    try {
        const res = await apiFetch(`/procurement?status=${statusFilter.value}`);
        orders.value = res.data || [];
        vendors.value = res.vendors || [];
        analytics.value = res.analytics || analytics.value;
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const createVendor = async () => {
    busy.value = true;
    try {
        await apiFetch('/procurement/vendors', { method: 'POST', body: JSON.stringify(vendorForm.value) });
        vendorDrawer.value = false;
        vendorForm.value = { name: '', category: 'it_hardware', contact_name: '', contact_email: '', gst_or_tax_id: '' };
        emit('notify', { text: 'Vendor registered.', type: 'success' });
        await loadProcurement();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const createOrder = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/procurement/orders', { method: 'POST', body: JSON.stringify(poForm.value) });
        poDrawer.value = false;
        poForm.value = { title: '', asset_category: 'it_equipment', vendor_id: '', quantity: 1, unit_cost: 65000, justification: '' };
        emit('notify', { text: `${res.data.po_number} created. ${res.inventory_check?.message || ''}`, type: 'success' });
        await loadProcurement();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const advanceOrder = async (po) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/procurement/orders/${po.id}/advance`, { method: 'POST' });
        const assetsMsg = res.registered_assets?.length ? ` Auto-registered assets: ${res.registered_assets.join(', ')}.` : '';
        emit('notify', { text: `${po.po_number} advanced to ${res.data.status.replaceAll('_', ' ')}.${assetsMsg}`, type: 'success' });
        await loadProcurement();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const nextActionLabel = (st) => ({
    requested: 'Approve Dept',
    dept_approved: 'Approve Budget',
    budget_approved: 'Issue PO',
    po_issued: 'Receive Goods & Register Asset',
    goods_received: 'Mark Completed',
}[st] || null);

const formatInr = (val) => `₹${Number(val || 0).toLocaleString('en-IN')}`;

onMounted(loadProcurement);
</script>

<template>
    <div class="proc-wrap">
        <header class="page-head">
            <div>
                <h1>Procurement &amp; Purchase Orders</h1>
                <p class="sub">Request → Inventory Check → Dept &amp; Budget Approval → PO Issue → Goods Receipt (auto-registers into Company Assets).</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn-outline" @click="vendorDrawer = true">+ Add Vendor</button>
                <button type="button" class="btn-primary" @click="poDrawer = true">+ New Purchase Request</button>
            </div>
        </header>

        <section class="stat-strip">
            <div class="stat-card"><span>Total POs</span><strong>{{ analytics.total_pos }}</strong></div>
            <div class="stat-card"><span>Open POs</span><strong>{{ analytics.open_pos }}</strong></div>
            <div class="stat-card"><span>Pending PO Exposure</span><strong>{{ formatInr(analytics.pending_commitment) }}</strong></div>
            <div class="stat-card"><span>Completed Spend</span><strong>{{ formatInr(analytics.completed_spend) }}</strong></div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Purchase Orders ({{ orders.length }})</h2>
                <select v-model="statusFilter" class="ctrl" @change="loadProcurement">
                    <option value="all">All Stages</option>
                    <option value="requested">Requested</option>
                    <option value="dept_approved">Dept Approved</option>
                    <option value="budget_approved">Budget Approved</option>
                    <option value="po_issued">PO Issued</option>
                    <option value="goods_received">Goods Received</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
            <div v-if="loading" class="empty">Loading procurement orders...</div>
            <div v-else-if="orders.length === 0" class="empty">No purchase orders yet. Click "+ New Purchase Request" to start.</div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>PO # &amp; Item</th><th>Vendor</th><th>Inventory Check</th><th>Total</th><th>Stage</th><th>Workflow Action</th></tr></thead>
                    <tbody>
                        <tr v-for="po in orders" :key="po.id">
                            <td><code>{{ po.po_number }}</code> <strong>{{ po.title }}</strong><div class="muted-xs">Qty: {{ po.quantity }} · {{ po.asset_category.replaceAll('_', ' ') }}</div></td>
                            <td class="muted-xs">{{ po.vendor?.name || 'TBD' }}</td>
                            <td>
                                <span :class="['pill', po.available_stock_at_request > 0 ? 'amber' : 'emerald']">
                                    {{ po.available_stock_at_request > 0 ? `${po.available_stock_at_request} in stock` : '0 in stock' }}
                                </span>
                            </td>
                            <td><strong>{{ formatInr(po.total_amount) }}</strong></td>
                            <td><span class="pill slate">{{ po.status.replaceAll('_', ' ') }}</span></td>
                            <td>
                                <button v-if="nextActionLabel(po.status)" type="button" class="btn-primary sm" :disabled="busy" @click="advanceOrder(po)">
                                    {{ nextActionLabel(po.status) }}
                                </button>
                                <span v-else class="muted-xs">Completed</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- New PO Drawer -->
        <div v-if="poDrawer" class="drawer-backdrop" @click.self="poDrawer = false">
            <aside class="drawer">
                <div class="drawer-head"><h2>New Purchase Request / PO</h2><button type="button" class="btn-outline sm" @click="poDrawer = false">Close</button></div>
                <form class="drawer-body" @submit.prevent="createOrder">
                    <div class="field"><label>Item / Asset Title</label><input v-model="poForm.title" required class="ctrl" placeholder="e.g. MacBook Pro 14 M3 for Java Team"></div>
                    <div class="field-grid">
                        <div class="field">
                            <label>Asset Category</label>
                            <select v-model="poForm.asset_category" class="ctrl">
                                <option value="it_equipment">IT Equipment</option>
                                <option value="mobile_devices">Mobile Devices</option>
                                <option value="office_equipment">Office Equipment</option>
                                <option value="furniture">Furniture</option>
                                <option value="software_assets">Software Assets</option>
                            </select>
                        </div>
                        <div class="field">
                            <label>Vendor</label>
                            <select v-model="poForm.vendor_id" class="ctrl">
                                <option value="">Select vendor</option>
                                <option v-for="v in vendors" :key="v.id" :value="v.id">{{ v.name }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="field-grid">
                        <div class="field"><label>Quantity</label><input v-model.number="poForm.quantity" type="number" min="1" required class="ctrl"></div>
                        <div class="field"><label>Unit Cost (INR)</label><input v-model.number="poForm.unit_cost" type="number" min="0" required class="ctrl"></div>
                    </div>
                    <div class="field"><label>Business Justification</label><textarea v-model="poForm.justification" rows="2" class="ctrl"></textarea></div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="poDrawer = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Submit Purchase Request</button>
                    </div>
                </form>
            </aside>
        </div>

        <!-- Add Vendor Drawer -->
        <div v-if="vendorDrawer" class="drawer-backdrop" @click.self="vendorDrawer = false">
            <aside class="drawer">
                <div class="drawer-head"><h2>Add Vendor</h2><button type="button" class="btn-outline sm" @click="vendorDrawer = false">Close</button></div>
                <form class="drawer-body" @submit.prevent="createVendor">
                    <div class="field"><label>Vendor Name</label><input v-model="vendorForm.name" required class="ctrl" placeholder="e.g. Deccan IT Distributors"></div>
                    <div class="field"><label>Contact Name</label><input v-model="vendorForm.contact_name" class="ctrl"></div>
                    <div class="field"><label>Contact Email</label><input v-model="vendorForm.contact_email" type="email" class="ctrl"></div>
                    <div class="field"><label>GST / Tax ID</label><input v-model="vendorForm.gst_or_tax_id" class="ctrl"></div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="vendorDrawer = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Save Vendor</button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.proc-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 22px; font-variant-numeric: tabular-nums; }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.panel-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #f1f5f9; }
.panel-head h2 { margin: 0; font-size: 15px; font-weight: 700; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; }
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
</style>
