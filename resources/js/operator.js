/*
 * MoxDOP operator front-end bootstrap.
 *
 * ApexCharts global + chart helpers adapted from TailAdmin Laravel (MIT).
 * Do NOT Alpine.start() here — Livewire 3 ships Alpine and starts it. Starting a
 * second Alpine instance breaks wire:click / Livewire updates on operator pages.
 * Theme + sidebar Alpine stores are registered via alpine:init in the layout.
 */
import './maps/ga4-world-map';
import { bindSortableTables } from './sortable-tables';
import './site-screen';

// Marka › Analiz: the screen's script is the one the connector ships to the sites, loaded when the tab is opened.
function loadAnaliz() {
    if (document.querySelector('[data-analiz]')) {
        import('../../connectors/wordpress/moxdop-connector/assets/analiz.js').then(() => window.siteAnaliz());
    }
}
document.addEventListener('analiz:open', loadAnaliz);
document.addEventListener('livewire:navigated', loadAnaliz);
loadAnaliz();

// ApexCharts (~500 KB) and flatpickr load only on a page that has a chart or a date range (2026-10-21: they were in
// every page's bundle, the login page included).
let ApexCharts = null;
let apexLoading = null;
let flatpickr = null;
let flatpickrLoading = null;

function loadApexCharts() {
    apexLoading ??= import('apexcharts').then((module) => {
        ApexCharts = module.default;
        window.ApexCharts = ApexCharts;
    });

    return apexLoading;
}

function loadFlatpickr() {
    flatpickrLoading ??= Promise.all([import('flatpickr'), import('flatpickr/dist/flatpickr.min.css')]).then(([module]) => {
        flatpickr = module.default;
        window.flatpickr = flatpickr;
    });

    return flatpickrLoading;
}

let postMorphFrame = null;
let postMorphVerificationTimer = null;

function matchingElements(root, selector) {
    const scope = root?.querySelectorAll ? root : document;
    const elements = [];

    if (scope.matches?.(selector)) {
        elements.push(scope);
    }

    scope.querySelectorAll?.(selector).forEach((element) => elements.push(element));

    return elements;
}

function bindDatePickers(root = document) {
    const hosts = matchingElements(root, '[data-flatpickr-range]');
    if (hosts.length === 0) {
        return;
    }
    if (!flatpickr) {
        loadFlatpickr().then(() => bindDatePickers(root));
        return;
    }
    hosts.forEach((el) => {
        if (el.__fpBound) {
            return;
        }

        flatpickr(el, {
            mode: 'range',
            dateFormat: 'Y-m-d',
            allowInput: true,
            onClose: (selectedDates, dateStr) => {
                el.dispatchEvent(new CustomEvent('demo-range-selected', {
                    bubbles: true,
                    detail: { dateStr, selectedDates },
                }));
            },
        });
        el.__fpBound = true;
    });
}

function chartHostWidth(el) {
    return Math.floor(el.getBoundingClientRect().width || 0);
}

function prepareChartHost(el, options) {
    // Every chart can live inside an Alpine x-show tab or a responsive grid.
    // Keep the host constrained to its real parent width before Apex measures it.
    el.classList.add('w-full', 'max-w-full', 'min-w-0', 'overflow-hidden');
    el.style.maxWidth = '100%';
    el.style.minWidth = '0';
    el.style.overflow = 'hidden';

    if (el.parentElement) {
        el.parentElement.classList.add('min-w-0');
        el.parentElement.style.minWidth = '0';
    }

    const measuredWidth = chartHostWidth(el);

    return {
        ...options,
        chart: {
            ...(options.chart || {}),
            ...(measuredWidth > 0 ? { width: measuredWidth } : {}),
            redrawOnParentResize: true,
            redrawOnWindowResize: true,
        },
    };
}

function disconnectChartResizeObserver(el) {
    if (!el.__apexResizeObserver) {
        return;
    }

    el.__apexResizeObserver.disconnect();
    el.__apexResizeObserver = null;
    el.__apexObservedWidth = null;
}

