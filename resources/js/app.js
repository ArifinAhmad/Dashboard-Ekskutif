document.documentElement.dataset.theme = localStorage.getItem('ee-theme') || 'light';
document.documentElement.classList.toggle('sidebar-collapsed', localStorage.getItem('dashboard-sidebar') === 'collapsed');

const shellRoot = document.querySelector('#vue-app-layout');
const showVueMountError = (root, message) => {
    if (!root) return;
    root.innerHTML = `<div class="vue-mount-fallback error"><strong>Tampilan interaktif gagal dimuat.</strong><span>${message}</span><button type="button" data-vue-reload>Muat Ulang</button></div>`;
    root.querySelector('[data-vue-reload]')?.addEventListener('click', () => window.location.reload());
};
if (shellRoot) {
    Promise.all([import('vue'), import('./components/layout/AppLayout.vue')]).then(([{ createApp }, { default: AppLayout }]) => {
        const shell = JSON.parse(document.querySelector('[data-frontend-shell]')?.textContent || '{}');
        createApp(AppLayout, { shell }).mount(shellRoot);
    }).catch((error) => { console.error('Vue application shell failed to mount.', error); showVueMountError(shellRoot, 'Periksa koneksi jaringan atau asset deployment.'); });
}
const loginRoot = document.querySelector('[data-login-vue-root]');
if (loginRoot) {
    Promise.all([import('vue'), import('./components/auth/LoginApp.vue')]).then(([{ createApp }, module]) => {
        const props = JSON.parse(document.querySelector('[data-login-initial-state]')?.textContent || '{}');
        createApp(module.default, props).mount(loginRoot);
    }).catch((error) => { console.error('Vue login failed to mount.', error); showVueMountError(loginRoot, 'Halaman login tidak dapat dijalankan.'); });
}

const dashboardRoot = document.querySelector('[data-dashboard-vue-root]');
if (dashboardRoot) {
    Promise.all([import('vue'), import('./components/dashboard/DashboardApp.vue')]).then(([{ createApp }, { default: DashboardApp }]) => {
        const props = JSON.parse(document.querySelector('[data-dashboard-initial-state]')?.textContent || '{}');
        createApp(DashboardApp, props).mount(dashboardRoot);
    }).catch((error) => { console.error('Vue dashboard failed to mount.', error); showVueMountError(dashboardRoot, 'Data tidak hilang; komponen tampilan tidak dapat dijalankan.'); });
}

const serviceReportRoot = document.querySelector('[data-service-report-vue-root]');
if (serviceReportRoot) {
    Promise.all([import('vue'), import('./components/reports/ServiceReportDashboard.vue')]).then(([{ createApp }, { default: ServiceReportDashboard }]) => {
        const props = JSON.parse(document.querySelector('[data-service-report-initial-state]')?.textContent || '{}');
        createApp(ServiceReportDashboard, props).mount(serviceReportRoot);
    }).catch((error) => { console.error('Vue service report failed to mount.', error); showVueMountError(serviceReportRoot, 'Visualisasi pelayanan tidak dapat dijalankan.'); });
}

const administrativeReportRoot = document.querySelector('[data-administrative-report-vue-root]');
if (administrativeReportRoot) {
    Promise.all([import('vue'), import('./components/reports/AdministrativeReportDashboard.vue')]).then(([{ createApp }, { default: AdministrativeReportDashboard }]) => {
        const props = JSON.parse(document.querySelector('[data-administrative-report-initial-state]')?.textContent || '{}');
        createApp(AdministrativeReportDashboard, props).mount(administrativeReportRoot);
    }).catch((error) => { console.error('Vue administrative report failed to mount.', error); showVueMountError(administrativeReportRoot, 'Laporan administratif tidak dapat dijalankan.'); });
}

const supportReportRoot = document.querySelector('[data-support-report-vue-root]');
if (supportReportRoot) {
    Promise.all([import('vue'), import('./components/reports/SupportReportDashboard.vue')]).then(([{ createApp }, { default: SupportReportDashboard }]) => {
        const props = JSON.parse(document.querySelector('[data-support-report-initial-state]')?.textContent || '{}');
        createApp(SupportReportDashboard, props).mount(supportReportRoot);
    }).catch((error) => { console.error('Vue support report failed to mount.', error); showVueMountError(supportReportRoot, 'Analitik penunjang tidak dapat dijalankan.'); });
}

