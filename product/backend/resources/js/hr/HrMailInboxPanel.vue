<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify']);

const loading = ref(true);
const busy = ref(false);
const connection = ref(null);
const summary = ref({ today_total: 0, all_time_total: 0, unread_count: 0, urgent_today: 0, breakdown: [] });
const categories = ref({});
const jobs = ref([]);
const promoteJobId = ref('');
const messages = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0, from: 0, to: 0 });

const search = ref('');
const categoryFilter = ref('all');
const rangeFilter = ref('today');
let searchTimer = null;

// Drawers
const configDrawer = ref(false);
const activeMessage = ref(null);

const configForm = ref({
    provider: 'gmail_imap',
    email_address: '',
    imap_host: 'imap.gmail.com',
    imap_port: 993,
    encryption: 'ssl',
    username: '',
    password: '',
    mailbox_folder: 'INBOX',
});

const apiFetch = async (path, options = {}) => {
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrfToken },
        ...options,
    });
    const payload = await res.json().catch(() => ({}));
    if (!res.ok) {
        const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
        throw new Error(firstErr || payload.message || payload.data?.message || `Request failed (${res.status})`);
    }
    return payload;
};

const loadMail = async (page = 1) => {
    loading.value = true;
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: '20',
            category: categoryFilter.value,
            range: rangeFilter.value,
        });
        if (search.value.trim()) params.set('search', search.value.trim());

        const res = await apiFetch(`/mail?${params.toString()}`);
        connection.value = res.connection;
        summary.value = res.summary || summary.value;
        categories.value = res.categories || {};
        jobs.value = res.jobs || [];
        if (!promoteJobId.value && jobs.value.length > 0) {
            promoteJobId.value = jobs.value[0].id;
        }
        messages.value = res.data || [];
        meta.value = res.meta || meta.value;

        if (connection.value) {
            configForm.value.provider = connection.value.provider;
            configForm.value.email_address = connection.value.email_address;
            configForm.value.imap_host = connection.value.imap_host || '';
            configForm.value.imap_port = connection.value.imap_port || 993;
            configForm.value.encryption = connection.value.encryption || 'ssl';
            configForm.value.username = connection.value.username || '';
            configForm.value.mailbox_folder = connection.value.mailbox_folder || 'INBOX';
        }
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onProviderChange = () => {
    if (configForm.value.provider === 'gmail_imap') {
        configForm.value.imap_host = 'imap.gmail.com';
        configForm.value.imap_port = 993;
    } else if (configForm.value.provider === 'outlook_imap') {
        configForm.value.imap_host = 'outlook.office365.com';
        configForm.value.imap_port = 993;
    }
};