function synchronizeChartWidth(el, chart = el.__apexChart) {
    if (!chart || el.__apexChart !== chart || !el.isConnected) {
        return;
    }

    const width = chartHostWidth(el);
    if (width <= 0 || el.__apexObservedWidth === width) {
        return;
    }

    el.__apexObservedWidth = width;

    Promise.resolve(chart.updateOptions({
        chart: {
            width,
            redrawOnParentResize: true,
            redrawOnWindowResize: true,
        },
    }, false, false, false)).catch(() => {
        // A concurrent Livewire morph may have replaced the host already.
    });
}

function bindChartResizeObserver(el) {
    if (el.__apexResizeObserver || typeof ResizeObserver === 'undefined') {
        return;
    }

    const observer = new ResizeObserver((entries) => {
        const width = Math.floor(entries[0]?.contentRect?.width || chartHostWidth(el));
        if (width <= 0) {
            return;
        }

        if (el.__apexChart) {
            synchronizeChartWidth(el);
            return;
        }

        // Hidden Alpine tabs start at width 0. When x-show makes the tab visible,
        // the ResizeObserver becomes the deterministic signal to instantiate the
        // chart with a real width instead of leaving a permanent 0px canvas.
        schedulePostMorphSynchronization();
    });

    observer.observe(el);
    el.__apexResizeObserver = observer;
}

function chartCanvasIsHealthy(el) {
    const canvas = el.querySelector(':scope > .apexcharts-canvas');
    const svg = canvas?.querySelector('.apexcharts-svg');

    if (!canvas || !svg) {
        return false;
    }

    const rect = canvas.getBoundingClientRect();
    const width = Number(svg.getAttribute('width') || rect.width || 0);
    const height = Number(svg.getAttribute('height') || rect.height || 0);

    return width > 0 && height > 0;
}

function destroyOperatorChart(el) {
    disconnectChartResizeObserver(el);

    if (el.__apexChart) {
        try {
            el.__apexChart.destroy();
        } catch (_) {
            // Livewire may already have morphed part of the ApexCharts DOM.
        }
    }

    // Apex may have lost its internal reference after a Livewire morph while its
    // generated canvas still remains. Remove only Apex-generated children; the
    // host and its server-owned data-chart attribute remain untouched.
    el.querySelectorAll(':scope > .apexcharts-canvas').forEach((canvas) => canvas.remove());

    el.__apexChart = null;
    el.__apexSignature = null;
    el.__apexRendering = false;
    el.__apexObservedWidth = null;
}

/**
 * Render ApexCharts from the server-owned `data-chart` payload.
 *
 * Hidden Alpine tabs have a real width of 0. ApexCharts must not be instantiated
 * while a host is hidden because it will otherwise keep a 0px SVG even after the
 * tab becomes visible. We observe every chart host and render only after it has a
 * measurable width. This also covers Livewire morphs and responsive grid changes.
 */