const supportOverviewRoot = document.querySelector('[data-support-overview-vue-root]');
if (supportOverviewRoot) {
    Promise.all([import('vue'), import('./components/support/SupportOverviewDashboard.vue')]).then(([{ createApp }, module]) => {
        const props = JSON.parse(document.querySelector('[data-support-overview-initial-state]')?.textContent || '{}');
        createApp(module.default, props).mount(supportOverviewRoot);
    }).catch((error) => { console.error('Vue support overview failed to mount.', error); showVueMountError(supportOverviewRoot, 'Dashboard Penunjang tidak dapat dijalankan.'); });
}

const uppRoot = document.querySelector('[data-upp-vue-root]');
if (uppRoot) {
    Promise.all([import('vue'), import('./components/FormUpp.vue')]).then(([{ createApp }, { default: FormUpp }]) => {
        const props = JSON.parse(document.querySelector('[data-upp-initial-state]')?.textContent || '{}');
        createApp(FormUpp, props).mount(uppRoot);
    }).catch((error) => console.error('UPP Vue component failed to mount.', error));
}

const qualityManagementRoot = document.querySelector('[data-quality-management-vue-root]');
if (qualityManagementRoot) {
    Promise.all([import('vue'), import('./components/quality/QualityManagementApp.vue')]).then(([{ createApp }, module]) => {
        const props = JSON.parse(document.querySelector('[data-quality-management-initial-state]')?.textContent || '{}');
        createApp(module.default, props).mount(qualityManagementRoot);
    }).catch((error) => { console.error('Vue quality management failed to mount.', error); showVueMountError(qualityManagementRoot, 'Halaman input mutu tidak dapat dijalankan.'); });
}

const innovationManagementRoot = document.querySelector('[data-innovation-management-vue-root]');
if (innovationManagementRoot) {
    Promise.all([import('vue'), import('./components/innovation/InnovationManagementApp.vue')]).then(([{ createApp }, module]) => {
        const props = JSON.parse(document.querySelector('[data-innovation-management-initial-state]')?.textContent || '{}');
        createApp(module.default, props).mount(innovationManagementRoot);
    }).catch((error) => { console.error('Vue innovation management failed to mount.', error); showVueMountError(innovationManagementRoot, 'Halaman input data inovasi tidak dapat dijalankan.'); });
}

const adminMounts = [
    ['[data-admin-access-vue-root]', '[data-admin-access-initial-state]', () => import('./components/admin/AdminAccessApp.vue')],
    ['[data-admin-branding-vue-root]', '[data-admin-branding-initial-state]', () => import('./components/admin/AdminBrandingApp.vue')],
    ['[data-admin-dashboard-settings-vue-root]', '[data-admin-dashboard-settings-initial-state]', () => import('./components/admin/AdminDashboardSettingsApp.vue')],
    ['[data-admin-activity-logs-vue-root]', '[data-admin-activity-logs-initial-state]', () => import('./components/admin/AdminActivityLogsApp.vue')],
];
adminMounts.forEach(([rootSelector, stateSelector, loader]) => {
    const root = document.querySelector(rootSelector);
    if (!root) return;
    Promise.all([import('vue'), loader()]).then(([{ createApp }, module]) => {
        const props = JSON.parse(document.querySelector(stateSelector)?.textContent || '{}');
        createApp(module.default, props).mount(root);
    }).catch((error) => { console.error('Vue administration page failed to mount.', error); showVueMountError(root, 'Halaman administrasi tidak dapat dijalankan.'); });
});

const sidebar = document.querySelector('#sidebar');
const menuButton = document.querySelector('[data-menu-toggle]');
const desktopSidebar = window.matchMedia('(min-width: 1001px)');

const setMenuOpen = (open) => {
    sidebar?.classList.toggle('open', open);
    document.body.classList.toggle('menu-open', open);
    menuButton?.setAttribute('aria-expanded', String(open));
};

const syncSidebarButton = () => {
    const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
    menuButton?.setAttribute('aria-expanded', String(desktopSidebar.matches ? !collapsed : sidebar?.classList.contains('open')));
    menuButton?.setAttribute('aria-label', desktopSidebar.matches && !collapsed ? 'Sembunyikan sidebar' : 'Tampilkan sidebar');
};