const saveConfig = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/mail/configure', { method: 'POST', body: JSON.stringify(configForm.value) });
        configForm.value.password = '';
        configDrawer.value = false;
        emit('notify', { text: res.message, type: 'success' });
        await loadMail(1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const approveRead = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/mail/approve-read', { method: 'POST' });
        emit('notify', { text: res.message, type: 'success' });
        await loadMail(1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const syncNow = async () => {
    busy.value = true;
    try {
        const res = await apiFetch('/mail/sync', { method: 'POST' });
        emit('notify', { text: res.data.message, type: 'success' });
        await loadMail(1);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const openMessage = async (msg) => {
    activeMessage.value = msg;
    if (!msg.is_read) {
        try {
            await apiFetch(`/mail/messages/${msg.id}`, { method: 'PATCH', body: JSON.stringify({ is_read: true }) });
            msg.is_read = true;
            summary.value.unread_count = Math.max(0, summary.value.unread_count - 1);
        } catch {
            // non-blocking
        }
    }
};

const updateTriage = async (msg, triageStatus) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/mail/messages/${msg.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ triage_status: triageStatus, is_read: true }),
        });
        activeMessage.value = res.data;
        emit('notify', { text: `Email marked as ${triageStatus}.`, type: 'success' });
        await loadMail(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const promoteToPipeline = async (msg) => {
    if (!promoteJobId.value) return;
    busy.value = true;
    try {
        const res = await apiFetch(`/mail/messages/${msg.id}/promote-candidate`, {
            method: 'POST',
            body: JSON.stringify({ job_posting_id: promoteJobId.value }),
        });
        emit('notify', { text: res.message, type: 'success' });
        activeMessage.value = null;
        await loadMail(meta.value.current_page);
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const onSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadMail(1), 250);
};

onMounted(() => loadMail(1));
</script>

<template>
    <div class="mail-wrap">
        <header class="page-head">
            <div>
                <h1>Secured HR Mail Inbox &amp; AI Triage</h1>
                <p class="sub">Connect your organization HR mailbox with encrypted credentials and explicit HR Read Approval. Automatically categorizes today's job, leave, onboarding, payroll, and asset emails.</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn-outline" @click="configDrawer = true">
                    {{ connection ? 'Mailbox Settings' : '+ Connect HR Mailbox' }}
                </button>
                <button
                    v-if="connection && connection.is_read_approved"
                    type="button"
                    class="btn-primary"
                    :disabled="busy"
                    @click="syncNow"
                >
                    {{ busy ? 'Syncing...' : 'Sync Live Mailbox' }}
                </button>
            </div>
        </header>

        <!-- Security & Explicit HR Read-Approval Banner -->
        <section v-if="connection && !connection.is_read_approved" class="consent-banner">
            <div>
                <strong>HR Read Approval Required Before Syncing {{ connection.email_address }}</strong>
                <p class="sub">Credentials are encrypted at rest (AES-256). Aprilo's triage engine will only read emails in read-only EXAMINE mode after an HR Admin explicitly grants approval below.</p>
            </div>
            <button type="button" class="btn-primary" :disabled="busy" @click="approveRead">Approve HR Mail Reading</button>
        </section>

        <section v-else-if="connection" class="conn-status-bar">
            <div>
                <strong>Connected Mailbox: {{ connection.email_address }}</strong>
                <span :class="['pill', connection.status === 'connected' ? 'emerald' : 'amber']" style="margin-left: 8px;">{{ connection.status }}</span>
                <div class="muted-xs" style="margin-top: 3px;">
                    Approved by {{ connection.approved_by_name || 'HR Admin' }} · Signed Inbound Webhook: <code>{{ connection.webhook_url }}</code>
                </div>
                <div v-if="connection.last_error" class="err-xs">{{ connection.last_error }}</div>
            </div>
        </section>

        <!-- Today's Mail Summary KPIs -->
        <section class="stat-strip">
            <div class="stat-card"><span>Today's Emails</span><strong>{{ summary.today_total }}</strong></div>
            <div class="stat-card"><span>Unread</span><strong>{{ summary.unread_count }}</strong></div>
            <div class="stat-card"><span>Urgent Today</span><strong>{{ summary.urgent_today }}</strong></div>
            <div class="stat-card"><span>All-Time Categorized</span><strong>{{ summary.all_time_total }}</strong></div>
        </section>

        <!-- Category Triage Breakdown Cards -->
        <section class="cat-grid">
            <button
                v-for="item in summary.breakdown"
                :key="item.category"
                type="button"
                :class="['cat-card', { active: categoryFilter === item.category }]"
                @click="categoryFilter = (categoryFilter === item.category ? 'all' : item.category); loadMail(1)"
            >
                <span class="cat-lbl">{{ item.label }}</span>
                <div class="cat-nums">
                    <strong>{{ item.today_count }}</strong>
                    <span class="muted-xs">today · {{ item.total_count }} total</span>
                </div>
            </button>
        </section>

        <!-- Filter & Search Bar -->
        <section class="toolbar">
            <input v-model="search" type="search" class="ctrl search" placeholder="Search sender, subject, or content..." @input="onSearch">
            <select v-model="rangeFilter" class="ctrl" @change="loadMail(1)">
                <option value="today">Today Only</option>
                <option value="7d">Last 7 Days</option>
                <option value="all">All Time</option>
            </select>
            <select v-model="categoryFilter" class="ctrl" @change="loadMail(1)">
                <option value="all">All Categories</option>
                <option v-for="(lbl, key) in categories" :key="key" :value="key">{{ lbl }}</option>
            </select>
        </section>

        <!-- Paginated Inbox Table -->
        <section class="panel">
            <div v-if="loading" class="empty">Loading HR mailbox...</div>
            <div v-else-if="messages.length === 0" class="empty">
                No emails found for this filter. {{ !connection ? 'Click "+ Connect HR Mailbox" to connect your organization HR email.' : 'Sync your mailbox or send emails to your signed inbound webhook.' }}
            </div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Sender</th><th>Subject &amp; AI Summary</th><th>Category</th><th>Priority</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in messages" :key="m.id" :class="['clickable-row', { unread: !m.is_read }]" @click="openMessage(m)">
                            <td>
                                <strong>{{ m.from_name || m.from_email }}</strong>
                                <div class="muted-xs">{{ m.from_email }}</div>
                            </td>
                            <td>
                                <strong>{{ m.subject }}</strong>
                                <div class="muted-xs">{{ m.body_preview || m.ai_summary }}</div>
                            </td>
                            <td><span class="pill slate">{{ categories[m.category] || m.category }}</span></td>
                            <td><span :class="['pill', m.priority === 'urgent' ? 'red' : m.priority === 'high' ? 'amber' : 'slate']">{{ m.priority }}</span></td>
                            <td><span :class="['pill', m.triage_status === 'actioned' ? 'emerald' : 'amber']">{{ m.triage_status }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Configure Mailbox Slide-Over Drawer -->
        <div v-if="configDrawer" class="drawer-backdrop" @click.self="configDrawer = false">
            <aside class="drawer">
                <div class="drawer-head">
                    <div><h2>Connect Organization HR Mailbox</h2><p class="sub">Credentials are encrypted at rest and never exposed in API responses.</p></div>
                    <button type="button" class="btn-outline sm" @click="configDrawer = false">Close</button>
                </div>
                <form class="drawer-body" @submit.prevent="saveConfig">
                    <div class="field">
                        <label>Connection Mode</label>
                        <select v-model="configForm.provider" class="ctrl" @change="onProviderChange">
                            <option value="gmail_imap">Google Workspace / Gmail (IMAP + App Password)</option>
                            <option value="outlook_imap">Microsoft 365 / Outlook (IMAP)</option>
                            <option value="imap">Custom Company IMAP Server</option>
                            <option value="inbound_webhook">Signed Inbound Email Webhook (SendGrid / Mailgun / Apps Script)</option>
                        </select>
                    </div>
                    <div class="field"><label>Organization HR Email Address</label><input v-model="configForm.email_address" type="email" required class="ctrl" placeholder="hr@yourcompany.com"></div>
                    <template v-if="configForm.provider !== 'inbound_webhook'">
                        <div class="field-grid">
                            <div class="field"><label>IMAP Host</label><input v-model="configForm.imap_host" required class="ctrl" placeholder="imap.gmail.com"></div>
                            <div class="field"><label>Port</label><input v-model.number="configForm.imap_port" type="number" required class="ctrl"></div>
                        </div>
                        <div class="field"><label>IMAP Username</label><input v-model="configForm.username" class="ctrl" placeholder="hr@yourcompany.com"></div>
                        <div class="field">
                            <label>App Password (Encrypted at Rest)</label>
                            <input v-model="configForm.password" type="password" class="ctrl" :placeholder="connection?.has_credentials ? '•••••••• (Leave blank to keep existing)' : 'Enter 16-char App Password'">
                        </div>
                    </template>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="configDrawer = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Save Encrypted Config</button>
                    </div>
                </form>
            </aside>
        </div>

        <!-- Email Reader Slide-Over Drawer -->
        <div v-if="activeMessage" class="drawer-backdrop" @click.self="activeMessage = null">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>{{ activeMessage.subject }}</h2>
                        <p class="sub">From: {{ activeMessage.from_name || '' }} &lt;{{ activeMessage.from_email }}&gt;</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="activeMessage = null">Close</button>
                </div>
                <div class="drawer-body">
                    <div class="ai-triage-box">
                        <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 6px;">
                            <span class="pill emerald">{{ categories[activeMessage.category] || activeMessage.category }}</span>
                            <span class="pill slate">Priority: {{ activeMessage.priority }}</span>
                            <span class="muted-xs">Confidence: {{ Math.round((activeMessage.classification_confidence || 0.85) * 100) }}%</span>
                        </div>
                        <div style="font-size: 13px;"><strong>Suggested Next Action:</strong> {{ activeMessage.suggested_action }}</div>
                    </div>

                    <div class="mail-body-box">{{ activeMessage.body_text || activeMessage.body_preview }}</div>

                    <!-- 1-Click Promote Candidate Email to Candidate Pipeline with AI Evaluation -->
                    <div v-if="jobs.length > 0" class="ai-triage-box">
                        <div style="font-size: 12.5px; font-weight: 700; margin-bottom: 6px;">Promote Sender to Candidate Pipeline &amp; AI Evaluate</div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <select v-model="promoteJobId" class="ctrl" style="flex: 1;">
                                <option v-for="j in jobs" :key="j.id" :value="j.id">{{ j.title }}</option>
                            </select>
                            <button type="button" class="btn-primary sm" :disabled="busy" @click="promoteToPipeline(activeMessage)">
                                Add &amp; AI Evaluate
                            </button>
                        </div>
                    </div>

                    <div class="drawer-foot">
                        <button type="button" class="btn-outline sm" :disabled="busy" @click="updateTriage(activeMessage, 'reviewed')">Mark Reviewed</button>
                        <button type="button" class="btn-primary sm" :disabled="busy" @click="updateTriage(activeMessage, 'actioned')">Mark Actioned</button>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.mail-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.consent-banner { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
.conn-status-bar { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px; padding: 12px 16px; font-size: 13px; }
.stat-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
.stat-card span { font-size: 12px; color: #64748b; font-weight: 600; }
.stat-card strong { font-size: 22px; font-variant-numeric: tabular-nums; }
.cat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr)); gap: 10px; }
.cat-card { text-align: left; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 9px; padding: 11px 13px; cursor: pointer; display: flex; flex-direction: column; gap: 4px; }
.cat-card.active { border-color: #059669; background: #ecfdf5; }
.cat-lbl { font-size: 12px; font-weight: 600; color: #334155; }
.cat-nums { display: flex; align-items: baseline; gap: 6px; }
.cat-nums strong { font-size: 18px; color: #0f172a; }
.toolbar { display: flex; gap: 10px; flex-wrap: wrap; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; }
.ctrl.search { flex: 1; min-width: 220px; }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 11px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; }
.clickable-row { cursor: pointer; }
.clickable-row:hover { background: #f8fafc; }
.clickable-row.unread { background: #f0fdf4; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-primary.sm { padding: 6px 12px; font-size: 12px; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.amber { background: #fef3c7; color: #92400e; }
.pill.red { background: #fee2e2; color: #991b1b; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.err-xs { font-size: 11.5px; color: #b91c1c; margin-top: 4px; }
.empty { padding: 32px; text-align: center; color: #64748b; font-size: 13px; }
.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(560px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 16px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.field-grid { display: grid; grid-template-columns: 1fr 120px; gap: 12px; }
.ai-triage-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; }
.mail-body-box { white-space: pre-wrap; font-size: 13px; line-height: 1.6; color: #1e293b; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
