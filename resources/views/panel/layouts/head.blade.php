<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Panel' }} | {{ config('panel.name') }}</title>
<link rel="icon" type="image/png" href="/images/app/favicon-64.png?v=2" />
{{-- The panel can be put on the phone's home screen and opens there without the browser bar. --}}
<link rel="manifest" href="/panel.webmanifest">
<meta name="theme-color" content="#ffffff">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Moximu">
<link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png?v=2">
<script>
    // Android offers the install itself; the offer is kept for the "Ana ekrana ekle" card on Özet.
    window.addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); window.__panelInstall = event; window.dispatchEvent(new Event('panel-installable')); });
</script>
@vite(['resources/css/operator.css', 'resources/js/operator.js'])
@include('operator.partials.theme-colors')
{{-- Meta's login window checks the calling site from the Referer; without the origin it answers with a code bound to another address. --}}
<meta name="referrer" content="strict-origin-when-cross-origin">
<script>
    // The inbox connect button: opens Meta's own window (WhatsApp signup or Facebook login) and hands its answer to the page.
    window.panelConnect = function (cfg) {
        return {
            ready: false, busy: false, message: '', session: null,
            init() {
                const start = () => { this.ready = true; };
                if (window.__panelFb) { window.__panelFb.then(start, () => { this.message = 'Facebook yüklenemedi. Sayfayı yenileyip tekrar deneyin.'; }); return; }
                window.__panelFb = new Promise((resolve, reject) => {
                    window.fbAsyncInit = () => { FB.init({ appId: cfg.appId, cookie: true, xfbml: false, status: false, version: cfg.version }); resolve(); };
                    const sdk = document.createElement('script');
                    sdk.src = 'https://connect.facebook.net/tr_TR/sdk.js';
                    sdk.async = true; sdk.defer = true; sdk.crossOrigin = 'anonymous';
                    sdk.onerror = reject;
                    document.head.appendChild(sdk);
                });
                window.__panelFb.then(start, () => { this.message = 'Facebook yüklenemedi. Reklam engelleyiciyi kapatıp sayfayı yenileyin.'; });
                window.addEventListener('message', (event) => {
                    let host = '';
                    try { host = new URL(event.origin).hostname; } catch (_) { return; }
                    if (host !== 'facebook.com' && !host.endsWith('.facebook.com')) return;
                    let data;
                    try { data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data; } catch (_) { return; }
                    if (!data || data.type !== 'WA_EMBEDDED_SIGNUP') return;
                    if (String(data.event || '').startsWith('FINISH')) {
                        this.session = { waba_id: String(data.data?.waba_id || ''), phone_number_id: String(data.data?.phone_number_id || '') };
                    } else if (data.event === 'CANCEL' && data.data?.error_message) {
                        this.message = 'Meta: ' + String(data.data.error_message).slice(0, 300);
                    }
                });
            },
            whatsapp(coexistence) {
                if (!this.ready || this.busy) return;
                this.message = ''; this.session = null;
                if (!cfg.config) { this.message = 'Bağlantı şu an açılamıyor; Moximu\'ya haber verildi.'; return; }
                const extras = { setup: {}, sessionInfoVersion: '3' };
                if (coexistence) extras.featureType = 'whatsapp_business_app_onboarding';
                FB.login((response) => {
                    const code = response && response.authResponse && response.authResponse.code;
                    if (!code) { if (!this.message) this.message = 'Meta penceresi tamamlanmadan kapandı. Adımların hepsini bitirip son ekranda “Bitti” deyin.'; return; }
                    this.busy = true;
                    // Meta's account message can arrive just after the code; wait a moment for it, the server finds the number either way.
                    setTimeout(() => {
                        this.$wire.linkWhatsApp(Object.assign({ code }, this.session || {})).finally(() => { this.busy = false; });
                    }, this.session ? 0 : 1500);
                }, { config_id: cfg.config, response_type: 'code', override_default_response_type: true, extras });
            },
            facebook() {
                if (!this.ready || this.busy) return;
                this.message = '';
                FB.login((response) => {
                    const token = response && response.authResponse && response.authResponse.accessToken;
                    if (!token) { this.message = 'Facebook girişi tamamlanmadı. Yeniden deneyin ve izinleri onaylayın.'; return; }
                    this.busy = true;
                    this.$wire.linkMeta(token).finally(() => { this.busy = false; });
                }, { scope: cfg.scopes.join(','), auth_type: 'rerequest', return_scopes: true });
            },
        };
    };
</script>
<script>
    // System notifications for the bell: asked once per device from the bell, shown only while the user looks elsewhere.
    window.panelDeviceNotice = () => ({
        state: 'none',
        init() {
            this.state = ('Notification' in window && 'serviceWorker' in navigator) ? Notification.permission : 'none';
            if (this.state === 'granted') {
                this.subscribe().catch(() => {});
            }
        },
        key(base64) {
            const padded = (base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
            return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
        },
        // Registers this device for notifications that arrive while the panel is closed.
        async subscribe() {
            await navigator.serviceWorker.register('/panel-sw.js');
            const registration = await navigator.serviceWorker.ready;
            if (! ('PushManager' in window)) {
                return;
            }
            let subscription = await registration.pushManager.getSubscription();
            if (! subscription) {
                const { key } = await (await fetch('/bildirim/anahtar', { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
                subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.key(key) });
            }
            await fetch('/bildirim/abone', {
                method: 'POST', credentials: 'same-origin', body: JSON.stringify(subscription.toJSON()),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
            });
        },
        async allow() {
            try {
                this.state = await Notification.requestPermission();
                if (this.state === 'granted') {
                    await this.subscribe();
                }
            } catch (error) {
                this.state = 'Notification' in window ? Notification.permission : 'none';
            }
        },
    });
    window.panelShown = window.panelShown || new Set();
    window.addEventListener('panel-fresh', async (event) => {
        const fresh = event.detail || {};
        if (! ('Notification' in window) || Notification.permission !== 'granted' || ! document.hidden || window.panelShown.has(fresh.id)) {
            return;
        }
        window.panelShown.add(fresh.id);
        try {
            await navigator.serviceWorker.register('/panel-sw.js');
            const registration = await navigator.serviceWorker.ready;
            await registration.showNotification(fresh.title, { tag: 'panel-' + fresh.id, icon: '/images/app/icon-192.png?v=2', data: { url: fresh.url } });
        } catch (error) {
            // No notification on this device: the line still waits under the bell.
        }
    });
</script>
