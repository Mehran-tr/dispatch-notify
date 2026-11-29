<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ApiError, listSubscriptions, registerWebPush, revokeSubscription, type SubscriptionView } from './lib/api'
import { currentSubscription, isPushSupported, registerServiceWorker, showLocalTestNotification, subscribe } from './lib/push'

const STORAGE_KEY = 'dispatch-notify.demo'

const supported = isPushSupported()
const userId = ref('user-42')
const subscriptionId = ref<string | null>(null)
const devices = ref<SubscriptionView[]>([])
const busy = ref(false)
const error = ref<string | null>(null)
const configMissing = !import.meta.env.VITE_API_KEY || !import.meta.env.VITE_VAPID_PUBLIC_KEY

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
    const subscription = await subscribe(import.meta.env.VITE_VAPID_PUBLIC_KEY)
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
        <p class="muted">Demo client · v0.1 (subscription management)</p>
      </div>
    </header>

    <p v-if="!supported" class="alert">This browser does not support the Push API.</p>
    <p v-else-if="configMissing" class="alert">
      Set <code>VITE_API_KEY</code> and <code>VITE_VAPID_PUBLIC_KEY</code> in <code>client/.env.local</code>, then restart the dev server.
    </p>

    <section v-if="supported" class="card">
      <label>
        User ID
        <input v-model.trim="userId" :disabled="busy || !!subscriptionId" />
      </label>

      <div class="actions">
        <button v-if="!subscriptionId" :disabled="busy || configMissing || !userId" @click="enable">Enable notifications</button>
        <button v-else class="secondary" :disabled="busy" @click="disable">Disable on this device</button>
        <button class="secondary" :disabled="busy" @click="testLocally">Local test notification</button>
      </div>

      <p v-if="subscriptionId" class="muted">Subscribed as <code>{{ subscriptionId }}</code></p>
      <p v-if="error" class="alert">{{ error }}</p>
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