menuButton?.addEventListener('click', () => {
    if (!desktopSidebar.matches) {
        setMenuOpen(!sidebar?.classList.contains('open'));
        return;
    }
    const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
    localStorage.setItem('dashboard-sidebar', collapsed ? 'collapsed' : 'expanded');
    syncSidebarButton();
});
desktopSidebar.addEventListener('change', () => {
    if (desktopSidebar.matches) setMenuOpen(false);
    syncSidebarButton();
});
syncSidebarButton();
document.querySelectorAll('[data-menu-close]').forEach((button) => button.addEventListener('click', () => setMenuOpen(false)));
document.querySelector('[data-bottom-menu]')?.addEventListener('click', () => setMenuOpen(true));
sidebar?.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setMenuOpen(false)));
document.querySelector('[data-sidebar-search]')?.addEventListener('input', (event) => {
    const query = event.currentTarget.value.trim().toLocaleLowerCase('id-ID');
    document.querySelectorAll('[data-sidebar-nav] > .nav-link, [data-sidebar-nav] > .nav-group').forEach((item) => {
        const matches = !query || item.textContent.toLocaleLowerCase('id-ID').includes(query);
        item.hidden = !matches;
        if (query && matches && item.matches('details')) item.open = true;
    });
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setMenuOpen(false);
});

const toggleTheme = () => {
    const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme;
    localStorage.setItem('ee-theme', theme);
};
document.querySelector('[data-theme-toggle]')?.addEventListener('click', toggleTheme);
document.querySelector('[data-bottom-theme]')?.addEventListener('click', toggleTheme);
document.querySelectorAll('[data-display-filter]').forEach((form) => {
    const updateFields = () => {
        const mode = form.querySelector('[name="display_mode"]:checked')?.value || 'today';
        form.querySelectorAll('[data-display-fields]').forEach((group) => {
            const active = group.dataset.displayFields === mode;
            group.hidden = !active;
            group.querySelectorAll('input').forEach((input) => { input.disabled = !active; });
        });
    };
    form.querySelectorAll('[name="display_mode"]').forEach((input) => input.addEventListener('change', updateFields));
    updateFields();
});
document.querySelectorAll('[data-ikm-form], [data-scale-form]').forEach((form) => {
    const achievement = form.querySelector('[data-ikm-achievement], [data-scale-source]');
    const scale = form.querySelector('[data-ikm-scale], [data-scale-result]');
    const updateScale = () => {
        const value = Math.min(100, Math.max(0, Number(achievement?.value || 0)));
        if (scale) scale.value = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value / 25);
    };
    achievement?.addEventListener('input', updateScale);
    updateScale();
});
document.querySelector('[data-bottom-logout]')?.addEventListener('click', () => document.querySelector('[data-session-logout]')?.requestSubmit());

const sessionLifetime = Number(document.body.dataset.sessionLifetime || 0) * 60 * 1000;
if (sessionLifetime > 0) {
    let sessionTimer;
    const logoutForm = document.querySelector('[data-session-logout]');
    const resetSessionTimer = () => {
        window.clearTimeout(sessionTimer);
        sessionTimer = window.setTimeout(() => logoutForm?.requestSubmit() ?? window.location.assign(document.body.dataset.loginUrl || '/login'), sessionLifetime + 1000);
    };
    ['click', 'keydown', 'pointerdown', 'touchstart'].forEach((event) => document.addEventListener(event, resetSessionTimer, { passive: true }));
    resetSessionTimer();
}

document.querySelectorAll('[data-tabs]').forEach((tabs) => {
    const buttons = tabs.querySelectorAll('[data-tab-target]');
    const panels = tabs.querySelectorAll('[data-tab-panel]');

    buttons.forEach((button) => button.addEventListener('click', () => {
        buttons.forEach((item) => item.classList.toggle('active', item === button));
        panels.forEach((panel) => panel.classList.toggle('active', panel.dataset.tabPanel === button.dataset.tabTarget));
    }));
});

document.querySelectorAll('[data-report-period-form]').forEach((form) => {
    form.querySelectorAll('[data-period-months]').forEach((button) => button.addEventListener('click', () => {
        const months = Number(button.dataset.periodMonths);
        const end = new Date();
        const start = new Date(end.getFullYear(), end.getMonth() - months + 1, 1);
        const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        form.querySelector('[name="from"]').value = localDate(start);
        form.querySelector('[name="to"]').value = localDate(end);
        form.requestSubmit();
    }));
});