function renderOperatorCharts(root = document) {
    const hosts = matchingElements(root, '[data-chart]');
    if (hosts.length === 0) {
        return;
    }
    if (!ApexCharts) {
        loadApexCharts().then(() => renderOperatorCharts(document));
        return;
    }
    hosts.forEach((el) => {
        if (!el.isConnected) {
            return;
        }

        const signature = el.getAttribute('data-chart') || '';
        if (!signature) {
            destroyOperatorChart(el);
            return;
        }

        bindChartResizeObserver(el);

        // x-show / display:none hosts report width 0. Do not create Apex yet.
        // ResizeObserver and the window resize synchronization below will retry
        // as soon as the tab becomes visible and obtains a real width.
        if (chartHostWidth(el) <= 0) {
            return;
        }

        if (el.__apexRendering && el.__apexSignature === signature) {
            return;
        }

        if (el.__apexChart && el.__apexSignature === signature && chartCanvasIsHealthy(el)) {
            synchronizeChartWidth(el);
            return;
        }

        let options;
        try {
            options = JSON.parse(signature);
        } catch (_) {
            return;
        }

        destroyOperatorChart(el);
        options = prepareChartHost(el, options);
        if (Array.isArray(options.colors)) {
            // Theme tokens (Ayarlar › Görünüm) come as var(--…); ApexCharts needs the resolved color.
            const rootStyle = getComputedStyle(document.documentElement);
            options.colors = options.colors.map((color) => {
                const match = typeof color === 'string' && color.match(/^var\((--[\w-]+)\)$/);

                return match ? (rootStyle.getPropertyValue(match[1]).trim() || color) : color;
            });
        }
        bindChartResizeObserver(el);

        const chart = new ApexCharts(el, options);
        el.__apexChart = chart;
        el.__apexSignature = signature;
        el.__apexRendering = true;
        el.__apexObservedWidth = chartHostWidth(el);

        Promise.resolve(chart.render()).then(() => {
            if (el.__apexChart !== chart) {
                return;
            }

            el.__apexRendering = false;

            requestAnimationFrame(() => synchronizeChartWidth(el, chart));

            // Verify once more after Apex has committed its SVG. If Livewire
            // removed it during the same update cycle, the delayed global pass
            // below will rebuild it.
            if (!chartCanvasIsHealthy(el)) {
                schedulePostMorphSynchronization();
            }
        }).catch(() => {
            if (el.__apexChart === chart) {
                destroyOperatorChart(el);
            }
        });
    });
}

function synchronizeInteractiveViews() {
    renderOperatorCharts(document);
    bindDatePickers(document);
    bindSortableTables(document);
    window.MoxDopGa4CountryMap?.refresh?.();
}

function schedulePostMorphSynchronization() {
    if (postMorphFrame !== null) {
        cancelAnimationFrame(postMorphFrame);
    }

    if (postMorphVerificationTimer !== null) {
        clearTimeout(postMorphVerificationTimer);
    }

    // Do not instantiate charts inside Livewire's morph.updated callback. Wait
    // until the browser has committed the final morphed DOM and grid widths.
    postMorphFrame = requestAnimationFrame(() => {
        postMorphFrame = requestAnimationFrame(() => {
            postMorphFrame = null;
            synchronizeInteractiveViews();

            // A short verification pass catches Apex SVG children that were
            // removed by a late morph or a layout transition in the same update.
            postMorphVerificationTimer = setTimeout(() => {
                postMorphVerificationTimer = null;
                synchronizeInteractiveViews();
            }, 80);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    synchronizeInteractiveViews();
});
document.addEventListener('livewire:navigated', () => {
    schedulePostMorphSynchronization();
});

// Alpine tab switchers already dispatch a resize after x-show changes state.
// Route that signal through the same debounced synchronization used by Livewire.
window.addEventListener('resize', () => {
    schedulePostMorphSynchronization();
}, { passive: true });

document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        // A <details> the operator opened ("Kanıt", "Ayrıntı" …) has no `open` attribute in the server HTML, so every
        // re-render (wire:poll, a click elsewhere on the page) used to morph it shut. Keep the browser's open state.
        window.Livewire.hook('morph.updating', ({ el, toEl }) => {
            if (el instanceof HTMLDetailsElement && toEl instanceof HTMLDetailsElement && el.open && !toEl.open) {
                toEl.open = true;
            }
        });

        window.Livewire.hook('morph.updated', () => {
            // Only schedule here. Rendering during the morph can race with
            // Livewire deleting Apex-generated children from another node.
            schedulePostMorphSynchronization();
        });

        // A commit-level success hook gives us one more deterministic signal that
        // the date-filter request has finished. Not every update morphs every
        // chart host, so relying on element-level hooks alone is insufficient.
        window.Livewire.hook('commit', ({ succeed }) => {
            succeed(() => {
                schedulePostMorphSynchronization();
            });
        });
    }
});

