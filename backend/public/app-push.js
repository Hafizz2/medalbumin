/* MedAlbumin web app: "Notifications on this computer". Used by [data-push] blocks (Alpine). */
(function () {
  const meta = (n) => document.querySelector('meta[name="' + n + '"]')?.content || '';
  const b64ToBytes = (s) => {
    const pad = '='.repeat((4 - (s.length % 4)) % 4);
    const raw = atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
  };
  const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const post = (url, body) => fetch(url, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': meta('csrf-token') },
    body: JSON.stringify(body),
  });

  window.maPush = {
    /** on | off | blocked | needs-install (iPhone: add to Home Screen first) | unsupported */
    async state() {
      if (!meta('vapid-key')) return 'unsupported';
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        return isIos && !standalone ? 'needs-install' : 'unsupported';
      }
      if (Notification.permission === 'denied') return 'blocked';
      const reg = await navigator.serviceWorker.getRegistration('/app');
      const sub = reg && (await reg.pushManager.getSubscription());
      if (sub && Notification.permission === 'granted') {
        post(meta('push-store'), sub.toJSON()).catch(() => {}); // keep the server copy current
        return 'on';
      }
      return 'off';
    },
    /** Only ever called from a tap on "Turn on", so the browser prompt never appears out of the blue. */
    async enable() {
      const perm = await Notification.requestPermission();
      if (perm !== 'granted') return perm === 'denied' ? 'blocked' : 'off';
      const reg = await navigator.serviceWorker.register('/app-sw.js', { scope: '/app' });
      await navigator.serviceWorker.ready;
      const sub = (await reg.pushManager.getSubscription()) || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(meta('vapid-key')) }));
      const res = await post(meta('push-store'), sub.toJSON());
      return res.ok ? 'on' : 'off';
    },
    async disable() {
      const reg = await navigator.serviceWorker.getRegistration('/app');
      const sub = reg && (await reg.pushManager.getSubscription());
      if (sub) { await post(meta('push-remove'), { endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe(); }
      return 'off';
    },
  };
})();
