<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  ApiError,
  getNotification,
  getVapidPublicKey,
  listSubscriptions,
  registerWebPush,
  revokeSubscription,
  sendTestNotification,
  type NotificationDetails,
  type SubscriptionView,
} from './lib/api'
import { currentSubscription, isPushSupported, registerServiceWorker, showLocalTestNotification, subscribe } from './lib/push'

const STORAGE_KEY = 'dispatch-notify.demo'

const supported = isPushSupported()
const userId = ref('user-42')
const subscriptionId = ref<string | null>(null)
const devices = ref<SubscriptionView[]>([])
const busy = ref(false)
const error = ref<string | null>(null)
const configMissing = !import.meta.env.VITE_API_KEY

function loadState(): void {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null') as { userId: string; subscriptionId: string } | null
    if (saved) {
      userId.value = saved.userId
      subscriptionId.value = saved.subscriptionId
    }
  } catch {
    // Storage unavailable or corrupt: start fresh.
  }
}

function saveState(): void {
  try {
    if (subscriptionId.value) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify({ userId: userId.value, subscriptionId: subscriptionId.value }))
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  } catch {
    // Non-critical convenience only.
  }
}

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await action()
  } catch (e) {
    error.value = e instanceof ApiError || e instanceof Error ? e.message : String(e)
  } finally {
    busy.value = false
  }
}

const refreshDevices = () =>
  run(async () => {
    devices.value = await listSubscriptions(userId.value)
  })

const enable = () =>
  run(async () => {
    // The app's own VAPID key from the API; VITE_VAPID_PUBLIC_KEY only as a fallback for old setups.
    const vapidKey = await getVapidPublicKey().catch(() => import.meta.env.VITE_VAPID_PUBLIC_KEY)
    const subscription = await subscribe(vapidKey)
    subscriptionId.value = (await registerWebPush(userId.value, subscription)).id
    saveState()
    devices.value = await listSubscriptions(userId.value)
  })

const disable = () =>
  run(async () => {
    if (subscriptionId.value) {
      await revokeSubscription(subscriptionId.value)
    }
    await (await currentSubscription())?.unsubscribe()
    subscriptionId.value = null
    saveState()
    devices.value = await listSubscriptions(userId.value)
  })

const testLocally = () => run(showLocalTestNotification)

const lastNotification = ref<NotificationDetails | null>(null)

// Delivery is asynchronous (outbox -> fan-out worker -> delivery worker), so poll briefly for the outcome.
const sendPush = () =>
  run(async () => {
    const { id } = await sendTestNotification(userId.value)
    for (let i = 0; i < 10; i++) {
      lastNotification.value = await getNotification(id)
      const { pending } = lastNotification.value.summary
      if (lastNotification.value.status === 'dispatched' && pending === 0) break
      await new Promise((resolve) => setTimeout(resolve, 500))
    }
  })

onMounted(async () => {
  if (!supported) return
  loadState()
  await registerServiceWorker()

  // Re-sync on every load: if the browser rotated the subscription, the backend learns about it.
  const existing = await currentSubscription()
  if (existing && !configMissing) {
    await run(async () => {
      subscriptionId.value = (await registerWebPush(userId.value, existing)).id
      saveState()
      devices.value = await listSubscriptions(userId.value)
    })
  }
})
</script>

<template>
  <main>
    <header>
      <img src="/icon.svg" alt="" width="40" height="40" />
      <div>
        <h1>Dispatch Notify</h1>
        <p class="muted">Demo client · v0.4</p>
      </div>
    </header>

    <p v-if="!supported" class="alert">This browser does not support the Push API.</p>
    <p v-else-if="configMissing" class="alert">
      Set <code>VITE_API_KEY</code> in <code>client/.env.local</code>, then restart the dev server.
    </p>

    <section v-if="supported" class="card">
      <label>
        User ID
        <input v-model.trim="userId" :disabled="busy || !!subscriptionId" />
      </label>

      <div class="actions">
        <button v-if="!subscriptionId" :disabled="busy || configMissing || !userId" @click="enable">Enable notifications</button>
        <button v-else class="secondary" :disabled="busy" @click="disable">Disable on this device</button>
        <button v-if="subscriptionId" :disabled="busy" @click="sendPush">Send test push</button>
        <button class="secondary" :disabled="busy" @click="testLocally">Local test notification</button>
      </div>

      <p v-if="subscriptionId" class="muted">Subscribed as <code>{{ subscriptionId }}</code></p>
      <p v-if="error" class="alert">{{ error }}</p>
    </section>

    <section v-if="lastNotification" class="card">
      <div class="row">
        <h2>Last notification</h2>
        <span class="muted">{{ lastNotification.status }} · {{ lastNotification.deviceCount ?? '?' }} device(s)</span>
      </div>
      <p class="muted">
        sent {{ lastNotification.summary.sent }} · failed {{ lastNotification.summary.failed }} · pending {{ lastNotification.summary.pending }}
      </p>
      <ul>
        <li v-for="d in lastNotification.deliveries" :key="d.subscriptionId" :class="{ current: d.subscriptionId === subscriptionId }">
          <strong>{{ d.status }}<span v-if="d.providerStatus"> · HTTP {{ d.providerStatus }}</span></strong>
          <span v-if="d.error" class="muted">{{ d.failureKind }}: {{ d.error }}</span>
        </li>
      </ul>
    </section>

    <section v-if="supported" class="card">
      <div class="row">
        <h2>Active devices of {{ userId }}</h2>
        <button class="link" :disabled="busy || configMissing" @click="refreshDevices">Refresh</button>
      </div>
      <p v-if="devices.length === 0" class="muted">No active devices.</p>
      <ul v-else>
        <li v-for="d in devices" :key="d.id" :class="{ current: d.id === subscriptionId }">
          <strong>{{ d.channel }}</strong>
          <span class="muted">{{ d.userAgent ?? 'unknown device' }}</span>
          <span class="muted">last seen {{ new Date(d.lastSeenAt).toLocaleString() }}</span>
        </li>
      </ul>
    </section>
  </main>
</template>
