<script setup>
import { ref, onMounted } from 'vue';

const props = defineProps({
    apiBase: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['notify', 'updated']);

const loading = ref(true);
const busy = ref(false);
const settings = ref({});
const roles = ref([]);
const permissions = ref([]);
const connectors = ref([]);

const logoFile = ref(null);
const roleDrawerOpen = ref(false);
const roleForm = ref({ name: '', description: '', permission_slugs: ['hr.dashboard.view'] });

const apiFetch = async (path, options = {}) => {
    const isForm = options.body instanceof FormData;
    const res = await fetch(`${props.apiBase}${path}`, {
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': props.csrfToken,
            ...(isForm ? {} : { 'Content-Type': 'application/json' }),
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

const loadSettings = async () => {
    loading.value = true;
    try {
        const res = await apiFetch('/settings');
        settings.value = res.data || {};
        roles.value = res.roles || [];
        permissions.value = res.available_permissions || [];
        connectors.value = res.connectors || [];
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        loading.value = false;
    }
};

const onLogoSelected = (e) => {
    logoFile.value = e.target.files?.[0] || null;
};

const saveBranding = async () => {
    busy.value = true;
    try {
        const fd = new FormData();
        fd.append('company_display_name', settings.value.company_display_name || '');
        fd.append('company_tagline', settings.value.company_tagline || '');
        fd.append('primary_color', settings.value.primary_color || '#059669');
        fd.append('secondary_color', settings.value.secondary_color || '#0f172a');
        fd.append('signatory_name', settings.value.signatory_name || '');
        fd.append('signatory_title', settings.value.signatory_title || '');
        fd.append('company_address', settings.value.company_address || '');
        fd.append('registration_number', settings.value.registration_number || '');
        if (logoFile.value) {
            fd.append('logo', logoFile.value);
        }

        const res = await apiFetch('/settings/branding', { method: 'POST', body: fd });
        settings.value = res.data;
        logoFile.value = null;
        emit('updated', res.data);
        emit('notify', { text: 'Company branding saved. Offer letters and ID cards will use these settings.', type: 'success' });
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const createRole = async () => {
    busy.value = true;
    try {
        await apiFetch('/settings/roles', {
            method: 'POST',
            body: JSON.stringify(roleForm.value),
        });
        roleDrawerOpen.value = false;
        roleForm.value = { name: '', description: '', permission_slugs: ['hr.dashboard.view'] };
        emit('notify', { text: 'Custom HR desk role created.', type: 'success' });
        await loadSettings();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

const testConnector = async (conn) => {
    busy.value = true;
    try {
        const res = await apiFetch(`/sources/${conn.id}/test`, { method: 'POST' });
        emit('notify', { text: res.data.message, type: res.data.ok ? 'success' : 'error' });
        await loadSettings();
    } catch (e) {
        emit('notify', { text: e.message, type: 'error' });
    } finally {
        busy.value = false;
    }
};

onMounted(loadSettings);
</script>

<template>
    <div class="set-wrap">
        <header class="page-head">
            <div>
                <h1>HR Organization Settings, Branding &amp; Roles</h1>
                <p class="sub">Configure your company logo, colors, offer letter &amp; ID card identity, custom HR desk roles, platform connectors, and subscription status.</p>
            </div>
            <button type="button" class="btn-primary" @click="roleDrawerOpen = true">+ Create HR Role</button>
        </header>

        <div v-if="loading" class="empty">Loading organization settings...</div>

        <template v-else>
            <!-- 1. BRANDING & DOCUMENT IDENTITY -->
            <section class="two-col">
                <form class="panel" @submit.prevent="saveBranding">
                    <div class="panel-head">
                        <h2>Company Branding &amp; Letterhead</h2>
                        <button type="submit" class="btn-primary sm" :disabled="busy">{{ busy ? 'Saving...' : 'Save Branding' }}</button>
                    </div>
                    <div class="panel-body form-stack">
                        <div class="field-grid">
                            <div class="field"><label>Company Display Name</label><input v-model="settings.company_display_name" class="ctrl" placeholder="e.g. NovaTech Solutions Pvt. Ltd."></div>
                            <div class="field"><label>Tagline</label><input v-model="settings.company_tagline" class="ctrl" placeholder="e.g. Engineering the Future"></div>
                        </div>
                        <div class="field-grid">
                            <div class="field">
                                <label>Primary Brand Color</label>
                                <div class="color-row">
                                    <input v-model="settings.primary_color" type="color" class="color-pick">
                                    <input v-model="settings.primary_color" class="ctrl">
                                </div>
                            </div>
                            <div class="field">
                                <label>Secondary Color</label>
                                <div class="color-row">
                                    <input v-model="settings.secondary_color" type="color" class="color-pick">
                                    <input v-model="settings.secondary_color" class="ctrl">
                                </div>
                            </div>
                        </div>
                        <div class="field-grid">
                            <div class="field"><label>Authorized Signatory Name</label><input v-model="settings.signatory_name" class="ctrl" placeholder="e.g. Meera Nair"></div>
                            <div class="field"><label>Signatory Title</label><input v-model="settings.signatory_title" class="ctrl" placeholder="e.g. Head of People Operations"></div>
                        </div>
                        <div class="field-grid">
                            <div class="field"><label>Office Address</label><input v-model="settings.company_address" class="ctrl" placeholder="HITEC City, Hyderabad"></div>
                            <div class="field"><label>Registration / Udyam / GST ID</label><input v-model="settings.registration_number" class="ctrl" placeholder="UDYAM-..."></div>
                        </div>
                        <div class="field">
                            <label>Company Logo (PNG / JPG / SVG, max 2 MB)</label>
                            <input type="file" accept="image/*" class="ctrl" @change="onLogoSelected">
                        </div>
                    </div>
                </form>

                <!-- Live Brand Preview for Offer Letter & ID Card -->
                <div class="panel">
                    <div class="panel-head"><h2>Live Document &amp; ID Card Brand Preview</h2></div>
                    <div class="panel-body form-stack">
                        <div class="brand-preview" :style="{ borderTop: `5px solid ${settings.primary_color || '#059669'}` }">
                            <div class="bp-top">
                                <img v-if="settings.logo_url" :src="settings.logo_url" alt="Company Logo" class="bp-logo">
                                <div v-else class="bp-monogram" :style="{ background: settings.primary_color || '#059669' }">
                                    {{ (settings.company_display_name || 'CO').slice(0, 2).toUpperCase() }}
                                </div>
                                <div>
                                    <strong :style="{ color: settings.secondary_color || '#0f172a' }">{{ settings.company_display_name || 'Your Company Name' }}</strong>
                                    <div class="muted-xs">{{ settings.company_tagline || 'Company tagline appears on offer letters & ID cards' }}</div>
                                </div>
                            </div>
                            <div class="bp-body">
                                <div class="muted-xs">OFFER OF EMPLOYMENT · {{ settings.registration_number || 'REG-ID' }}</div>
                                <div style="font-size: 13px; margin-top: 6px;">Signed by <strong>{{ settings.signatory_name || 'Authorized Signatory' }}</strong> ({{ settings.signatory_title || 'HR Lead' }})</div>
                                <div class="muted-xs" style="margin-top: 4px;">{{ settings.company_address || 'Registered office address' }}</div>
                            </div>
                        </div>

                        <!-- Subscription & Demo Status Box -->
                        <div class="sub-box">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <strong>Subscription &amp; Demo License</strong>
                                <span :class="['pill', settings.is_demo_expired ? 'red' : 'emerald']">{{ (settings.subscription_status || 'active').replaceAll('_', ' ') }}</span>
                            </div>
                            <div class="muted-xs" style="margin-top: 6px;">
                                Demo Expiry: <strong>{{ settings.demo_expires_at ? new Date(settings.demo_expires_at).toLocaleDateString() : 'Active Licensed Plan' }}</strong>
                            </div>
                            <div v-if="settings.super_admin_response_message" class="sa-note">
                                <strong>Aprilo Super Admin Message:</strong> {{ settings.super_admin_response_message }}
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. HR DESK ROLES & ACCESS CONTROL -->
            <section class="panel">
                <div class="panel-head">
                    <div>
                        <h2>HR Desk Roles &amp; Permissions ({{ roles.length }})</h2>
                        <p class="sub">Delegate specific modules like IT Asset Management, Procurement, or Recruitment without exposing full admin access.</p>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Role</th><th>Description</th><th>Assigned Permissions</th></tr></thead>
                        <tbody>
                            <tr v-for="r in roles" :key="r.id">
                                <td><strong>{{ r.name }}</strong><div class="muted-xs"><code>{{ r.slug }}</code></div></td>
                                <td class="muted-xs">{{ r.description || '—' }}</td>
                                <td>
                                    <div class="chip-wrap">
                                        <span v-for="p in (r.permissions || []).slice(0, 6)" :key="p.id" class="pill slate">{{ p.slug }}</span>
                                        <span v-if="(r.permissions || []).length > 6" class="muted-xs">+{{ r.permissions.length - 6 }} more</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- 3. PLATFORM & CONNECTOR SETTINGS -->
            <section class="panel">
                <div class="panel-head">
                    <div>
                        <h2>Recruitment &amp; Platform Connectors</h2>
                        <p class="sub">External portals remain honestly marked Not Configured until partner OAuth/API credentials are connected.</p>
                    </div>
                </div>
                <div class="panel-body conn-grid">
                    <div v-for="c in connectors" :key="c.id" class="conn-card">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                            <strong>{{ c.display_name }}</strong>
                            <span :class="['pill', c.status === 'active' ? 'emerald' : 'slate']">{{ c.status.replaceAll('_', ' ') }}</span>
                        </div>
                        <div class="muted-xs" style="margin: 6px 0;">Type: {{ c.provider_type }} · {{ c.is_demo ? 'Sandbox Demo' : 'Production Connector' }}</div>
                        <div v-if="c.last_error" class="err-xs">{{ c.last_error }}</div>
                        <button type="button" class="btn-outline sm" style="margin-top: 8px;" :disabled="busy" @click="testConnector(c)">Test Connection</button>
                    </div>
                </div>
            </section>
        </template>

        <!-- SLIDE-OVER DRAWER: CREATE CUSTOM HR ROLE -->
        <div v-if="roleDrawerOpen" class="drawer-backdrop" @click.self="roleDrawerOpen = false">
            <aside class="drawer">
                <div class="drawer-head">
                    <div>
                        <h2>Create Custom HR Desk Role</h2>
                        <p class="sub">Examples: IT Asset Manager, Procurement Officer, Recruitment Coordinator.</p>
                    </div>
                    <button type="button" class="btn-outline sm" @click="roleDrawerOpen = false">Close</button>
                </div>
                <form class="drawer-body" @submit.prevent="createRole">
                    <div class="field"><label>Role Name</label><input v-model="roleForm.name" required class="ctrl" placeholder="e.g. IT Asset Manager"></div>
                    <div class="field"><label>Description</label><input v-model="roleForm.description" class="ctrl" placeholder="Manages company laptops, asset allocation, and maintenance"></div>
                    <div class="field">
                        <label>Permissions ({{ roleForm.permission_slugs.length }} selected)</label>
                        <div class="perm-box">
                            <label v-for="p in permissions" :key="p.id" class="perm-item">
                                <input v-model="roleForm.permission_slugs" type="checkbox" :value="p.slug">
                                <span><strong>{{ p.name }}</strong> <span class="muted-xs">({{ p.slug }})</span></span>
                            </label>
                        </div>
                    </div>
                    <div class="drawer-foot">
                        <button type="button" class="btn-outline" @click="roleDrawerOpen = false">Cancel</button>
                        <button type="submit" class="btn-primary" :disabled="busy">Create Role</button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.set-wrap { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.page-head h1 { margin: 0; font-size: 22px; font-weight: 700; }
.sub { margin: 4px 0 0; font-size: 13px; color: #475569; }
.two-col { display: grid; grid-template-columns: 1.3fr 1fr; gap: 16px; }
@media (max-width: 960px) { .two-col { grid-template-columns: 1fr; } }
.panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.panel-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #f1f5f9; }
.panel-head h2 { margin: 0; font-size: 15px; font-weight: 700; }
.panel-body { padding: 16px 18px; }
.form-stack { display: flex; flex-direction: column; gap: 12px; }
.field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label { font-size: 12px; font-weight: 600; color: #334155; }
.ctrl { border: 1px solid #cbd5e1; border-radius: 7px; padding: 7px 10px; font-size: 13px; background: #ffffff; width: 100%; }
.color-row { display: flex; gap: 8px; align-items: center; }
.color-pick { width: 40px; height: 34px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 2px; cursor: pointer; }
.btn-primary { background: #059669; color: #ffffff; border: 0; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-primary.sm { padding: 6px 12px; font-size: 12.5px; }
.btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
.btn-outline.sm { padding: 5px 10px; font-size: 12px; }

.brand-preview { border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; background: #ffffff; }
.bp-top { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; border-bottom: 1px solid #f1f5f9; }
.bp-logo { height: 42px; max-width: 120px; object-fit: contain; }
.bp-monogram { width: 42px; height: 42px; border-radius: 8px; color: #ffffff; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.bp-body { padding-top: 12px; }
.sub-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; font-size: 13px; }
.sa-note { margin-top: 10px; padding: 10px; background: #fef3c7; border: 1px solid #fde68a; border-radius: 6px; color: #92400e; font-size: 12.5px; }

.table-wrap { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.data-table th { text-align: left; padding: 10px 14px; font-size: 12px; font-weight: 600; color: #475569; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.data-table td { padding: 10px 14px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
.chip-wrap { display: flex; gap: 5px; flex-wrap: wrap; }
.conn-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
.conn-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; }
.pill { display: inline-flex; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: capitalize; }
.pill.emerald { background: #d1fae5; color: #065f46; }
.pill.red { background: #fee2e2; color: #991b1b; }
.pill.slate { background: #e2e8f0; color: #334155; }
.muted-xs { font-size: 11.5px; color: #64748b; }
.err-xs { font-size: 11.5px; color: #b91c1c; }
.empty { padding: 32px; text-align: center; color: #64748b; }

.drawer-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; z-index: 60; }
.drawer { width: min(520px, 100vw); background: #ffffff; height: 100%; display: flex; flex-direction: column; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
.drawer-head h2 { margin: 0; font-size: 17px; }
.drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 14px; }
.perm-box { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; max-height: 280px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; }
.perm-item { display: flex; align-items: center; gap: 8px; font-size: 12.5px; cursor: pointer; }
.drawer-foot { display: flex; justify-content: flex-end; gap: 10px; padding-top: 12px; border-top: 1px solid #e2e8f0; margin-top: auto; }
</style>