const dashboardRefresh = document.querySelector('[data-dashboard-refresh]');
if (dashboardRefresh) {
    const interval = Math.max(60, Number(dashboardRefresh.dataset.dashboardRefresh || 600)) * 1000;
    const countdown = document.querySelector('[data-refresh-countdown]');
    let deadline = Date.now() + interval;
    let ticker;

    const renderCountdown = () => {
        const remaining = Math.max(0, deadline - Date.now());
        const minutes = Math.floor(remaining / 60000);
        const seconds = Math.floor((remaining % 60000) / 1000);
        if (countdown) countdown.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        if (remaining === 0 && document.visibilityState === 'visible') window.location.reload();
    };
    const startTicker = () => {
        window.clearInterval(ticker);
        renderCountdown();
        ticker = window.setInterval(renderCountdown, 1000);
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            window.clearInterval(ticker);
            return;
        }
        if (Date.now() >= deadline) {
            window.location.reload();
            return;
        }
        startTicker();
    });
    startTicker();
}

const autoScrollButton = document.querySelector('[data-auto-scroll-toggle]');
if (autoScrollButton) {
    const status = autoScrollButton.querySelector('[data-auto-scroll-status]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let enabled = localStorage.getItem('dashboard-auto-scroll') === 'enabled' && !reducedMotion.matches;
    let paused = false;
    let direction = 1;
    let frame;
    let pauseTimer;
    let previousTime = 0;
    let edgePauseUntil = 0;
    const speed = Math.max(20, Math.min(200, Number(autoScrollButton.dataset.scrollSpeed || 86)));

    const syncAutoScroll = () => {
        autoScrollButton.classList.toggle('active', enabled);
        autoScrollButton.setAttribute('aria-pressed', String(enabled));
        autoScrollButton.title = enabled ? 'Nonaktifkan auto scroll berulang' : 'Aktifkan auto scroll berulang';
        if (status) status.textContent = enabled ? (paused ? 'Dijeda' : 'Aktif') : 'Nonaktif';
    };
    const animate = (time) => {
        if (!enabled) return;
        if (!previousTime) previousTime = time;
        const elapsed = Math.min(50, time - previousTime);
        previousTime = time;
        if (!paused && document.visibilityState === 'visible' && time >= edgePauseUntil) {
            const maximum = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
            window.scrollBy(0, direction * speed * elapsed / 1000);
            if (direction > 0 && window.scrollY >= maximum - 2) {
                direction = -1;
                edgePauseUntil = time + 1800;
            } else if (direction < 0 && window.scrollY <= 2) {
                direction = 1;
                edgePauseUntil = time + 1800;
            }
        }
        frame = window.requestAnimationFrame(animate);
    };
    const startAutoScroll = () => {
        window.cancelAnimationFrame(frame);
        previousTime = 0;
        if (enabled) frame = window.requestAnimationFrame(animate);
        syncAutoScroll();
    };

    autoScrollButton.addEventListener('click', () => {
        enabled = !enabled;
        localStorage.setItem('dashboard-auto-scroll', enabled ? 'enabled' : 'disabled');
        startAutoScroll();
    });
    const pauseForInteraction = () => {
        if (!enabled) return;
        paused = true;
        syncAutoScroll();
        window.clearTimeout(pauseTimer);
        pauseTimer = window.setTimeout(() => {
            paused = false;
            previousTime = 0;
            syncAutoScroll();
        }, 4000);
    };
    ['wheel', 'pointerdown', 'touchstart', 'keydown'].forEach((event) => document.addEventListener(event, pauseForInteraction, { passive: true }));
    document.addEventListener('visibilitychange', () => { previousTime = 0; });
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches && enabled) {
            enabled = false;
            localStorage.setItem('dashboard-auto-scroll', 'disabled');
            startAutoScroll();
        }
    });
    startAutoScroll();
}

document.querySelectorAll('[data-modal-open]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = document.getElementById(button.dataset.modalOpen);
        modal?.showModal();
        modal?.querySelector('input:not([type="hidden"]), button')?.focus();
    });
});

