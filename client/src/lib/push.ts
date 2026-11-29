// Browser side of the W3C Push API: service worker registration, permission, subscription.

export function isPushSupported(): boolean {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

export function registerServiceWorker(): Promise<ServiceWorkerRegistration> {
  return navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready)
}

export async function currentSubscription(): Promise<PushSubscription | null> {
  const registration = await navigator.serviceWorker.ready
  return registration.pushManager.getSubscription()
}

export async function subscribe(vapidPublicKey: string): Promise<PushSubscription> {
  if (!vapidPublicKey) {
    throw new Error('VITE_VAPID_PUBLIC_KEY is not set (see client/.env.example).')
  }

  const permission = await Notification.requestPermission()
  if (permission !== 'granted') {
    throw new Error(`Notification permission is "${permission}".`)
  }

  const registration = await navigator.serviceWorker.ready

  // Reuse an existing subscription: the backend upserts on the endpoint, so re-sending is safe.
  return (
    (await registration.pushManager.getSubscription()) ??
    registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
    })
  )
}

/** Shows a notification locally through the service worker: verifies the SW path before v0.2 sends real pushes. */
export async function showLocalTestNotification(): Promise<void> {
  const registration = await navigator.serviceWorker.ready
  await registration.showNotification('Your order is out for delivery', {
    body: 'Local test from the service worker. Real pushes arrive in v0.2.',
    icon: '/icon.svg',
    tag: 'order-123',
  })
}

function urlBase64ToUint8Array(base64Url: string): Uint8Array<ArrayBuffer> {
  const padding = '='.repeat((4 - (base64Url.length % 4)) % 4)
  const base64 = (base64Url + padding).replace(/-/g, '+').replace(/_/g, '/')
  const raw = atob(base64)
  const output = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) {
    output[i] = raw.charCodeAt(i)
  }
  return output
}
