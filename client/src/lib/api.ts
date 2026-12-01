// Thin client for the Dispatch Notify API. Errors surface as ApiError with the RFC 9457 body.

export interface ProblemDetails {
  title: string
  status: number
  detail?: string
  violations?: { field: string; message: string }[]
}

export class ApiError extends Error {
  constructor(public readonly problem: ProblemDetails) {
    super(problem.detail ?? problem.violations?.map((v) => `${v.field}: ${v.message}`).join(', ') ?? problem.title)
  }
}

export interface SubscriptionView {
  id: string
  channel: 'web_push' | 'fcm'
  status: 'active' | 'revoked'
  userAgent: string | null
  createdAt: string
  lastSeenAt: string
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const response = await fetch(path, {
    method,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Api-Key': import.meta.env.VITE_API_KEY,
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  if (response.status === 204) {
    return undefined as T
  }

  const payload: unknown = await response.json().catch(() => ({ title: response.statusText, status: response.status }))
  if (!response.ok) {
    throw new ApiError(payload as ProblemDetails)
  }

  return payload as T
}

export function registerWebPush(userId: string, subscription: PushSubscription): Promise<{ id: string }> {
  const json = subscription.toJSON()

  return request('POST', '/v1/subscriptions', {
    userId,
    channel: 'web_push',
    endpoint: json.endpoint,
    keys: json.keys,
    userAgent: navigator.userAgent,
  })
}

export function revokeSubscription(id: string): Promise<void> {
  return request('DELETE', `/v1/subscriptions/${encodeURIComponent(id)}`)
}

export async function listSubscriptions(userId: string): Promise<SubscriptionView[]> {
  const { data } = await request<{ data: SubscriptionView[] }>('GET', `/v1/users/${encodeURIComponent(userId)}/subscriptions`)
  return data
}

export interface DeliveryStatus {
  subscriptionId: string
  channel: string
  status: 'sending' | 'sent' | 'failed'
  attempts: number
  providerStatus: number | null
  failureKind: 'permanent' | 'transient' | null
  error: string | null
  sentAt: string | null
}

export interface NotificationDetails {
  id: string
  status: 'accepted' | 'dispatched'
  deviceCount: number | null
  summary: { sent: number; failed: number; pending: number }
  deliveries: DeliveryStatus[]
}

// Demo only: in production the client app's *backend* sends notifications, never a browser.
export function sendTestNotification(userId: string): Promise<{ id: string }> {
  return request('POST', '/v1/notifications', {
    userId,
    type: 'order.shipped',
    title: 'Your order is on its way',
    body: `Driver arrives at ${new Date(Date.now() + 20 * 60_000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}.`,
    url: '/',
    tag: 'order-42',
    urgency: 'high',
    ttl: 600,
  })
}

export function getNotification(id: string): Promise<NotificationDetails> {
  return request('GET', `/v1/notifications/${encodeURIComponent(id)}`)
}

/** Each client app has its own VAPID key pair (v0.4); the browser subscribes with its public key. */
export async function getVapidPublicKey(): Promise<string> {
  const { publicKey } = await request<{ publicKey: string }>('GET', '/v1/web-push/public-key')
  return publicKey
}