/*
 * Live feedback for every operator action (no per-button markup):
 *  - the clicked button/link shows a spinner while its request runs (Livewire sets data-loading on it) and a short
 *    ✓ flash when it finishes;
 *  - a thin progress bar runs at the top while a request the operator started is in flight (polls are left out);
 *  - a component's `message` property (the "… kuyruğa alındı" / "… kaydedildi" lines) also pops up as a toast, so the
 *    result is seen even when the line is far from the button.
 */
const USER_ACTION_WINDOW_MS = 800;
let lastUserAction = 0;
let lastClicked = null;
let inFlight = 0;
let barTimer = null;

function progressBar() {
    let bar = document.getElementById('op-progress');
    if (!bar) {
        bar = document.createElement('div');
        bar.id = 'op-progress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);
    }

    return bar;
}

function showBar() {
    clearTimeout(barTimer);
    barTimer = setTimeout(() => progressBar().classList.add('is-active'), 120);
}

function hideBar() {
    clearTimeout(barTimer);
    const bar = document.getElementById('op-progress');
    if (bar && bar.classList.contains('is-active')) {
        bar.classList.add('is-done');
        setTimeout(() => bar.classList.remove('is-active', 'is-done'), 350);
    }
}

function noticeTone(message, data) {
    const tone = data?.messageTone ?? data?.tone;
    if (tone === 'error' || tone === 'warning') {
        return 'error';
    }

    return /(hata|yapılamadı|başarısız|bulunamadı|eklenemedi|kaydedilemedi|başlatılamadı|olmadı)/i.test(message) ? 'error' : 'success';
}

['click', 'keydown', 'submit', 'change'].forEach((type) => {
    document.addEventListener(type, (event) => {
        if (type === 'keydown' && event.key !== 'Enter') {
            return;
        }
        lastUserAction = Date.now();
        if (type === 'click') {
            lastClicked = event.target.closest?.('button, a, [wire\\:click]') ?? null;
        }
    }, true);
});

document.addEventListener('livewire:init', () => {
    if (!window.Livewire?.interceptMessage) {
        return;
    }
    window.Livewire.interceptMessage(({ message, onSuccess, onError, onFinish }) => {
        const calls = Array.from(message.actions ?? []).filter((action) => !String(action.name ?? '').startsWith('$'));
        if (Date.now() - lastUserAction > USER_ACTION_WINDOW_MS || calls.length === 0) {
            return;
        }
        const clicked = lastClicked;
        inFlight++;
        showBar();
        onFinish(() => {
            inFlight = Math.max(0, inFlight - 1);
            if (inFlight === 0) {
                hideBar();
            }
        });
        onSuccess(({ payload }) => {
            let data = {};
            try {
                const snapshot = payload?.snapshot;
                data = (typeof snapshot === 'string' ? JSON.parse(snapshot) : snapshot)?.data ?? {};
            } catch (error) {
                data = {};
            }
            const after = data.message;
            if (typeof after === 'string' && after.trim() !== '') {
                window.dispatchEvent(new CustomEvent('operator-notice', { detail: { message: after, tone: noticeTone(after, data) } }));
            }
            // The action may have queued AI work: the header indicator refreshes now (a moment later, after the dispatch).
            setTimeout(() => window.Livewire?.dispatch?.('ai-live-refresh'), 600);
            if (clicked && clicked.isConnected) {
                clicked.setAttribute('data-done', '');
                setTimeout(() => clicked.removeAttribute('data-done'), 1200);
            }
        });
        onError(() => {
            window.dispatchEvent(new CustomEvent('operator-notice', { detail: { message: 'İşlem tamamlanamadı. Sayfayı yenileyip tekrar deneyin.', tone: 'error' } }));
        });
    });
});

