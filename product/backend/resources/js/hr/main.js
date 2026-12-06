import { createApp } from 'vue';
import HrApp from './HrApp.vue';

const mountEl = document.getElementById('aprilo-hr-app');

if (mountEl) {
    const app = createApp(HrApp, {
        apiBase: mountEl.dataset.apiBase || '/admin/hr/api',
        hrBase: mountEl.dataset.hrBase || '/admin/hr',
        csrfToken: mountEl.dataset.csrf || '',
        initialTab: mountEl.dataset.initialTab || 'overview',
    });
    app.mount(mountEl);
}