document.querySelectorAll('.app-modal').forEach((modal) => {
    modal.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => modal.close()));
    modal.addEventListener('click', (event) => {
        if (event.target === modal) modal.close();
    });
});
document.querySelectorAll('[data-modal-auto-open]').forEach((modal) => {
    if (!modal.open) modal.showModal();
});
document.querySelectorAll('[data-success-toast]').forEach((toast) => {
    const close = toast.querySelector('[data-success-toast-close]');
    const duration = 5000;
    let timer;
    let startedAt;
    let remaining = duration;
    const dismiss = () => {
        if (toast.classList.contains('leaving')) return;
        window.clearTimeout(timer);
        toast.classList.add('leaving');
        window.setTimeout(() => toast.remove(), window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 220);
    };
    const start = () => {
        window.clearTimeout(timer);
        startedAt = Date.now();
        timer = window.setTimeout(dismiss, remaining);
        toast.classList.remove('paused');
    };
    const pause = () => {
        window.clearTimeout(timer);
        remaining = Math.max(0, remaining - (Date.now() - startedAt));
        toast.classList.add('paused');
    };
    close?.addEventListener('click', dismiss);
    toast.addEventListener('pointerenter', pause);
    toast.addEventListener('pointerleave', start);
    toast.addEventListener('focusin', pause);
    toast.addEventListener('focusout', start);
    window.requestAnimationFrame(() => toast.classList.add('visible'));
    start();
});

