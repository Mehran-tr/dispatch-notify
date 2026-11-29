/* Service worker: receives pushes even when no tab of the app is open.
 *
 * Payload contract (rendered by Notification::pushPayload()):
 *   { "id": string, "type": string, "title": string, "body": string,
 *     "url": string|null, "tag": string|null, "data": object }
 */

self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))

self.addEventListener('push', (event) => {
  let data = { title: 'Dispatch Notify', body: 'You have a new notification.' }
  if (event.data) {
    try {
      data = { ...data, ...event.data.json() }
    } catch {
      data.body = event.data.text()
    }
  }

  event.waitUntil(
    self.registration.showNotification(data.title, {
      body: data.body,
      icon: data.icon || '/icon.svg',
      badge: '/icon.svg',
      // Same tag replaces the previous notification instead of stacking ("driver is 5 min away" -> "2 min away").
      tag: data.tag,
      renotify: Boolean(data.tag),
      data: { url: data.url || '/' },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const url = new URL(event.notification.data?.url || '/', self.location.origin).href

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
      const existing = windows.find((w) => w.url === url)
      return existing ? existing.focus() : self.clients.openWindow(url)
    }),
  )
})

// The browser can rotate a subscription; the page re-syncs it with the backend on next load.
self.addEventListener('pushsubscriptionchange', () => {})