// Phone notifications (public/sw.js): a tap must open the notification's own page. Phones often reopen the app on its
// home page and ignore the address, so the service worker leaves the target behind and the app goes there itself.
const openPushTarget = (url) => {
    if (!url) {
        return;
    }
    const target = new URL(url, window.location.origin);
    if (target.origin === window.location.origin && target.pathname + target.search !== window.location.pathname + window.location.search) {
        window.location.assign(target.href);
    }
};

const followPushTarget = async () => {
    if (!('caches' in window)) {
        return;
    }
    try {
        const cache = await caches.open('moxdop-push');
        const stored = await cache.match('/__push-target');
        if (!stored) {
            return;
        }
        const { url, at } = await stored.json();
        await cache.delete('/__push-target');
        if (Date.now() - at < 2 * 60 * 1000) {
            openPushTarget(url);
        }
    } catch (error) {
        // Cache storage blocked (private mode): nothing to follow.
    }
};

// Kasa sesi (2026-11-14): a paid order ('kasa') or a free application ('zil') rings in the open panel. Browsers play
// sound only after the page was touched once, so the first tap also unlocks the two sounds (iPhone needs a play
// inside a tap).
const panelSounds = {};
const panelSound = (name) => {
    if (!panelSounds[name]) {
        panelSounds[name] = new Audio('/sounds/' + name + '.mp3');
        panelSounds[name].preload = 'auto';
    }
    return panelSounds[name];
};
window.moxdopPlaySound = (name) => {
    if (name !== 'kasa' && name !== 'zil') {
        return Promise.resolve(false);
    }
    const audio = panelSound(name);
    audio.muted = false;
    audio.currentTime = 0;
    return audio.play().then(() => true).catch(() => false);
};
const unlockPanelSounds = () => {
    document.removeEventListener('pointerdown', unlockPanelSounds, true);
    ['kasa', 'zil'].forEach((name) => {
        const audio = panelSound(name);
        audio.muted = true;
        audio.play().then(() => { audio.pause(); audio.currentTime = 0; audio.muted = false; }).catch(() => { audio.muted = false; });
    });
};
document.addEventListener('pointerdown', unlockPanelSounds, true);

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data && event.data.type === 'moxdop-sound') {
            window.moxdopPlaySound(event.data.sound);
            return;
        }
        if (event.data && event.data.type === 'moxdop-push-open') {
            window.caches?.open('moxdop-push').then((cache) => cache.delete('/__push-target')).catch(() => {});
            openPushTarget(event.data.url);
        }
    });
}

followPushTarget();
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
        followPushTarget();
    }
});

/**
 * The small message editor (support requests on the panel and their answers on the operator side): bold, italic,
 * lists and links over a contenteditable box. The HTML goes to the Livewire property named in `model`; the server
 * cleans it again before it is kept.
 */
window.richEditor = (model) => ({
    linking: false,
    url: '',
    range: null,
    init() {
        this.$watch('$wire.' + model, (value) => {
            if (!value && this.$refs.box.innerHTML !== '') this.$refs.box.innerHTML = '';
        });
    },
    sync() {
        const box = this.$refs.box;
        const empty = box.textContent.trim() === '' && !box.querySelector('li');
        this.$wire.set(model, empty ? '' : box.innerHTML, false);
    },
    run(command) {
        this.$refs.box.focus();
        document.execCommand(command, false, null);
        this.sync();
    },
    paste(event) {
        const text = (event.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, text);
        this.sync();
    },
    askLink() {
        const selection = window.getSelection();
        this.range = selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
        this.linking = true;
        this.$nextTick(() => this.$refs.url.focus());
    },
    addLink() {
        let url = this.url.trim();
        if (url !== '' && !/^(https?:\/\/|mailto:|tel:)/i.test(url)) url = 'https://' + url;
        this.$refs.box.focus();
        if (this.range) {
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(this.range);
        }
        if (url !== '') {
            if (window.getSelection().isCollapsed) document.execCommand('insertText', false, url);
            else document.execCommand('createLink', false, url);
        }
        this.linking = false;
        this.url = '';
        this.sync();
    },
});