document.querySelectorAll('[data-load-more-table]').forEach((container) => {
    const button = container.querySelector('[data-load-more-url]');
    const tbody = container.querySelector('tbody');
    const shown = container.querySelector('[data-shown-count]');
    if (!button || !tbody) return;

    let controller;
    button.addEventListener('click', async (event) => {
        event.preventDefault();
        if (button.disabled) return;
        controller?.abort();
        controller = new AbortController();
        const label = button.querySelector('span');
        const original = label?.textContent;
        button.setAttribute('aria-disabled', 'true');
        button.classList.add('loading');
        if (label) label.textContent = 'Memuat data...';

        const params = new URLSearchParams({
            from: button.dataset.from,
            to: button.dataset.to,
            section: button.dataset.section,
            page: button.dataset.page,
            direction: button.dataset.direction || 'asc',
        });
        if (button.dataset.sort) params.set('sort', button.dataset.sort);

        try {
            const response = await fetch(`${button.dataset.loadMoreUrl}?${params}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Gagal memuat data berikutnya.');
            const payload = await response.json();
            tbody.insertAdjacentHTML('beforeend', payload.html);
            button.dataset.page = String(payload.page + 1);
            if (shown) shown.textContent = payload.shown.toLocaleString('id-ID');
            if (payload.page >= payload.last_page) {
                button.remove();
                return;
            }
            if (label) label.textContent = original;
            button.removeAttribute('aria-disabled');
            button.classList.remove('loading');
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (label) label.textContent = 'Coba lagi';
            button.title = error.message;
            button.removeAttribute('aria-disabled');
            button.classList.remove('loading');
        }
    });
});

const loadPatientMap = async (element) => {
    element.innerHTML = '<div class="map-loading">Memuat modul peta...</div>';
    let L;
    let resolveNtbRegionKey;
    let loadNtbGeoJson;
    try {
        [{ default: L }, { resolveNtbRegionKey, loadNtbGeoJson }] = await Promise.all([
            import('leaflet'),
            import('./maps/ntbRegions'),
            import('leaflet/dist/leaflet.css'),
        ]);
    } catch {
        element.innerHTML = '<div class="map-loading error">Modul peta tidak dapat dimuat.</div>';
        return;
    }
    const areas = JSON.parse(element.dataset.areas || '[]');
    const patients = new Map();
    areas.forEach((area) => {
        const key = resolveNtbRegionKey(area.name);
        if (!key) return;
        patients.set(key, (patients.get(key) ?? 0) + (Number(area.total) || 0));
    });
    element.innerHTML = '<div class="map-loading">Memuat batas wilayah...</div>';
    let geojson;
    try {
        geojson = await loadNtbGeoJson();
    } catch {
        element.innerHTML = '<div class="map-loading error">Peta wilayah tidak dapat dimuat.</div>';
        return;
    }
    element.innerHTML = '';
    const maximum = Math.max(1, ...geojson.features.map((feature) => patients.get(resolveNtbRegionKey(feature.properties?.shapeName)) ?? 0));
    const palette = ['#dfeee5', '#c8e7d2', '#99d4af', '#52b47c', '#148454', '#f2a044', '#df7322'];
    const map = L.map(element, { attributionControl: false, minZoom: 7, maxZoom: 12, zoomControl: true });
    const totalFor = (feature) => patients.get(resolveNtbRegionKey(feature.properties?.shapeName)) ?? 0;
    const colorFor = (total) => {
        if (!total) return palette[0];
        const index = Math.min(palette.length - 1, Math.max(1, Math.ceil(total / maximum * (palette.length - 1))));
        return palette[index];
    };

    const layer = L.geoJSON(geojson, {
        style: (feature) => ({ color: '#fff', weight: 0.75, fillColor: colorFor(totalFor(feature)), fillOpacity: 0.9 }),
        onEachFeature: (feature, region) => {
            const name = feature.properties?.shapeName || 'Wilayah tidak diketahui';
            const total = totalFor(feature);
            region.bindTooltip(`<strong>${name}</strong><br>${total.toLocaleString('id-ID')} pasien`, { sticky: true, direction: 'top' });
            region.on({
                mouseover: () => region.setStyle({ weight: 2.2, color: '#d96a12', fillOpacity: 1 }),
                mouseout: () => layer.resetStyle(region),
                click: () => map.fitBounds(region.getBounds(), { padding: [24, 24], maxZoom: 9 }),
            });
        },
    }).addTo(map);

    map.fitBounds(layer.getBounds(), { padding: [12, 12] });
    L.control.attribution({ position: 'bottomleft', prefix: false }).addAttribution('Batas wilayah: geoBoundaries / BPS, WFP, OCHA').addTo(map);

    const legend = L.control({ position: 'bottomright' });
    legend.onAdd = () => {
        const node = L.DomUtil.create('div', 'map-legend');
        node.innerHTML = `<strong>Jumlah pasien</strong>${palette.slice(1).map((color, index) => `<span><i style="background:${color}"></i>${index === 0 ? 'Rendah' : index === palette.length - 2 ? 'Tinggi' : ''}</span>`).join('')}`;
        return node;
    };
    legend.addTo(map);
};

document.querySelectorAll('[data-patient-map]').forEach((element) => {
    if (!('IntersectionObserver' in window)) {
        loadPatientMap(element);
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return;
        observer.disconnect();
        loadPatientMap(element);
    }, { rootMargin: '500px 0px' });
    observer.observe(element);
});

let currentStatisticsPayload = {};
const statisticsPanel = document.querySelector('[data-service-statistics]');
if (statisticsPanel) {
    let chart;
    let payload = JSON.parse(statisticsPanel.dataset.chartPayload || '{}');
    currentStatisticsPayload = payload;
    const colors = ['#2bc155', '#7c5ce5', '#ff7a59'];
    const seriesFor = () => [
        { name: 'Rawat Jalan', data: (payload.series || []).map((row) => Number(row.ralan)) },
        { name: 'Rawat Inap', data: (payload.series || []).map((row) => Number(row.ranap)) },
        { name: 'IGD', data: (payload.series || []).map((row) => Number(row.igd)) },
    ];
    const loadChart = async () => {
        const { default: ApexCharts } = await import('apexcharts');
        const dark = document.documentElement.dataset.theme === 'dark';
        chart = new ApexCharts(statisticsPanel.querySelector('[data-service-chart]'), {
            chart: { type: 'line', height: 350, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: dark ? '#9fb2a8' : '#8a93a3' },
            series: seriesFor(), colors, stroke: { curve: 'smooth', width: 3 }, markers: { size: 4, hover: { size: 6 } },
            xaxis: { categories: (payload.series || []).map((row) => row.label), axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: { min: 0, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
            grid: { borderColor: dark ? 'rgba(159,178,168,.12)' : 'rgba(138,147,163,.15)', strokeDashArray: 4 },
            legend: { show: false },
            tooltip: { shared: true, intersect: false, theme: dark ? 'dark' : 'light', y: { formatter: (value) => `${Number(value).toLocaleString('id-ID')} kunjungan` } },
            dataLabels: { enabled: false },
            noData: { text: 'Belum ada data pelayanan' },
        });
        await chart.render();
    };
    loadChart();

    const refresh = async () => {
        const period = statisticsPanel.querySelector('[data-service-period].active')?.dataset.servicePeriod || 'monthly';
        const year = statisticsPanel.querySelector('[data-service-year]').value;
        const month = statisticsPanel.querySelector('[data-service-month]').value;
        const params = new URLSearchParams({ period, year, month, to: new Date().toISOString().slice(0, 10) });
        statisticsPanel.classList.add('loading');
        try {
            const response = await fetch(`${payload.endpoint}?${params}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Data statistik tidak dapat dimuat.');
            payload = { ...payload, ...await response.json() };
            currentStatisticsPayload = payload;
            await chart?.updateOptions({ xaxis: { categories: payload.series.map((row) => row.label) } });
            await chart?.updateSeries(seriesFor());
        } finally {
            statisticsPanel.classList.remove('loading');
        }
    };
    statisticsPanel.querySelectorAll('[data-service-period]').forEach((button) => button.addEventListener('click', () => {
        statisticsPanel.querySelectorAll('[data-service-period]').forEach((item) => item.classList.toggle('active', item === button));
        refresh();
    }));
    statisticsPanel.querySelector('[data-service-year]')?.addEventListener('change', refresh);
    statisticsPanel.querySelector('[data-service-month]')?.addEventListener('change', refresh);
}

const targetModal = document.querySelector('[data-target-modal]');
const setTargetModal = (open) => {
    if (!targetModal) return;
    targetModal.hidden = !open;
    document.body.classList.toggle('modal-open', open);
};
document.querySelector('[data-target-modal-open]')?.addEventListener('click', () => setTargetModal(true));
document.querySelectorAll('[data-target-modal-close]').forEach((button) => button.addEventListener('click', () => setTargetModal(false)));
document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setTargetModal(false); });
document.querySelector('[data-target-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const submit = form.querySelector('[type="submit"]');
    const message = form.querySelector('[data-target-form-message]');
    submit.disabled = true;
    message.textContent = '';
    try {
        const response = await fetch(form.dataset.endpoint, {
            method: 'PUT',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: JSON.stringify(Object.fromEntries(new FormData(form))),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Target tidak dapat disimpan.');
        const actualKeys = { ralan: 'ralan_month', ranap: 'ranap_month', igd: 'igd_month' };
        document.querySelectorAll('[data-target-card]').forEach((card) => {
            const key = card.dataset.targetCard;
            const target = Number(result.targets[`${key}_target`] || 0);
            const actual = Number(currentStatisticsPayload?.summary?.[actualKeys[key]] || card.querySelector('[data-target-actual]')?.textContent.replace(/\D/g, '') || 0);
            const percentage = target > 0 ? Math.min(100, Math.round(actual / target * 100)) : 0;
            card.querySelector('[data-target-value]').textContent = target.toLocaleString('id-ID');
            card.querySelector('[data-target-percentage]').textContent = `${percentage}%`;
            card.querySelector('.segmented-gauge')?.style.setProperty('--gauge-value', percentage);
        });
        message.textContent = result.message;
        window.setTimeout(() => setTargetModal(false), 700);
    } catch (error) {
        message.textContent = error.message;
    } finally {
        submit.disabled = false;
    }
});

document.querySelectorAll('[data-report-chart]').forEach(async (panel) => {
    const canvas = panel.querySelector('[data-report-chart-canvas]');
    if (!canvas) return;
    try {
        const payload = JSON.parse(panel.querySelector('[data-chart-json]')?.textContent || '{}');
        const categories = Array.isArray(payload.categories) ? payload.categories.map((value) => String(value ?? '-')) : [];
        const normalizedSeries = Array.isArray(payload.series) ? payload.series.map((series) => ({
            name: String(series.name || 'Jumlah'),
            data: Array.isArray(series.data) ? series.data.map((value) => Number.isFinite(Number(value)) ? Number(value) : 0) : [],
        })) : [];
        const totals = Array.isArray(payload.totals) ? payload.totals.map((value) => Number.isFinite(Number(value)) ? Number(value) : 0) : [];
        if (!categories.length || !normalizedSeries.length) throw new Error('Payload grafik tidak memiliki kategori atau seri.');
        const { default: ApexCharts } = await import('apexcharts');
        const dark = document.documentElement.dataset.theme === 'dark';
        const formatValue = (value) => payload.format === 'currency' ? `Rp ${Number(value).toLocaleString('id-ID')}` : `${Number(value).toLocaleString('id-ID')}`;
        const colors = ['#2bc155', '#7c5ce5', '#ff7a59', '#4a90e2', '#ffb64d', '#19b5a5', '#e85aad', '#6574cd', '#8bc34a', '#9c6b4f', '#26a7df', '#ef5350'];
        const optionsFor = (type) => {
            const scalarValid = totals.length === categories.length && totals.some((value) => value !== 0);
            const circular = ['pie', 'donut'].includes(type) && scalarValid;
            const resolvedType = circular ? type : (['pie', 'donut'].includes(type) ? 'bar' : type);
            const polar = resolvedType === 'polarArea';
            const radial = resolvedType === 'radar' || polar;
            const scalarSeries = circular || polar;
            const line = ['line', 'area'].includes(resolvedType);
            return {
                chart: { type: resolvedType, height: circular || radial || line ? 430 : Math.min(1400, Math.max(360, categories.length * 52)), toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: dark ? '#aebcb3' : '#7f8a83' },
                series: scalarSeries ? totals : normalizedSeries,
                labels: categories,
                colors,
                fill: resolvedType === 'area' ? { type: 'gradient', gradient: { shadeIntensity: .25, opacityFrom: .42, opacityTo: .05, stops: [0, 90, 100] } } : undefined,
                stroke: line ? { curve: 'smooth', width: 3 } : (resolvedType === 'radar' ? { width: 2 } : undefined),
                markers: { size: line ? 4 : 0, hover: { size: line ? 6 : 0 } },
                plotOptions: circular ? { pie: { expandOnClick: true, donut: { size: resolvedType === 'donut' ? '56%' : '0%' } } } : (resolvedType === 'bar' ? { bar: { horizontal: true, borderRadius: 5, barHeight: '68%' } } : undefined),
                dataLabels: { enabled: circular, formatter: (value) => `${Number(value).toFixed(1)}%`, style: { fontSize: '11px', fontWeight: 700 } },
                xaxis: scalarSeries ? undefined : { categories, labels: line || resolvedType === 'radar' ? { rotate: -35, hideOverlappingLabels: true } : { formatter: formatValue }, axisBorder: { show: false }, axisTicks: { show: false } },
                yaxis: circular || radial ? undefined : { labels: line ? { formatter: formatValue } : { maxWidth: 190 } },
                grid: { borderColor: dark ? 'rgba(159,178,168,.12)' : 'rgba(138,147,163,.14)', strokeDashArray: 4 },
                legend: { position: scalarSeries || radial ? 'bottom' : 'top', horizontalAlign: scalarSeries || radial ? 'center' : 'left', fontSize: '11px' },
                tooltip: { shared: !scalarSeries && !radial, intersect: scalarSeries || radial, theme: dark ? 'dark' : 'light', y: { formatter: formatValue } },
                responsive: scalarSeries ? [{ breakpoint: 620, options: { chart: { height: 380 }, legend: { fontSize: '10px' } } }] : [],
                noData: { text: 'Tidak ada data' },
            };
        };
        const render = async (type) => {
            const instance = new ApexCharts(canvas, optionsFor(type));
            await instance.render();
            return instance;
        };
        try {
            panel.chartInstance = await render(payload.type);
        } catch (primaryError) {
            canvas.replaceChildren();
            panel.chartInstance = await render('bar');
            panel.querySelector('.chart-type-badge')?.replaceChildren('BAR');
            const hint = panel.querySelector('.report-chart-hint');
            if (hint) hint.textContent = 'Visualisasi disesuaikan otomatis ke grafik batang yang kompatibel.';
            console.warn(`Chart type ${payload.type} failed; rendered compatible bar chart.`, primaryError);
        }
    } catch (error) {
        const numbers = panel.querySelector('[data-report-number-view]');
        const hint = panel.querySelector('.report-chart-hint');
        canvas.hidden = true;
        if (numbers) numbers.hidden = false;
        panel.querySelectorAll('[data-chart-view]').forEach((button) => button.classList.toggle('active', button.dataset.chartView === 'numbers'));
        if (hint) hint.textContent = 'Data ditampilkan dalam mode Angka.';
        console.error('Report chart failed to render.', error);
    }
});

document.querySelectorAll('[data-report-chart]').forEach((panel) => {
    const canvas = panel.querySelector('[data-report-chart-canvas]');
    const numbers = panel.querySelector('[data-report-number-view]');
    panel.querySelectorAll('[data-chart-view]').forEach((button) => button.addEventListener('click', () => {
        const showNumbers = button.dataset.chartView === 'numbers';
        panel.querySelectorAll('[data-chart-view]').forEach((item) => item.classList.toggle('active', item === button));
        if (canvas) canvas.hidden = showNumbers;
        if (numbers) numbers.hidden = !showNumbers;
    }));
});
